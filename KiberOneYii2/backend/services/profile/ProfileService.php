<?php

namespace backend\services\profile;

use backend\components\auth\Role;

use app\models\Admins;
use app\models\Attendance;
use app\models\Groups;
use app\models\Parents;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\components\validators\PasswordStrengthValidator;
use backend\services\attendance\AttendanceRecordsService;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\auth\PasswordService;
use backend\services\auth\SessionService;
use backend\services\parent\ParentChildrenService;
use backend\services\settings\SettingsService;
use Yii;
use yii\db\Expression;
use yii\web\UploadedFile;

final class ProfileService
{
    /**
     * Safe staff profile shared by administration and search. Password and
     * security settings are deliberately never serialized here.
     *
     * @return array<string,mixed>
     */
    public function viewStaff(Admins $actor, int $id): array
    {
        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Сотрудник не найден.');
        }

        $groupModels = $admin->getGroups()->orderBy(['name' => SORT_ASC])->all();
        $groupIds = array_map(static fn (Groups $group): int => (int)$group->id, $groupModels);
        $studentCounts = [];
        if ($groupIds !== []) {
            // Один GROUP BY вместо count-запроса на каждую группу.
            $rows = StudentGroupMembership::find()
                ->select(['group_id', 'cnt' => new Expression('COUNT(*)')])
                ->where(['group_id' => $groupIds, 'status' => 'active'])
                ->andWhere(['left_at' => null])
                ->groupBy(['group_id'])
                ->asArray()
                ->all();
            foreach ($rows as $row) {
                $studentCounts[(int)$row['group_id']] = (int)$row['cnt'];
            }
        }
        $groups = [];
        foreach ($groupModels as $group) {
            $groups[] = [
                'id' => (int)$group->id,
                'group_id' => (int)$group->id,
                'name' => (string)$group->name,
                'group_name' => (string)$group->name,
                'student_count' => $studentCounts[(int)$group->id] ?? 0,
            ];
        }

        $isOnline = (int)$admin->online === 1;
        $isSelf = (int)$actor->id === (int)$admin->id;

        return [
            'success' => true,
            'profile' => [
                'id' => (int)$admin->id,
                'email' => (string)$admin->email,
                'first_name' => (string)$admin->first_name,
                'last_name' => (string)$admin->last_name,
                'birthdate' => $admin->birthdate,
                'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($admin->avatar, 150),
                'last_visit' => $admin->last_visit,
                'online' => $isOnline,
                'role' => $admin->isSuperAdmin() ? 'superadmin' : (string)$admin->role,
                'isSuperAdmin' => $admin->isSuperAdmin(),
                'groups' => $groups,
            ],
            'permissions' => [
                'can_edit' => $actor->isAdmin() && ($isSelf || !$admin->isSuperAdmin()),
                'can_manage_groups' => $actor->isAdmin() && ($isSelf || !$admin->isSuperAdmin()),
            ],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateStaff(Admins $actor, int $id, array $data, ?UploadedFile $avatar = null): array
    {
        if ((int)$actor->id !== $id) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Администратор не найден.');
        }

        // Self-profile: only safe presentation fields, no role/email/settings
        $this->assignAllowed($admin, $data, ['first_name', 'last_name', 'birthdate']);
        if ($avatar) {
            return $this->storeAvatar($admin, $avatar, 'admin', static fn(string $path): string => '/' . ltrim($path, '/'));
        }

        if ($admin->save()) {
            return ['success' => true, 'admin' => $admin, 'message' => 'Профиль обновлён.'];
        }

        return ['success' => false, 'errors' => $admin->getErrors()];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateStudent(Users $actor, array $data, ?UploadedFile $avatar = null): array
    {
        $student = Users::findOne((int)$actor->id);
        if (!$student instanceof Users) {
            return $this->fail('Ученик не найден.');
        }

        $this->assignAllowed($student, $data, ['first_name', 'last_name', 'birthdate']);
        if ($avatar) {
            return $this->storeAvatar($student, $avatar, 'student', static fn(string $path): string => '/' . ltrim($path, '/'));
        }

        if ($student->save()) {
            return ['success' => true, 'student' => $student, 'message' => 'Профиль обновлён.'];
        }

        return ['success' => false, 'errors' => $student->getErrors()];
    }

    public function updateParent(Parents $parent, array $data, ?UploadedFile $avatar = null): array
    {
        $this->assignAllowed($parent, $data, ['first_name', 'last_name']);
        if ($avatar) {
            return $this->updateParentAvatar($parent, (int)$parent->id, $avatar);
        }
        if ($parent->save()) {
            return ['success' => true, 'parent' => $this->formatParent($parent), 'message' => 'Профиль обновлён.'];
        }
        return ['success' => false, 'errors' => $parent->getErrors()];
    }

    /**
     * Admin-only: edit another staff member's profile.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function adminUpdateStaff(Admins $actor, int $id, array $data, ?UploadedFile $avatar = null): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Admin was not found.');
        }
        if ($admin->isSuperAdmin()) {
            return $this->fail('Суперадмин изменяет личные данные только в собственном профиле.', 403, 'forbidden');
        }

        // Admin can update presentation fields and role, but not email (challenge flow only)
        $allowed = ['first_name', 'last_name', 'birthdate', 'role'];

        if (isset($data['role'])) {
            $newRoleLower = mb_strtolower(trim((string)$data['role']), 'UTF-8');
            if (Role::normalize($newRoleLower) === 'superadmin') {
                return $this->fail('Superadmin is controlled by system settings.');
            }

            $isNewRoleAdmin = in_array(Role::normalize($newRoleLower), ['admin', 'superadmin'], true);

            // Protect last admin from demotion
            if ($admin->isAdmin() && !$isNewRoleAdmin) {
                $adminCount = Admins::find()->where(['role' => ['admin', 'Администратор']])->count();
                if ($adminCount <= 1) {
                    return $this->fail('Cannot demote the last administrator.');
                }
            }

            // Prevent self-demotion via this endpoint
            if ((int)$actor->id === $id) {
                return $this->fail('Use the dedicated role endpoint to change your own role.');
            }
        }

        $this->assignAllowed($admin, $data, $allowed);
        if ($avatar) {
            return $this->storeAvatar($admin, $avatar, 'admin', static fn(string $path): string => '/' . ltrim($path, '/'));
        }

        if ($admin->save()) {
            return ['success' => true, 'admin' => $admin, 'message' => 'Profile was updated.'];
        }

        return ['success' => false, 'errors' => $admin->getErrors()];
    }

    /**
     * @return array<string,mixed>
     */
    public function updateStaffAvatar(Admins $actor, int $id, ?UploadedFile $file): array
    {
        if (!$this->canUpdateStaff($actor, $id)) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Admin was not found.');
        }

        return $this->storeAvatar($admin, $file, 'admin', static fn(string $path): string => '/' . $path);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function changeStaffPassword(Admins $actor, array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        if (!$this->canUpdateStaff($actor, $id)) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('User was not found.');
        }

        return $this->changePassword($admin, (string)($data['oldPassword'] ?? ''), (string)($data['newPassword'] ?? ''), (string)($data['confirmPassword'] ?? ''));
    }

    /**
     * @return array<string,mixed>
     */
    public function updateStudentAvatar(Users $actor, int $id, ?UploadedFile $file): array
    {
        if ((int)$actor->id !== $id) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $student = Users::findOne($id);
        if (!$student instanceof Users) {
            return $this->fail('User was not found.');
        }

        return $this->storeAvatar($student, $file, 'student', static function (string $path): string {
            return '/' . ltrim($path, '/');
        });
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function changeStudentPassword(Users $actor, array $data): array
    {
        $id = (int)($data['id'] ?? 0);
        if ((int)$actor->id !== $id) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $student = Users::findOne($id);
        if (!$student instanceof Users) {
            return $this->fail('User was not found.');
        }

        return $this->changePassword($student, (string)($data['oldPassword'] ?? ''), (string)($data['newPassword'] ?? ''), (string)($data['confirmPassword'] ?? ''));
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function studentAttendance(Users $student, array $data): array
    {
        $requestedGroupId = (int)($data['group_id'] ?? 0);
        $activeMembership = $student->activeMembership;
        $currentGroupId = $activeMembership ? (int)$activeMembership->group_id : 0;
        $group_id = $requestedGroupId ?: $currentGroupId;

        $query = Attendance::find()
            ->innerJoin('lessons', 'lessons.id = attendance.lesson_id')
            ->with(['lesson.groupModule'])
            ->where(['attendance.student_id' => (int)$student->id]);

        if ($requestedGroupId > 0) {
            $query->innerJoin('group_modules', 'group_modules.id = lessons.group_module_id')
                ->andWhere(['group_modules.group_id' => $requestedGroupId]);
            $hasMembership = StudentGroupMembership::find()->where([
                'student_id' => (int)$student->id,
                'group_id' => $requestedGroupId,
            ])->exists();
            if (!$hasMembership && !$query->exists()) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $attendance = $query->orderBy(['lessons.starts_at' => SORT_DESC])->all();
        $records = array_map(
            static fn (Attendance $row): array => \backend\serializers\StaffDomainSerializer::attendanceWithLesson($row, $row->lesson),
            $attendance
        );

        return [
            'success' => true,
            'data' => $records,
            'cyberons' => AttendanceRecordsService::metricsForUsers([(int)$student->id])[$student->id]['cyberons'],
            'group' => $group_id > 0 && ($group = Groups::findOne($group_id))
                ? \backend\serializers\StaffDomainSerializer::group($group)
                : null,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function parentProfile(Parents $parent): array
    {
        return [
            'success' => true,
            'parent' => $this->formatParent($parent),
            'children' => (new ParentChildrenService())->childrenForParent((int)$parent->id),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function updateParentAvatar(Parents $parent, int $id, ?UploadedFile $file): array
    {
        if ((int)$parent->id !== $id) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        $result = $this->storeAvatar($parent, $file, 'parent', static function (string $path): string {
            return '/' . ltrim($path, '/');
        });

        if (!empty($result['success'])) {
            $result['parent'] = $this->formatParent($parent);
        }

        return $result;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function changeParentPassword(Parents $parent, array $data): array
    {
        if ((int)($data['id'] ?? 0) !== (int)$parent->id) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        return $this->changePassword($parent, (string)($data['oldPassword'] ?? ''), (string)($data['newPassword'] ?? ''), (string)($data['confirmPassword'] ?? ''));
    }

    /**
     * @return array<string,mixed>
     */
    public function parentAttendance(Parents $parent, int $studentId, int $group_id): array
    {
        $student = $this->parentStudent($parent, $studentId);
        if (!$student instanceof Users) {
            return $this->fail('Access denied.', 403, 'forbidden');
        }

        return $this->studentAttendance($student, ['group_id' => $group_id]);
    }

    private function canUpdateStaff(Admins $actor, int $id): bool
    {
        return $id > 0
            && (int)$actor->id === $id
            && Admins::find()->where(['id' => $id])->exists();
    }

    /**
     * @param string[] $allowed
     */
    private function assignAllowed(mixed $model, array $data, array $allowed): void
    {
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $model->{$field} = $field === 'birthdate' && $data[$field] === '' ? null : $data[$field];
            }
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function changePassword(mixed $model, string $oldPassword, string $newPassword, string $confirmPassword): array
    {
        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return $this->fail('All password fields are required.');
        }
        if ($newPassword !== $confirmPassword) {
            return $this->fail('New password and confirmation do not match.');
        }

        $validator = new PasswordStrengthValidator();
        if (!$validator->validate($newPassword, $passwordError)) {
            return $this->fail((string)$passwordError);
        }

        $valid = $model instanceof Parents
            ? $model->validatePassword($oldPassword)
            : Yii::$app->security->validatePassword($oldPassword, (string)$model->password);

        if (!$valid) {
            return $this->fail('Old password is invalid.');
        }

        $passwordService = new PasswordService();
        $wasMustChange = $model instanceof \yii\db\ActiveRecord
            && $model->hasAttribute('must_change')
            && (int)$model->getAttribute('must_change') === 1;
        try {
            $actorType = $passwordService->actorTypeFor($model);
        } catch (\RuntimeException $exception) {
            return $this->fail('Unsupported actor type.');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $passwordService->setActorPassword($actorType, $model, $newPassword, false);

            $actorId = (int)$model->id;
            $context = (new \backend\components\auth\ApiSessionResolver())->resolve();
            $currentSessionId = $context ? $context->sessionId : null;

            if ($currentSessionId !== null) {
                (new SessionService())->revokeOthers($actorType, $actorId, $currentSessionId);
            } else {
                (new SessionService())->revokeAll($actorType, $actorId);
            }

            (new AuditService())->record('auth.password.change', 'success', [
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'subject_type' => $actorType,
                'subject_id' => $actorId,
                'metadata' => [
                    'must_change_password_completed' => $wasMustChange,
                    'revoked_other_sessions' => $currentSessionId !== null,
                ],
            ]);
            (new SecurityEventService())->record('auth.password.change', 'success', [
                'target_type' => $actorType,
                'target_id' => $actorId,
                'must_change_password_completed' => $wasMustChange,
            ], $passwordService->actorEmail($model));

            $transaction->commit();
            return ['success' => true, 'message' => 'Password was changed.'];
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function storeAvatar(mixed $model, ?UploadedFile $file, string $modelKey, callable $urlBuilder): array
    {
        if (!$file) {
            return $this->fail('File was not uploaded.');
        }

        try {
            $avatarService = new \backend\services\avatar\AvatarService();
            if ($avatarService->handleUpload($model, $file)) {
                return [
                    'success' => true,
                    $modelKey => $model,
                    'avatar' => $urlBuilder(\backend\services\avatar\AvatarService::getThumbnailPath($model->avatar, 150)),
                    'message' => 'Avatar was updated.',
                ];
            }
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        return ['success' => false, 'errors' => $model->getErrors(), 'message' => 'Save failed.'];
    }

    private function parentStudent(Parents $parent, int $studentId): ?Users
    {
        if ($studentId <= 0) {
            return null;
        }

        $children = (new ParentChildrenService())->childrenForParent((int)$parent->id);
        foreach ($children as $child) {
            if ((int)($child['id'] ?? 0) === $studentId) {
                return Users::findOne($studentId);
            }
        }

        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private function formatParent(Parents $parent): array
    {
        return [
            'id' => (int)$parent->id,
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
            'email' => $parent->email,
            'phone' => $parent->phone,
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($parent->avatar, 150),
            'status' => $parent->status,
            'settings' => (new SettingsService())->load(
                PrincipalResolver::ACTOR_PARENT,
                (int)$parent->id,
                SettingsService::SCOPE_WEBAPP
            ),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 422, string $code = 'validation_error'): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status, 'code' => $code];
    }
}
