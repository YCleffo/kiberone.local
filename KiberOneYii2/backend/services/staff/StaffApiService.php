<?php

namespace backend\services\staff;


use app\models\AdminGroup;
use app\models\Admins;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkAttachment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmission;
use app\models\HomeworkSubmissionAttachment;
use app\models\Lesson;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageStatus;
use app\models\Module;
use app\models\ParentInvites;
use app\models\ParentStudent;
use app\models\Parents;
use app\models\StudentGroupMembership;
use app\models\Tasks;
use app\models\TrainerNotes;
use app\models\Trainers;
use app\models\TypingRecords;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\serializers\StaffDomainSerializer;
use backend\services\audit\AuditService;
use backend\services\attendance\AttendanceRecordsService;
use backend\services\auth\PasswordService;
use backend\services\auth\SessionService;
use backend\services\chat\ChatParticipantService;
use backend\services\media\MediaStorageService;
use DateTime;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\ConflictHttpException;

final class StaffApiService
{
    /**
     * @return array<string,mixed>
     */
    public function groups(Admins $actor): array
    {
        if (!$this->canReadAssignedGroups($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $query = Groups::find();
        if (!$actor->isAdmin()) {
            $query->andWhere(['id' => $this->allowed_group_ids($actor)]);
        }

        $groups = StaffDomainSerializer::groups($query->all());
        $moduleCounts = (new Query())
            ->select(['total' => new Expression('COUNT(*)'), 'group_id'])
            ->from(GroupModule::tableName())
            ->where(['group_id' => array_column($groups, 'id')])
            ->groupBy('group_id')
            ->indexBy('group_id')
            ->column();
        foreach ($groups as &$group) {
            $group['module_count'] = (int)($moduleCounts[$group['id']] ?? 0);
        }
        unset($group);

        return ['success' => true, 'data' => $groups];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function createGroup(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $id = (int)($data['id'] ?? 0);
        $group = $id > 0 ? Groups::findOne($id) : new Groups();
        if (!$group instanceof Groups) {
            $group = new Groups();
        }

        return $this->saveGroup($actor, $group, $data);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateGroup(Admins $actor, int $id, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $group = Groups::findOne($id);
        if (!$group instanceof Groups) {
            return $this->fail('Группа не найдена.');
        }

        return $this->saveGroup($actor, $group, $data);
    }

    private function saveGroup(Admins $actor, Groups $group, array $data): array
    {
        $studentIds = null;
        if (array_key_exists('student_ids', $data)) {
            if (!is_array($data['student_ids'])) {
                return $this->fail('Укажите список учеников.');
            }
            $studentIds = [];
            foreach ($data['student_ids'] as $value) {
                if ((!is_int($value) && !is_string($value)) || !filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    return $this->fail('Указан неверный идентификатор ученика.');
                }
                $studentIds[] = (int)$value;
            }
            $studentIds = array_values(array_unique($studentIds));
        }

        $isNew = $group->getIsNewRecord();
        return Groups::getDb()->transaction(function () use ($actor, $group, $data, $studentIds, $isNew): array {
            if (!$isNew && !$group->lockForWrite()) {
                return $this->fail('Группа не найдена.');
            }
            if ($studentIds !== null && (int)Users::find()->where(['id' => $studentIds])->count() !== count($studentIds)) {
                return $this->fail('Один из выбранных учеников не найден.');
            }

            $group->name = $data['name'] ?? $group->name;
            $group->day = $data['day'] ?? $group->day;
            $group->time = $data['time'] ?? $group->time;
            if (!$group->save()) {
                return ['success' => false, 'errors' => $group->getErrors(), 'message' => $group->getFirstError('day') ?: ($group->getFirstError('time') ?: 'Проверьте данные группы.')];
            }
            if ($studentIds !== null) {
                StudentGroupMembership::replaceGroupRoster((int)$group->id, $studentIds);
            }

            (new AuditService())->record($isNew ? 'group.create' : 'group.update', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'group',
                'subject_id' => (string)$group->id,
                'summary' => ($isNew ? 'Создана группа: ' : 'Обновлена группа: ') . $group->name,
                'metadata' => [
                    'name' => $group->name,
                    'day' => $group->day,
                    'time' => $group->time,
                ] + ($studentIds === null ? [] : ['student_ids' => $studentIds]),
            ]);
            return ['success' => true, 'group_id' => (int)$group->id];
        });
    }

    /**
     * @return array<string,mixed>
     */
    public function deleteGroup(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $group = Groups::findOne($id);
        if (!$group instanceof Groups) {
            return $this->fail('Группа не найдена.');
        }

        $groupName = $group->name;
        try {
            $deleted = $group->delete();
        } catch (ConflictHttpException $error) {
            return ['success' => false, 'status' => 409, 'code' => 'group_has_history', 'message' => $error->getMessage()];
        }
        if ($deleted > 0) {
            (new AuditService())->record('group.delete', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'group',
                'subject_id' => (string)$id,
                'summary' => 'Удалена группа: ' . $groupName,
                'metadata' => ['name' => $groupName],
            ]);
            return ['success' => true, 'message' => 'Группа удалена.'];
        }

        return $this->fail('Не удалось удалить группу.');
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function assignStudents(Admins $actor, array $data): array
    {
        if (!$this->isTutor($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $group_id = (int)($data['group_id'] ?? 0);
        $studentIds = $data['student_ids'] ?? [];
        if ($group_id <= 0 || !is_array($studentIds) || $studentIds === []) {
            return $this->fail('Требуются group_id и student_ids.');
        }

        $group = Groups::findOne($group_id);
        if (!$group instanceof Groups) {
            return $this->fail('Группа не найдена.');
        }

        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($group_id, $allowed_group_ids, true)) {
                return $this->fail('Можно назначать учеников только в закреплённые за вами группы.', 403, 'forbidden');
            }
        } else {
            $allowed_group_ids = [];
        }

        $now = date('Y-m-d H:i:s');
        $transaction = Yii::$app->db->beginTransaction();
        try {
            foreach (array_values(array_unique(array_map('intval', $studentIds))) as $studentId) {
                $student = Users::findOne($studentId);
                if (!$student instanceof Users) {
                    $transaction->rollBack();
                    return $this->fail('Ученик не найден.');
                }

                $activeMemberships = StudentGroupMembership::find()
                    ->where(['student_id' => $studentId, 'status' => StudentGroupMembership::STATUS_ACTIVE, 'left_at' => null])
                    ->all();

                $alreadyInGroup = false;
                foreach ($activeMemberships as $m) {
                    if ((int)$m->group_id === $group_id) {
                        $alreadyInGroup = true;
                        continue;
                    }
                    if (!$actor->isAdmin()) {
                        if (!in_array((int)$m->group_id, $allowed_group_ids, true)) {
                            $transaction->rollBack();
                            return $this->fail("Доступ запрещён: ученик {$studentId} относится к другой группе.", 403, 'forbidden');
                        }
                    }
                    $m->left_at = $now;
                    $m->status = StudentGroupMembership::STATUS_TRANSFERRED;
                    $m->save(false);
                }

                if (!$alreadyInGroup) {
                    $membership = new StudentGroupMembership([
                        'student_id' => $studentId,
                        'group_id' => $group_id,
                        'joined_at' => $now,
                        'status' => StudentGroupMembership::STATUS_ACTIVE,
                    ]);
                    if (!$membership->save()) {
                        $transaction->rollBack();
                        return ['success' => false, 'errors' => $membership->getErrors()];
                    }
                }
            }
            $transaction->commit();

            (new AuditService())->record('group.assign_students', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'group',
                'subject_id' => (string)$group_id,
                'summary' => sprintf('В группу «%s» назначено учеников: %d', $group->name, count($studentIds)),
                'metadata' => [
                    'group_name' => $group->name,
                    'student_ids' => $studentIds,
                    'count' => count($studentIds),
                ],
            ]);
        } catch (\Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        return ['success' => true, 'message' => 'Ученики назначены.'];
    }

    /**
     * Transfer student to a new group:
     * - Closes old active membership (status = transferred, left_at = NOW)
     * - Creates new active membership (status = active, joined_at = NOW)
     * - Preserves past attendance and homework assignments!
     *
     * @param Admins $actor
     * @param int $studentId
     * @param int $newGroupId
     * @return array<string,mixed>
     */
    public function transferStudent(Admins $actor, int $studentId, int $newGroupId): array
    {
        if (!$this->isTutor($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $student = Users::findOne($studentId);
        if (!$student instanceof Users) {
            return $this->fail('Ученик не найден.');
        }

        $newGroup = Groups::findOne($newGroupId);
        if (!$newGroup instanceof Groups) {
            return $this->fail('Целевая группа не найдена.');
        }

        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($newGroupId, $allowed_group_ids, true)) {
                return $this->fail('Нет доступа к целевой группе.', 403, 'forbidden');
            }
            $activeM = $student->activeMembership;
            if ($activeM && !in_array((int)$activeM->group_id, $allowed_group_ids, true)) {
                return $this->fail('Нет доступа к текущей группе ученика.', 403, 'forbidden');
            }
        }

        try {
            $membership = StudentGroupMembership::transferStudent($studentId, $newGroupId);

            (new AuditService())->record('student.transfer', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'student',
                'subject_id' => (string)$studentId,
                'summary' => sprintf('Ученик %s переведён в группу «%s»', $student->fullName, $newGroup->name),
                'metadata' => [
                    'student_id' => $studentId,
                    'new_group_id' => $newGroupId,
                    'membership_id' => $membership->id,
                ],
            ]);

            return ['success' => true, 'message' => 'Ученик успешно переведён.'];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Ошибка при переводе ученика: ' . $e->getMessage()];
        }
    }

    /**
     * @param Admins $actor
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function students(Admins $actor, array $query): array
    {
        $students = Users::find();
        $group_id = (int)($query['group_id'] ?? 0);
        $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();

        if ($group_id > 0) {
            if (!$actor->isAdmin() && !in_array($group_id, $allowed_group_ids, true)) {
                return [
                    'success' => true,
                    'students' => [],
                    'pagination' => [
                        'total' => 0,
                        'page' => 1,
                        'limit' => min(10000, max(1, (int)($query['limit'] ?? 10000))),
                    ]
                ];
            }
            $students->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id')
                ->andWhere(['sgm.group_id' => $group_id, 'sgm.status' => StudentGroupMembership::STATUS_ACTIVE, 'sgm.left_at' => null]);
        } elseif (!$actor->isAdmin()) {
            $students->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id')
                ->andWhere(['sgm.group_id' => $allowed_group_ids, 'sgm.status' => StudentGroupMembership::STATUS_ACTIVE, 'sgm.left_at' => null]);
        }

        $page = max(1, (int)($query['page'] ?? 1));
        $limit = min(10000, max(1, (int)($query['limit'] ?? 10000)));
        $offset = ($page - 1) * $limit;

        $count = (int)$students->count();
        $students->limit($limit)->offset($offset);

        return [
            'success' => true,
            'students' => StaffDomainSerializer::students($students->all()),
            'pagination' => [
                'total' => $count,
                'page' => $page,
                'limit' => $limit,
            ]
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function createStudent(Admins $actor, array $data): array
    {
        if (!$this->isTutor($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $group_id = (int)($data['group_id'] ?? 0);
        if (!$actor->isAdmin() && $group_id > 0) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($group_id, $allowed_group_ids, true)) {
                return $this->fail('Можно создавать учеников только в закреплённых за вами группах.', 403, 'forbidden');
            }
        }

        if (!empty($data['email'])) {
            $email = mb_strtolower(trim((string)$data['email']));
            if (!$this->isEmailUnique($email, PrincipalResolver::ACTOR_STUDENT, 0)) {
                return $this->fail('Email уже используется другим аккаунтом.');
            }
        }

        if (!empty($data['password'])) {
            if (mb_strlen((string)$data['password']) < 8) {
                return $this->fail('Пароль должен быть не короче 8 символов.');
            }
        }

        $student = new Users();
        $this->assignStudent($student, $data);
        $student->contract = $data['contract'] ?? 'No';
        if (!empty($data['password'])) {
            $student->password = Yii::$app->security->generatePasswordHash((string)$data['password']);
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$student->save()) {
                $transaction->rollBack();
                return ['success' => false, 'errors' => $student->getErrors()];
            }

            if ($group_id > 0) {
                $membership = new StudentGroupMembership([
                    'student_id' => (int)$student->id,
                    'group_id' => $group_id,
                    'joined_at' => date('Y-m-d H:i:s'),
                    'status' => StudentGroupMembership::STATUS_ACTIVE,
                ]);
                if (!$membership->save()) {
                    $transaction->rollBack();
                    return ['success' => false, 'errors' => $membership->getErrors()];
                }
            }

            $transaction->commit();

            (new AuditService())->record('student.create', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'student',
                'subject_id' => $student->id,
            ]);
            $this->logActivity((int)$actor->id, 'create', 'user', (int)$student->id, (int)$student->id, 'Создан ученик ' . trim($student->first_name . ' ' . $student->last_name));
            return ['success' => true, 'student' => StaffDomainSerializer::student($student)];
        } catch (\Throwable $e) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateStudent(Admins $actor, int $id, array $data): array
    {
        if (!$this->isTutor($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $student = Users::findOne($id);
        if (!$student instanceof Users) {
            return $this->fail('Ученик не найден.');
        }

        $activeM = $student->activeMembership;
        $currentGroupId = $activeM ? (int)$activeM->group_id : 0;
        $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
        if (!$actor->isAdmin()) {
            if ($currentGroupId > 0 && !in_array($currentGroupId, $allowed_group_ids, true)) {
                return $this->fail('Нет доступа к изменению этого ученика.', 403, 'forbidden');
            }
            if (array_key_exists('group_id', $data)) {
                $new_group_id = (int)$data['group_id'];
                if ($new_group_id > 0 && !in_array($new_group_id, $allowed_group_ids, true)) {
                    return $this->fail('Можно переносить учеников только в закреплённые за вами группы.', 403, 'forbidden');
                }
            }
        }

        if (!empty($data['email'])) {
            $email = mb_strtolower(trim((string)$data['email']));
            if (!$this->isEmailUnique($email, PrincipalResolver::ACTOR_STUDENT, $id)) {
                return $this->fail('Email уже используется другим аккаунтом.');
            }
        }

        if (!empty($data['password'])) {
            if (mb_strlen((string)$data['password']) < 8) {
                return $this->fail('Пароль должен быть не короче 8 символов.');
            }
        }

        $this->assignStudent($student, $data);
        if (!empty($data['password'])) {
            $student->password = Yii::$app->security->generatePasswordHash((string)$data['password']);
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$student->save()) {
                $transaction->rollBack();
                return ['success' => false, 'errors' => $student->getErrors()];
            }

            if (array_key_exists('group_id', $data)) {
                $requestedGroupId = (int)$data['group_id'];
                if ($requestedGroupId !== $currentGroupId) {
                    $now = date('Y-m-d H:i:s');
                    if ($activeM) {
                        $activeM->left_at = $now;
                        $activeM->status = StudentGroupMembership::STATUS_TRANSFERRED;
                        $activeM->save(false);
                    }
                    if ($requestedGroupId > 0) {
                        $newM = new StudentGroupMembership([
                            'student_id' => (int)$student->id,
                            'group_id' => $requestedGroupId,
                            'joined_at' => $now,
                            'status' => StudentGroupMembership::STATUS_ACTIVE,
                        ]);
                        $newM->save(false);
                    }
                }
            }

            $transaction->commit();

            (new AuditService())->record('student.update', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'student',
                'subject_id' => $student->id,
            ]);
            $this->logActivity((int)$actor->id, 'update', 'user', (int)$student->id, (int)$student->id, 'Обновлен ученик ' . trim($student->first_name . ' ' . $student->last_name));
            return ['success' => true, 'student' => StaffDomainSerializer::student($student)];
        } catch (\Throwable $e) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function deleteStudent(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $student = Users::findOne($id);
        if (!$student instanceof Users) {
            return $this->fail('Ученик не найден.');
        }

        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($id);
        $transaction = Yii::$app->db->beginTransaction();
        try {
            Attendance::deleteAll(['student_id' => $id]);
            HomeworkAssignment::deleteAll(['student_id' => $id]);
            StudentGroupMembership::deleteAll(['student_id' => $id]);
            MessageStatus::deleteAll([
                'or',
                ['reader_type' => $principal['type'], 'reader_principal_id' => $principal['id']],
                ['user_id' => $id],
            ]);
            Message::deleteAll([
                'or',
                ['sender_type' => $principal['type'], 'sender_principal_id' => $principal['id']],
                ['sender_id' => $id],
            ]);
            ParentStudent::deleteAll(['student_id' => $id]);
            ParentInvites::deleteAll(['student_id' => $id]);
            (new ChatParticipantService())->deleteParticipantEverywhereForChatUser($id);

            if ($student->delete() === false) {
                $transaction->rollBack();
                return $this->fail('Не удалось удалить ученика.');
            }

            (new AuditService())->record('student.delete', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'student',
                'subject_id' => $id,
            ]);

            $this->logActivity((int)$actor->id, 'delete', 'user', $id, $id, 'Удален ученик ' . trim($student->first_name . ' ' . $student->last_name));

            $transaction->commit();
            return ['success' => true, 'message' => 'Ученик удалён.'];
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function generateInvite(Admins $actor, int $studentId): array
    {
        if (!$this->isTutor($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $student = Users::findOne($studentId);
        if (!$student instanceof Users) {
            return $this->fail('Ученик не найден.');
        }

        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            $activeM = $student->activeMembership;
            $student_group_id = $activeM ? (int)$activeM->group_id : 0;
            if ($student_group_id > 0 && !in_array($student_group_id, $allowed_group_ids, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        // Rate limit: maximum 1 invite per student per 1 minute
        $recentInvite = ParentInvites::find()
            ->where(['student_id' => $studentId])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s', strtotime('+6 days 23 hours 59 minutes'))])
            ->exists();
        if ($recentInvite) {
            return $this->fail('Превышен лимит запросов. Подождите перед созданием нового приглашения для этого ученика.');
        }

        // Open code is only in a local variable, never in AR/logs/audit
        $code = ParentInvites::generateCanonicalCode();

        $invite = new ParentInvites();
        $invite->setScenario(ParentInvites::SCENARIO_GENERATE);
        $invite->token_hash = ParentInvites::hashCode($code);
        $invite->student_id = $studentId;
        $invite->created_by = (int)$actor->id;
        $invite->attempts_left = 5;
        $invite->expires_at = date('Y-m-d H:i:s', strtotime('+7 days'));
        $invite->code = null;

        if ($invite->save()) {
            (new AuditService())->record('invite.create', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'student',
                'subject_id' => (string)$studentId,
                'summary' => 'Создан код приглашения для ученика ' . $student->fullName,
                'metadata' => [
                    'student_id' => $studentId,
                    'student_name' => $student->fullName,
                    'expires_at' => $invite->expires_at,
                ],
            ]);
            return [
                'success' => true,
                'code' => $code, // Returned once to the client
                'expires_at' => $invite->expires_at,
                'message' => 'Код приглашения создан.',
            ];
        }

        return ['success' => false, 'message' => 'Не удалось создать код приглашения.', 'errors' => $invite->getErrors()];
    }

    /**
     * @param Admins $actor
     * @return array<string,mixed>
     */
    public function modules(Admins $actor): array
    {
        $modulesList = StaffDomainSerializer::modules(Module::find()->orderBy(['name' => SORT_ASC])->all());
        return [
            'success' => true,
            'data' => $modulesList,
            'modules' => $modulesList,
        ];
    }

    public function groupModules(Admins $actor, int $groupId): array
    {
        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $gms = GroupModule::find()
            ->where(['group_id' => $groupId])
            ->with(['module', 'lessons.homeworks'])
            ->orderBy(['position' => SORT_ASC])
            ->all();

        return [
            'success' => true,
            'data' => array_map([StaffDomainSerializer::class, 'groupModule'], $gms),
        ];
    }

    public function createModule(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $module = new Module();
        $module->name = trim((string)($data['name'] ?? ''));
        $module->description = isset($data['description']) ? (string)$data['description'] : null;
        $module->lessons_count = !empty($data['lessons_count']) ? (int)$data['lessons_count'] : 8;

        if ($module->save()) {
            (new AuditService())->record('module.create', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'module',
                'subject_id' => (string)$module->id,
                'summary' => 'Создан модуль каталога: ' . $module->name,
            ]);

            return [
                'success' => true,
                'module' => StaffDomainSerializer::module($module),
            ];
        }

        return ['success' => false, 'errors' => $module->getErrors()];
    }

    public function updateModule(Admins $actor, int $id, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $module = Module::findOne($id);
        if (!$module instanceof Module) {
            return $this->fail('Модуль не найден.');
        }

        if (array_key_exists('name', $data)) {
            $module->name = trim((string)$data['name']);
        }
        if (array_key_exists('description', $data)) {
            $module->description = (string)$data['description'];
        }
        if (!empty($data['lessons_count'])) {
            $module->lessons_count = (int)$data['lessons_count'];
        }

        if ($module->save()) {
            (new AuditService())->record('module.update', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'module',
                'subject_id' => (string)$module->id,
                'summary' => 'Обновлен модуль каталога: ' . $module->name,
            ]);
            return [
                'success' => true,
                'module' => StaffDomainSerializer::module($module),
            ];
        }

        return ['success' => false, 'errors' => $module->getErrors()];
    }

    public function deleteModule(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $module = Module::findOne($id);
        if (!$module instanceof Module) {
            return $this->fail('Модуль не найден.');
        }

        if (GroupModule::find()->where(['module_id' => $id])->exists()) {
            return $this->fail('Нельзя удалить модуль, который назначен одной из учебных групп.');
        }

        $moduleName = $module->name;
        if ($module->delete() !== false) {
            (new AuditService())->record('module.delete', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'module',
                'subject_id' => (string)$id,
                'summary' => 'Удален модуль: ' . $moduleName,
            ]);
            return ['success' => true, 'message' => 'Модуль удалён.'];
        }

        return $this->fail('Не удалось удалить модуль.');
    }

    public function assignGroupModule(Admins $actor, int $groupId, int $moduleId, ?int $position = null): array
    {
        $group = Groups::findOne($groupId);
        if (!$group) {
            return $this->fail('Группа не найдена.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $module = Module::findOne($moduleId);
        if (!$module) {
            return $this->fail('Модуль не найден.');
        }

        $existing = GroupModule::findOne(['group_id' => $groupId, 'module_id' => $moduleId]);
        if ($existing) {
            return ['success' => true, 'data' => StaffDomainSerializer::groupModule($existing)];
        }

        if ($position === null || $position <= 0) {
            $maxPos = (int)GroupModule::find()->where(['group_id' => $groupId])->max('position');
            $position = $maxPos + 1;
        }

        $gm = new GroupModule([
            'group_id' => $groupId,
            'module_id' => $moduleId,
            'position' => $position,
            'status' => GroupModule::STATUS_PLANNED,
            'started_at' => null,
            'finished_at' => null,
        ]);

        if (!$gm->save()) {
            return ['success' => false, 'errors' => $gm->getErrors()];
        }

        return ['success' => true, 'data' => StaffDomainSerializer::groupModule($gm)];
    }

    public function activateGroupModule(Admins $actor, int $id): array
    {
        $gm = GroupModule::findOne($id);
        if (!$gm) {
            return $this->fail('Модуль группы не найден.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$gm->group_id, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $activeGms = GroupModule::find()
                ->where(['group_id' => $gm->group_id, 'status' => GroupModule::STATUS_ACTIVE])
                ->all();

            $now = date('Y-m-d H:i:s');
            foreach ($activeGms as $active) {
                if ((int)$active->id !== (int)$gm->id) {
                    $active->status = GroupModule::STATUS_COMPLETED;
                    if (!$active->finished_at) {
                        $active->finished_at = $now;
                    }
                    $active->save(false);
                }
            }

            $gm->status = GroupModule::STATUS_ACTIVE;
            if (!$gm->started_at) {
                $gm->started_at = $now;
            }
            $gm->finished_at = null;
            if (!$gm->save()) {
                $transaction->rollBack();
                return ['success' => false, 'errors' => $gm->getErrors()];
            }

            $transaction->commit();
            return ['success' => true, 'data' => StaffDomainSerializer::groupModule($gm)];
        } catch (\Throwable $e) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            return ['success' => false, 'message' => 'Не удалось активировать модуль: ' . $e->getMessage()];
        }
    }

    public function completeGroupModule(Admins $actor, int $id): array
    {
        $gm = GroupModule::findOne($id);
        if (!$gm) {
            return $this->fail('Модуль группы не найден.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$gm->group_id, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $now = date('Y-m-d H:i:s');
        $gm->status = GroupModule::STATUS_COMPLETED;
        if (!$gm->started_at) {
            $gm->started_at = $now;
        }
        $gm->finished_at = $now;

        if (!$gm->save()) {
            return ['success' => false, 'errors' => $gm->getErrors()];
        }

        return ['success' => true, 'data' => StaffDomainSerializer::groupModule($gm)];
    }

    public function updateGroupModule(Admins $actor, int $id, array $data): array
    {
        $gm = GroupModule::findOne($id);
        if (!$gm) {
            return $this->fail('Модуль группы не найден.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$gm->group_id, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        if (array_key_exists('position', $data)) {
            $gm->position = (int)$data['position'];
        }
        if (array_key_exists('status', $data)) {
            $newStatus = (string)$data['status'];
            if ($newStatus === GroupModule::STATUS_ACTIVE) {
                return $this->activateGroupModule($actor, $id);
            }
            $gm->status = $newStatus;
        }
        if (array_key_exists('started_at', $data)) {
            $gm->started_at = $data['started_at'] ? str_replace('T', ' ', (string)$data['started_at']) : null;
        }
        if (array_key_exists('finished_at', $data)) {
            $gm->finished_at = $data['finished_at'] ? str_replace('T', ' ', (string)$data['finished_at']) : null;
        }

        if ($gm->save()) {
            return ['success' => true, 'data' => StaffDomainSerializer::groupModule($gm)];
        }

        return ['success' => false, 'errors' => $gm->getErrors()];
    }

    public function lessons(Admins $actor, ?int $groupId = null, ?int $groupModuleId = null): array
    {
        $query = Lesson::find()->with(['groupModule.group', 'groupModule.module', 'tutor']);

        if ($groupModuleId > 0) {
            $gm = GroupModule::findOne($groupModuleId);
            if (!$gm) {
                return $this->fail('Учебный модуль не найден.');
            }
            if (!$actor->isAdmin()) {
                $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
                if (!in_array((int)$gm->group_id, $allowed, true)) {
                    return $this->fail('Доступ запрещён.', 403, 'forbidden');
                }
            }
            $query->where(['group_module_id' => $groupModuleId])->orderBy(['lesson_number' => SORT_ASC]);
        } elseif ($groupId > 0) {
            if (!$actor->isAdmin()) {
                $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
                if (!in_array($groupId, $allowed, true)) {
                    return $this->fail('Доступ запрещён.', 403, 'forbidden');
                }
            }
            $query->innerJoinWith('groupModule')->where(['group_modules.group_id' => $groupId])->orderBy(['starts_at' => SORT_ASC]);
        } else {
            return $this->fail('Требуется указать group_id или group_module_id.');
        }

        $lessons = $query->all();
        $lessonIds = array_map(static fn (Lesson $lesson): int => (int)$lesson->id, $lessons);
        $attendanceStats = [];
        $homeworkStats = [];
        if ($lessonIds !== []) {
            $attendanceRows = (new Query())
                ->select([
                    'lesson_id',
                    'attendance_count' => new Expression('COUNT(*)'),
                    'present_count' => new Expression("SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END)"),
                    'absent_count' => new Expression("SUM(CASE WHEN status IN ('absent','excused') THEN 1 ELSE 0 END)"),
                ])
                ->from(Attendance::tableName())
                ->where(['lesson_id' => $lessonIds])
                ->groupBy('lesson_id')
                ->all();
            foreach ($attendanceRows as $row) {
                $attendanceStats[(int)$row['lesson_id']] = $row;
            }
            $homeworkRows = (new Query())
                ->select([
                    'lesson_id',
                    'homework_count' => new Expression('COUNT(*)'),
                ])
                ->from(Homework::tableName())
                ->where(['lesson_id' => $lessonIds])
                ->groupBy('lesson_id')
                ->all();
            foreach ($homeworkRows as $row) {
                $homeworkStats[(int)$row['lesson_id']] = (int)$row['homework_count'];
            }
        }

        $data = array_map(static function (Lesson $lesson) use ($attendanceStats, $homeworkStats): array {
            $lessonId = (int)$lesson->id;
            $stats = $attendanceStats[$lessonId] ?? [];
            if (!isset($stats['homework_count'])) {
                $stats['homework_count'] = $homeworkStats[$lessonId] ?? 0;
            }

            return StaffDomainSerializer::lesson($lesson, $stats);
        }, $lessons);

        return [
            'success' => true,
            'data' => $data,
        ];
    }

    public function lesson(Admins $actor, int $lessonId): array
    {
        $lesson = Lesson::find()
            ->where(['id' => $lessonId])
            ->with([
                'groupModule.group',
                'groupModule.module',
                'tutor',
                'attendance.typingRecords.trainer',
                'homeworks.assignments.submission',
            ])
            ->one();

        if (!$lesson) {
            return $this->fail('Занятие не найдено.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$lesson->groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $eligibleStudents = $lesson->getEligibleStudentsQuery()->all();

        $homeworks = [];
        foreach ($lesson->homeworks as $homework) {
            $assignments = $homework->assignments;
            $submissionsCount = 0;
            $acceptedCount = 0;
            $pendingCount = 0;
            foreach ($assignments as $assignment) {
                $submission = $assignment->submission;
                if (!$submission) {
                    continue;
                }
                $submissionsCount++;
                if ($submission->status === HomeworkSubmission::STATUS_ACCEPTED) {
                    $acceptedCount++;
                } elseif (in_array($submission->status, [
                    HomeworkSubmission::STATUS_SUBMITTED,
                    HomeworkSubmission::STATUS_IN_REVIEW,
                ], true)) {
                    $pendingCount++;
                }
            }
            $homeworks[] = [
                'id' => (int)$homework->id,
                'lesson_id' => (int)$homework->lesson_id,
                'title' => $homework->title,
                'description' => $homework->description,
                'deadline_at' => $homework->deadline_at,
                'author_id' => (int)$homework->author_id,
                'assigned_count' => count($assignments),
                'submissions_count' => $submissionsCount,
                'accepted_count' => $acceptedCount,
                'pending_count' => $pendingCount,
            ];
        }
        usort($homeworks, static fn (array $a, array $b): int => $b['id'] <=> $a['id']);

        $attendanceRows = $lesson->attendance;
        $presentCount = count(array_filter(
            $attendanceRows,
            static fn (Attendance $a): bool => in_array($a->status, [Attendance::STATUS_PRESENT, Attendance::STATUS_LATE], true)
        ));
        $absentCount = count(array_filter(
            $attendanceRows,
            static fn (Attendance $a): bool => in_array($a->status, [Attendance::STATUS_ABSENT, Attendance::STATUS_EXCUSED], true)
        ));

        return [
            'success' => true,
            'lesson' => StaffDomainSerializer::lesson($lesson, [
                'attendance_count' => count($attendanceRows),
                'present_count' => $presentCount,
                'absent_count' => $absentCount,
                'homework_count' => count($lesson->homeworks),
            ]),
            'eligible_students' => StaffDomainSerializer::students($eligibleStudents),
            'attendance' => array_map(
                static fn (Attendance $record): array => StaffDomainSerializer::attendanceWithLesson($record, $lesson),
                $attendanceRows
            ),
            'homeworks' => $homeworks,
        ];
    }

    public function createLesson(Admins $actor, array $data): array
    {
        $groupModuleId = (int)($data['group_module_id'] ?? 0);
        if ($groupModuleId <= 0) {
            return $this->fail('Требуется group_module_id.');
        }

        $groupModule = GroupModule::findOne($groupModuleId);
        if (!$groupModule) {
            return $this->fail('Учебный модуль группы не найден.');
        }

        $groupId = (int)$groupModule->group_id;
        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array($groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $startsAt = !empty($data['starts_at']) ? str_replace('T', ' ', trim((string)$data['starts_at'])) : null;
        if (empty($startsAt)) {
            return $this->fail('Требуется starts_at.');
        }

        $datePart = substr($startsAt, 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePart)) {
            $existingLesson = Lesson::find()
                ->where(['group_module_id' => $groupModuleId])
                ->andWhere(['>=', 'starts_at', $datePart . ' 00:00:00'])
                ->andWhere(['<=', 'starts_at', $datePart . ' 23:59:59'])
                ->orderBy(['id' => SORT_ASC])
                ->one();
            if ($existingLesson) {
                return [
                    'success' => true,
                    'data' => StaffDomainSerializer::lesson($existingLesson),
                    'existing' => true,
                ];
            }
        }

        $nextNum = Lesson::nextLessonNumber($groupModuleId);
        $lessonNumber = !empty($data['lesson_number']) ? (int)$data['lesson_number'] : $nextNum;

        $lesson = new Lesson([
            'group_module_id' => $groupModuleId,
            'lesson_number' => $lessonNumber,
            'starts_at' => $startsAt,
            'ends_at' => !empty($data['ends_at']) ? str_replace('T', ' ', trim((string)$data['ends_at'])) : null,
            'tutor_id' => !empty($data['tutor_id']) ? (int)$data['tutor_id'] : (int)$actor->id,
            'status' => $data['status'] ?? Lesson::STATUS_SCHEDULED,
        ]);

        if ($lesson->save()) {
            return ['success' => true, 'data' => StaffDomainSerializer::lesson($lesson)];
        }

        return ['success' => false, 'errors' => $lesson->getErrors()];
    }

    public function updateLesson(Admins $actor, int $lessonId, array $data): array
    {
        $lesson = Lesson::findOne($lessonId);
        if (!$lesson) {
            return $this->fail('Занятие не найдено.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$lesson->groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        if (array_key_exists('starts_at', $data)) {
            $lesson->starts_at = str_replace('T', ' ', (string)$data['starts_at']);
        }
        if (array_key_exists('ends_at', $data)) {
            $lesson->ends_at = !empty($data['ends_at']) ? str_replace('T', ' ', (string)$data['ends_at']) : null;
        }
        if (array_key_exists('lesson_number', $data)) {
            $lesson->lesson_number = (int)$data['lesson_number'];
        }
        if (array_key_exists('status', $data)) {
            $lesson->status = (string)$data['status'];
        }
        if (array_key_exists('tutor_id', $data)) {
            $lesson->tutor_id = !empty($data['tutor_id']) ? (int)$data['tutor_id'] : null;
        }

        if ($lesson->save()) {
            return ['success' => true, 'data' => StaffDomainSerializer::lesson($lesson)];
        }

        return ['success' => false, 'errors' => $lesson->getErrors()];
    }

    public function deleteLesson(Admins $actor, int $lessonId): array
    {
        $lesson = Lesson::findOne($lessonId);
        if (!$lesson) {
            return $this->fail('Занятие не найдено.');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$lesson->groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $lesson->delete();
        return ['success' => true, 'message' => 'Занятие удалено.'];
    }

    /**
     * @return array<string,mixed>
     */
    public function trainers(Admins $actor): array
    {
        if (!$this->canReadAssignedGroups($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $query = Trainers::find()->where(['is_active' => 1]);

        return [
            'success' => true,
            'data' => array_map([StaffDomainSerializer::class, 'typingTrainer'], $query->all()),
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function adminGroups(Admins $actor, array $data): array
    {
        $query = AdminGroup::find();
        if ($actor->isAdmin()) {
            $adminId = (int)($data['admin_id'] ?? 0);
            if ($adminId > 0) {
                if (!Admins::find()->where(['id' => $adminId])->exists()) {
                    return $this->fail('Сотрудник не найден.');
                }
                $query->andWhere(['admin_id' => $adminId]);
            }
        } elseif ($this->canReadAssignedGroups($actor)) {
            // Tutor/helper всегда видят только свои связи. Client-controlled admin_id игнорируется.
            $query->andWhere(['admin_id' => (int)$actor->id]);
        } else {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $adminGroups = $query->all();
        $groupIds = array_values(array_unique(array_map(
            static fn ($adminGroup): int => (int)$adminGroup->group_id,
            $adminGroups
        )));
        $groupsById = $groupIds === []
            ? []
            : Groups::find()->select(['id', 'name'])->where(['id' => $groupIds])->indexBy('id')->all();
        $studentCounts = [];
        if ($groupIds !== []) {
            $rows = StudentGroupMembership::find()
                ->select('group_id, COUNT(*) AS student_count')
                ->where(['group_id' => $groupIds, 'status' => 'active'])
                ->andWhere(['left_at' => null])
                ->groupBy('group_id')
                ->asArray()
                ->all();
            foreach ($rows as $row) {
                $studentCounts[(int)$row['group_id']] = (int)$row['student_count'];
            }
        }

        $result = [];
        foreach ($adminGroups as $adminGroup) {
            $groupId = (int)$adminGroup->group_id;
            $group = $groupsById[$groupId] ?? null;
            $result[] = [
                'admin_id' => (int)$adminGroup->admin_id,
                'group_id' => $groupId,
                'group_name' => $group ? $group->name : 'Группа не найдена',
                'student_count' => $studentCounts[$groupId] ?? 0,
            ];
        }

        return [
            'success' => true,
            'data' => $result
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateStaffGroups(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $id = (int)($data['id'] ?? 0);
        $groups = $data['groups'] ?? [];
        if ($id <= 0 || !is_array($groups)) {
            return $this->fail('Требуются id и groups.');
        }
        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Сотрудник не найден.');
        }
        if (!$this->canManageStaffTarget($actor, $admin)) {
            return $this->fail('Суперадмина может менять только суперадмин.', 403, 'forbidden');
        }

        $unique_group_ids = array_values(array_unique(array_map('intval', $groups)));
        foreach ($unique_group_ids as $group_id) {
            if (!Groups::find()->where(['id' => $group_id])->exists()) {
                return $this->fail("Группа с ID {$group_id} не найдена.");
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            AdminGroup::deleteAll(['admin_id' => $id]);
            foreach (array_values(array_unique(array_map('intval', $groups))) as $group_id) {
                $link = new AdminGroup();
                $link->admin_id = $id;
                $link->group_id = $group_id;
                if (!$link->save()) {
                    $transaction->rollBack();
                    return ['success' => false, 'message' => 'Не удалось сохранить связь с группой.', 'errors' => $link->getErrors()];
                }
            }
            $transaction->commit();

            (new AuditService())->record('staff.update_groups', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'staff',
                'subject_id' => (string)$id,
                'summary' => sprintf('Обновлены группы сотрудника %s: назначено %d групп', $admin->fullName, count($unique_group_ids)),
                'metadata' => [
                    'staff_id' => $id,
                    'staff_name' => $admin->fullName,
                    'groups' => $unique_group_ids,
                ],
            ]);
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        return ['success' => true, 'message' => 'Группы обновлены.'];
    }

    /**
     * @return array<string,mixed>
     */
    public function deleteStaff(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        if ($id <= 0) {
            return $this->fail('Требуется id сотрудника.');
        }
        if ((int)$actor->id === $id) {
            return $this->fail('Нельзя удалить собственную учётную запись.');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Сотрудник не найден.');
        }
        if (!$this->canManageStaffTarget($actor, $admin)) {
            return $this->fail('Системный суперадмин не может быть удалён.');
        }
        if ($admin->isAdmin()) {
            $adminCount = Admins::find()->where(['role' => ['admin', 'Администратор']])->count();
            if ((int)$adminCount <= 1) {
                return $this->fail('Нельзя удалить последнего администратора.');
            }
        }

        if (Homework::find()->where(['author_id' => $id])->exists()) {
            return $this->fail('Нельзя удалить сотрудника: у него есть созданные домашние задания.');
        }
        if (TrainerNotes::find()->where(['admin_id' => $id])->exists()) {
            return $this->fail('Нельзя удалить сотрудника: у него есть заметки тьютора.');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            AdminGroup::deleteAll(['admin_id' => $id]);
            Tasks::deleteAll(['admin_id' => $id]);
            ParentInvites::updateAll(['created_by' => (int)$actor->id], ['created_by' => $id]);

            $chatUserId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + $id;
            (new ChatParticipantService())->deleteParticipantEverywhereForChatUser($chatUserId);
            MessageStatus::deleteAll([
                'or',
                ['reader_type' => PrincipalResolver::ACTOR_STAFF, 'reader_principal_id' => $id],
                ['user_id' => $chatUserId],
            ]);
            Message::deleteAll([
                'or',
                ['sender_type' => PrincipalResolver::ACTOR_STAFF, 'sender_principal_id' => $id],
                ['sender_id' => $chatUserId],
            ]);

            (new SessionService())->revokeAll(PrincipalResolver::ACTOR_STAFF, $id);

            $staffName = $admin->fullName;
            if ($admin->delete() === false) {
                $transaction->rollBack();
                $errors = $admin->getErrors();
                $message = $errors ? (string)reset($errors)[0] : 'Не удалось удалить сотрудника.';

                return $this->fail($message);
            }

            (new AuditService())->record('staff.delete', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'staff',
                'subject_id' => (string)$id,
                'summary' => 'Удалён сотрудник ' . $staffName,
                'metadata' => ['staff_id' => $id, 'staff_name' => $staffName, 'staff_email' => $admin->email],
            ]);

            $transaction->commit();

            return ['success' => true, 'message' => 'Сотрудник удалён.'];
        } catch (\yii\db\IntegrityException $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }

            return $this->fail('Нельзя удалить сотрудника: есть связанные данные.');
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateStaffRole(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $id = (int)($data['id'] ?? 0);
        $role = trim((string)($data['role'] ?? ''));
        if ($id <= 0 || $role === '') {
            return $this->fail('Требуются id и role.');
        }

        if ((int)$actor->id === $id) {
            return $this->fail('Нельзя изменить свою собственную роль.');
        }

        $admin = Admins::findOne($id);
        if (!$admin instanceof Admins) {
            return $this->fail('Сотрудник не найден.');
        }
        if (!$this->canManageStaffTarget($actor, $admin)) {
            return $this->fail('Суперадмина может менять только суперадмин.', 403, 'forbidden');
        }

        $roleLower = mb_strtolower($role, 'UTF-8');
        if (in_array($roleLower, ['superadmin', 'суперадмин'], true) && !$admin->isSuperAdmin()) {
            return $this->fail('Суперадмин задаётся только системной настройкой.', 403, 'forbidden');
        }

        $isNewRoleAdmin = ($roleLower === 'admin' || $roleLower === 'администратор' || $roleLower === 'superadmin' || $roleLower === 'суперадмин');

        if ($admin->isAdmin() && !$isNewRoleAdmin) {
            $adminCount = Admins::find()->where(['role' => ['admin', 'Администратор']])->count();
            if ($adminCount <= 1) {
                return $this->fail('Нельзя понизить последнего администратора.');
            }
        }

        $oldRole = (string)$admin->role;
        $admin->role = $role;

        if ($admin->save()) {
            (new AuditService())->record('staff.update_role', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'staff',
                'subject_id' => (string)$id,
                'summary' => sprintf('Изменена роль сотрудника %s: %s → %s', $admin->fullName, $oldRole, $admin->role),
                'changes' => [
                    'role' => ['before' => $oldRole, 'after' => $admin->role],
                ],
                'metadata' => ['staff_id' => $id, 'staff_name' => $admin->fullName],
            ]);
            return ['success' => true, 'role' => $admin->role];
        }

        return ['success' => false, 'message' => 'Не удалось сохранить роль.', 'errors' => $admin->getErrors()];
    }

    /**
     * @param Admins $actor
     * @return array<string,mixed>
     */
    public function attendance(Admins $actor): array
    {
        $query = Attendance::find()->innerJoinWith('lesson.groupModule')->with('typingRecords.trainer');
        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            $query->andWhere(['group_modules.group_id' => $allowed_group_ids]);
        }
        return [
            'success' => true,
            'data' => array_map(
                static fn (Attendance $record): array => StaffDomainSerializer::attendanceWithLesson($record, $record->lesson),
                $query->all()
            ),
        ];
    }

    /**
     * @param Admins $actor
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function attendanceByDate(Admins $actor, array $query): array
    {
        $date = $this->normalizeDate(trim((string)($query['date'] ?? '')));
        $groupId = (int)($query['group_id'] ?? 0);
        $builder = Attendance::find()
            ->innerJoinWith('lesson.groupModule')
            ->with('typingRecords.trainer');
        if (!$actor->isAdmin()) {
            $allowedGroupIds = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            $builder->andWhere(['group_modules.group_id' => $allowedGroupIds]);
        }
        if ($groupId > 0) {
            $builder->andWhere(['group_modules.group_id' => $groupId]);
        }
        if ($date !== '') {
            $builder->andWhere(['like', 'lessons.starts_at', $date . '%', false]);
        }

        return [
            'success' => true,
            'data' => array_map(
                static fn (Attendance $record): array => StaffDomainSerializer::attendanceWithLesson($record, $record->lesson),
                $builder->all()
            ),
        ];
    }

    /**
     * @param Admins $actor
     * @param array<int,array<string,mixed>> $records
     * @return array<string,mixed>
     */
    public function saveAttendance(Admins $actor, array $records): array
    {
        if ($records === []) {
            return $this->fail('Данные посещаемости пустые.');
        }

        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
        } else {
            $allowed_group_ids = [];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $saved = [];
            $touchedLessons = [];

            foreach ($records as $index => $recordData) {
                $form = new \backend\forms\AttendanceRecordForm();
                $form->setAttributes($recordData);

                if (!$form->validate()) {
                    $transaction->rollBack();
                    return [
                        'success' => false,
                        'message' => "Ошибка проверки данных в строке {$index}.",
                        'errors' => $form->getErrors(),
                    ];
                }

                $studentId = (int)$form->student_id;
                $lessonId = (int)($form->lesson_id ?? 0);
                if ($lessonId <= 0) {
                    $transaction->rollBack();
                    return $this->fail("Занятие не указано (lesson_id required) в строке {$index}.");
                }

                $lesson = Lesson::findOne($lessonId);
                if (!$lesson) {
                    $transaction->rollBack();
                    return $this->fail("Занятие {$lessonId} не найдено для записи {$index}.");
                }

                $lessonGroupId = (int)$lesson->groupId;
                if (!$actor->isAdmin() && !in_array($lessonGroupId, $allowed_group_ids, true)) {
                    $transaction->rollBack();
                    return $this->fail("Нет доступа к группе {$lessonGroupId}.", 403, 'forbidden');
                }

                // Verify student belonged to this group at the date of the lesson
                $isEligible = StudentGroupMembership::find()
                    ->where(['student_id' => $studentId, 'group_id' => $lessonGroupId])
                    ->andWhere(['<=', 'joined_at', $lesson->starts_at])
                    ->andWhere([
                        'or',
                        ['left_at' => null],
                        ['>=', 'left_at', $lesson->starts_at],
                    ])
                    ->exists();

                if (!$isEligible) {
                    $transaction->rollBack();
                    return $this->fail("Ученик {$studentId} не состоял в группе {$lessonGroupId} на дату занятия {$lesson->starts_at}.");
                }

                $attendance = Attendance::findOne([
                    'lesson_id' => (int)$lesson->id,
                    'student_id' => $studentId,
                ]) ?: new Attendance();

                $attendance->lesson_id = (int)$lesson->id;
                $attendance->student_id = $studentId;
                $attendance->status = $form->status;
                $attendance->additional_cyberon = (int)($recordData['additional_cyberon'] ?? 0);
                $attendance->penalty = (int)($recordData['penalty'] ?? 0);
                $attendance->penalty_count = (int)($recordData['penalty_count'] ?? 0);
                $attendance->cyberon = (int)($recordData['cyberon'] ?? 0);
                $attendance->restorative = (int)($recordData['restorative'] ?? 0);
                $attendance->comment = isset($recordData['comment']) ? (string)$recordData['comment'] : null;

                $this->stampAttendanceAuthor($attendance, $actor);
                if (!$attendance->save()) {
                    $transaction->rollBack();
                    return [
                        'success' => false,
                        'message' => "Не удалось сохранить запись посещаемости в строке {$index}.",
                        'errors' => $attendance->getErrors(),
                    ];
                }

                $serializedAttendance = StaffDomainSerializer::attendance($attendance);
                $saved[] = $serializedAttendance;
                $touchedLessons[$lesson->id] = $lesson;

                // Typing records linked strictly via attendance_id + trainer_id
                $typingRecordsToSave = [];
                if (!empty($recordData['typing_records']) && is_array($recordData['typing_records'])) {
                    $typingRecordsToSave = $recordData['typing_records'];
                } elseif (!empty($recordData['trainer_id'])) {
                    $typingRecordsToSave[] = $recordData;
                }

                foreach ($typingRecordsToSave as $tr) {
                    $trainerId = (int)($tr['trainer_id'] ?? 0);
                    if ($trainerId <= 0 && !empty($tr['selected_trainer'])) {
                        $selectedTrainer = (string)$tr['selected_trainer'];
                        $t = Trainers::findOne(['value' => $selectedTrainer])
                            ?: Trainers::findOne(['name' => $selectedTrainer])
                            ?: Trainers::findOne(['id' => (int)$selectedTrainer]);
                        if ($t) {
                            $trainerId = (int)$t->id;
                        }
                    }
                    if ($trainerId <= 0) {
                        continue;
                    }

                    $typingRecord = TypingRecords::findOne([
                        'attendance_id' => (int)$attendance->id,
                        'trainer_id' => $trainerId,
                    ]) ?: new TypingRecords();

                    $typingRecord->attendance_id = (int)$attendance->id;
                    $typingRecord->trainer_id = $trainerId;
                    $typingRecord->typing_time = isset($tr['typing_time']) ? (string)$tr['typing_time'] : null;
                    $typingRecord->typing_speed = isset($tr['typing_speed']) ? (string)$tr['typing_speed'] : null;
                    $typingRecord->typing_accuracy = isset($tr['typing_accuracy']) ? (string)$tr['typing_accuracy'] : null;
                    $typingRecord->typing_typed = isset($tr['typing_typed']) ? (string)$tr['typing_typed'] : null;
                    $typingRecord->typed_word = isset($tr['typed_word']) ? (string)$tr['typed_word'] : null;
                    $this->stampTypingRecordAuthor($typingRecord, $actor);
                    if (!$typingRecord->save()) {
                        $transaction->rollBack();
                        return ['success' => false, 'message' => 'Не удалось сохранить результаты тренажёра.', 'errors' => $typingRecord->getErrors()];
                    }
                }
            }

            // Mark touched lessons as completed and recalculate module progress
            $touchedModuleIds = [];
            foreach ($touchedLessons as $l) {
                if ($l->status !== Lesson::STATUS_COMPLETED) {
                    $l->status = Lesson::STATUS_COMPLETED;
                    $l->save(false);
                }
                $touchedModuleIds[] = (int)$l->group_module_id;
            }

            $updatedModules = [];
            foreach (array_unique($touchedModuleIds) as $groupModuleId) {
                if ($groupModuleId <= 0) {
                    continue;
                }
                $groupModule = GroupModule::findOne($groupModuleId);
                if (!$groupModule instanceof GroupModule) {
                    continue;
                }
                if ($groupModule->syncStatusFromProgress()) {
                    $updatedModules[] = $groupModule;
                    $nextModule = GroupModule::find()
                        ->where([
                            'group_id' => $groupModule->group_id,
                            'status' => GroupModule::STATUS_PLANNED,
                        ])
                        ->andWhere(['>', 'position', $groupModule->position])
                        ->orderBy(['position' => SORT_ASC])
                        ->one();
                    if ($nextModule instanceof GroupModule) {
                        $nextModule->status = GroupModule::STATUS_ACTIVE;
                        if (!$nextModule->started_at) {
                            $nextModule->started_at = date('Y-m-d H:i:s');
                        }
                        $nextModule->save(false);
                        $updatedModules[] = $nextModule;
                    }
                }
            }

            (new AuditService())->record('attendance.save', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'attendance',
                'subject_id' => (string)($saved[0]['id'] ?? 0),
                'summary' => sprintf('Посещаемость: «%d записей»', count($saved)),
            ]);

            $transaction->commit();
            return [
                'success' => true,
                'data' => $saved,
                'modules' => array_map([StaffDomainSerializer::class, 'groupModule'], $updatedModules),
            ];
        } catch (\Throwable $exception) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }
    }

    public function saveLessonAttendance(Admins $actor, int $lessonId, array $records): array
    {
        $lesson = Lesson::findOne($lessonId);
        if (!$lesson) {
            return $this->fail('Занятие не найдено.');
        }

        foreach ($records as &$r) {
            $r['lesson_id'] = $lessonId;
        }
        unset($r);

        return $this->saveAttendance($actor, $records);
    }

    public function saveRestorative(Admins $actor, array $records): array
    {
        if ($records === []) {
            return $this->fail('Данные отработки пустые.');
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $updated = [];
            foreach ($records as $index => $recordData) {
                $attendance = null;
                $attendanceId = (int)($recordData['attendance_id'] ?? $recordData['id'] ?? 0);
                if ($attendanceId > 0) {
                    $attendance = Attendance::findOne($attendanceId);
                } elseif (!empty($recordData['lesson_id']) && !empty($recordData['student_id'])) {
                    $attendance = Attendance::findOne([
                        'lesson_id' => (int)$recordData['lesson_id'],
                        'student_id' => (int)$recordData['student_id'],
                    ]);
                }

                if (!$attendance) {
                    $transaction->rollBack();
                    return $this->fail("Запись посещаемости не найдена для строки {$index}.");
                }

                if (!$actor->isAdmin()) {
                    $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
                    if (!in_array((int)$attendance->lesson->groupId, $allowed, true)) {
                        $transaction->rollBack();
                        return $this->fail('Доступ запрещён.', 403, 'forbidden');
                    }
                }

                $attendance->restorative = (int)($recordData['restorative'] ?? 1);
                $this->stampAttendanceAuthor($attendance, $actor);
                if (!$attendance->save(false)) {
                    $transaction->rollBack();
                    return [
                        'success' => false,
                        'message' => "Не удалось сохранить восстановительное занятие в строке {$index}.",
                        'errors' => $attendance->getErrors(),
                    ];
                }
                $updated[] = StaffDomainSerializer::attendance($attendance);
            }

            (new AuditService())->record('attendance.saveRestorative', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'attendance',
                'subject_id' => (string)($updated[0]['id'] ?? 0),
                'summary' => sprintf('Отработка: «%d записей»', count($updated)),
            ]);

            $transaction->commit();
            return ['success' => true, 'data' => $updated];
        } catch (\Throwable $e) {
            if ($transaction && $transaction->isActive) {
                $transaction->rollBack();
            }
            return ['success' => false, 'message' => 'Ошибка при сохранении отработки: ' . $e->getMessage()];
        }
    }

    public function records(Admins $actor, array $data): array
    {
        return (new AttendanceRecordsService())->getGroupDateRecords($actor, $data);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function recordSelect(Admins $actor, array $data): array
    {
        return (new AttendanceRecordsService())->getTrainerUserRecords($actor, $data);
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function loadTasks(Admins $actor, array $data): array
    {
        // Actor id from bearer context only, never from client
        $adminId = (int)$actor->id;

        $tasks = Tasks::find()->where(['admin_id' => $adminId])->all();
        $serialized = array_map([StaffDomainSerializer::class, 'task'], $tasks);

        return [
            'success' => true,
            'data' => $serialized,
            'tasks' => $serialized,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function createTask(Admins $actor, array $data): array
    {
        $direction = trim((string)($data['direction'] ?? ''));
        if ($direction === '') {
            return $this->fail('Требуется direction.');
        }

        $date = trim((string)($data['date'] ?? ''));
        if ($date === '' && !empty($data['deadline'])) {
            $deadlineParts = preg_split('/[\sT]+/', trim((string)$data['deadline']));
            if (!empty($deadlineParts[0])) {
                $date = $deadlineParts[0];
                $data['date'] = $date;
            }
            if (empty($data['time']) && !empty($deadlineParts[1])) {
                $data['time'] = substr($deadlineParts[1], 0, 5);
            }
        }

        if ($date === '') {
            return $this->fail('Требуется date.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->normalizeDate($date))) {
            return $this->fail('Некорректная дата. Нужный формат: YYYY-MM-DD или DD.MM.YYYY.');
        }

        $task = new Tasks();
        $this->assignTask($task, $data, $actor);

        if ($task->save()) {
            $isNote = ($task->direction === 'note');
            $action = $isNote ? 'note.create' : 'task.create';
            $summary = ($isNote ? 'Создана заметка: ' : 'Создана задача: ') . ($task->title ?: ('#' . $task->id));

            (new AuditService())->record($action, 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'task',
                'subject_id' => (string)$task->id,
                'summary' => $summary,
                'metadata' => [
                    'title' => $task->title,
                    'direction' => $task->direction,
                    'date' => $task->date,
                    'time' => $task->time,
                    'deadline' => $task->deadline,
                ],
            ]);
            $serializedTask = StaffDomainSerializer::task($task);
            return [
                'success' => true,
                'task' => $serializedTask,
                'tasks' => [$serializedTask],
            ];
        }

        return ['success' => false, 'errors' => $task->getErrors()];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateTask(Admins $actor, int $id, array $data): array
    {
        $task = Tasks::findOne($id);
        if (!$task instanceof Tasks) {
            return $this->fail('Задача не найдена.');
        }
        if (!$actor->isAdmin() && (int)$task->admin_id !== (int)$actor->id) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        if (array_key_exists('direction', $data)) {
            $direction = trim((string)$data['direction']);
            if ($direction === '') {
                $data['direction'] = 'task';
            }
        }

        if (empty($data['date']) && !empty($data['deadline'])) {
            $deadlineParts = preg_split('/[\sT]+/', trim((string)$data['deadline']));
            if (!empty($deadlineParts[0])) {
                $data['date'] = $deadlineParts[0];
            }
            if (empty($data['time']) && !empty($deadlineParts[1])) {
                $data['time'] = substr($deadlineParts[1], 0, 5);
            }
        }

        if (array_key_exists('date', $data)) {
            $date = trim((string)$data['date']);
            if ($date === '') {
                return $this->fail('date не может быть пустым.');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->normalizeDate($date))) {
                return $this->fail('Некорректная дата. Нужный формат: YYYY-MM-DD или DD.MM.YYYY.');
            }
        }

        $this->assignTask($task, $data, $actor);

        if ($task->save()) {
            $isNote = ($task->direction === 'note');
            $action = $isNote ? 'note.update' : 'task.update';
            $summary = ($isNote ? 'Обновлена заметка: ' : 'Обновлена задача: ') . ($task->title ?: ('#' . $task->id));

            (new AuditService())->record($action, 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'task',
                'subject_id' => (string)$task->id,
                'summary' => $summary,
                'metadata' => [
                    'title' => $task->title,
                    'direction' => $task->direction,
                    'date' => $task->date,
                    'time' => $task->time,
                    'deadline' => $task->deadline,
                ],
            ]);
            $serializedTask = StaffDomainSerializer::task($task);
            return [
                'success' => true,
                'task' => $serializedTask,
                'tasks' => [$serializedTask],
            ];
        }

        return ['success' => false, 'errors' => $task->getErrors()];
    }

    /**
     * @return array<string,mixed>
     */
    public function deleteTask(Admins $actor, int $id): array
    {
        $task = Tasks::findOne($id);
        if (!$task instanceof Tasks) {
            return $this->fail('Задача не найдена.');
        }
        if (!$actor->isAdmin() && (int)$task->admin_id !== (int)$actor->id) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $isNote = ($task->direction === 'note');
        $action = $isNote ? 'note.delete' : 'task.delete';
        $summary = ($isNote ? 'Удалена заметка: ' : 'Удалена задача: ') . ($task->title ?: ('#' . $task->id));
        $taskTitle = $task->title;
        $direction = $task->direction;

        if ($task->delete() !== false) {
            (new AuditService())->record($action, 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => $actor->id,
                'subject_type' => 'task',
                'subject_id' => (string)$id,
                'summary' => $summary,
                'metadata' => [
                    'title' => $taskTitle,
                    'direction' => $direction,
                ],
            ]);
            return ['success' => true, 'message' => 'Задача удалена.'];
        }
        
        return $this->fail('Не удалось удалить задачу.');
    }

    /**
     * @param Admins $actor
     * @param array<string,mixed> $query
     * @return array<string,mixed>
     */
    public function birthdays(Admins $actor, array $query): array
    {
        $parseDate = static function (string $value): ?DateTime {
            $value = trim($value);
            if ($value === '' || $value === '0000-00-00') {
                return null;
            }

            foreach (['!Y-m-d', '!d.m.Y'] as $format) {
                $parsed = DateTime::createFromFormat($format, $value);
                if ($parsed instanceof DateTime) {
                    return $parsed;
                }
            }

            $timestamp = strtotime($value);
            if ($timestamp === false) {
                return null;
            }

            return (new DateTime())->setTimestamp($timestamp);
        };

        $startDate = $parseDate((string)($query['start_date'] ?? ''))
            ?? new DateTime(date('Y-m-01'));
        $endDate = $parseDate((string)($query['end_date'] ?? ''))
            ?? new DateTime($startDate->format('Y-m-t'));
        if ($endDate < $startDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $startYmd = $startDate->format('Y-m-d');
        $endYmd = $endDate->format('Y-m-d');
        $startYear = (int)$startDate->format('Y');
        $endYear = (int)$endDate->format('Y');

        $birthdayQuery = (new Query())
            ->select([
                'users.id AS user_id',
                'users.first_name',
                'users.last_name',
                'users.birthdate',
                'groups.id AS group_id',
                'groups.name AS group_name',
                'groups.time AS group_time',
            ])
            ->from('users')
            ->innerJoin('student_group_memberships sgm', 'sgm.student_id = users.id AND sgm.status = "active" AND sgm.left_at IS NULL')
            ->innerJoin('groups', 'sgm.group_id = groups.id')
            ->andWhere(['not', ['users.birthdate' => null]]);

        if (!$actor->isAdmin()) {
            $allowed_group_ids = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            $birthdayQuery->andWhere(['groups.id' => $allowed_group_ids]);
        }

        $tasks = [];
        foreach ($birthdayQuery->all() as $birthday) {
            $birthDate = $parseDate((string)$birthday['birthdate']);
            if (!$birthDate) {
                continue;
            }

            $birthYear = (int)$birthDate->format('Y');
            $month = (int)$birthDate->format('n');
            $day = (int)$birthDate->format('j');

            for ($year = $startYear; $year <= $endYear; $year++) {
                $occurrenceDay = $day;
                if (!checkdate($month, $occurrenceDay, $year)) {
                    if ($month === 2 && $day === 29) {
                        $occurrenceDay = 28;
                    } else {
                        continue;
                    }
                }

                $occurrenceYmd = sprintf('%04d-%02d-%02d', $year, $month, $occurrenceDay);
                if ($occurrenceYmd < $startYmd || $occurrenceYmd > $endYmd) {
                    continue;
                }

                $tasks[] = [
                    'direction' => 'happy',
                    'title' => 'happy',
                    'description' => trim((string)$birthday['first_name'] . ' ' . (string)$birthday['last_name']),
                    'date' => $occurrenceYmd,
                    'time' => $birthday['group_time'],
                    'group_name' => $birthday['group_name'],
                    'user_id' => (int)$birthday['user_id'],
                    'age' => $year - $birthYear,
                ];
            }
        }

        usort($tasks, static function (array $left, array $right): int {
            return [
                $left['date'] ?? '',
                $left['time'] ?? '',
                $left['description'] ?? '',
            ] <=> [
                $right['date'] ?? '',
                $right['time'] ?? '',
                $right['description'] ?? '',
            ];
        });

        return ['success' => true, 'tasks' => $tasks];
    }

    public function createStaff(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $firstName = trim((string)($data['first_name'] ?? ''));
        $lastName = trim((string)($data['last_name'] ?? ''));
        $email = mb_strtolower(trim((string)($data['email'] ?? '')), 'UTF-8');
        $roleRaw = trim((string)($data['role'] ?? ''));
        $role = $this->normalizeStaffCreationRole($roleRaw);
        $rawPassword = (string)($data['password'] ?? '');

        $errors = [];
        if ($firstName === '') {
            $errors['first_name'][] = 'Укажите имя.';
        }
        if ($lastName === '') {
            $errors['last_name'][] = 'Укажите фамилию.';
        }
        if ($email === '') {
            $errors['email'][] = 'Укажите email.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'][] = 'Некорректный email.';
        } elseif (!$this->isEmailUnique($email, PrincipalResolver::ACTOR_STAFF, 0)) {
            $errors['email'][] = 'Email уже используется другим аккаунтом.';
        }
        if ($role === '') {
            $errors['role'][] = 'Некорректная роль.';
        }
        if ($role === 'superadmin' && !$actor->isSuperAdmin()) {
            $errors['role'][] = 'Только суперадмин может создать суперадминистратора.';
        }
        if ($rawPassword !== '' && mb_strlen($rawPassword) < 8) {
            $errors['password'][] = 'Пароль должен быть не короче 8 символов.';
        }

        $rawGroups = $data['group_ids'] ?? $data['groups'] ?? [];
        if ($rawGroups === null || $rawGroups === '') {
            $rawGroups = [];
        }
        if (!is_array($rawGroups)) {
            $errors['groups'][] = 'Группы должны быть массивом ID.';
            $rawGroups = [];
        }
        $groupIds = [];
        foreach ($rawGroups as $groupId) {
            $groupId = (int)$groupId;
            if ($groupId > 0) {
                $groupIds[$groupId] = $groupId;
            }
        }
        $groupIds = array_values($groupIds);
        foreach ($groupIds as $groupId) {
            if (!Groups::find()->where(['id' => $groupId])->exists()) {
                $errors['groups'][] = "Группа с ID {$groupId} не найдена.";
            }
        }

        if ($errors !== []) {
            return [
                'success' => false,
                'message' => 'Некорректные данные сотрудника.',
                'errors' => $errors,
                'status' => 422,
                'code' => 'validation_error',
            ];
        }

        $generatedPassword = false;
        $plainPassword = $rawPassword;
        if ($plainPassword === '') {
            $plainPassword = (new PasswordService())->generateTemporaryPassword();
            $generatedPassword = true;
        }

        $admin = new Admins();
        $admin->first_name = $firstName;
        $admin->last_name = $lastName;
        $admin->email = $email;
        $admin->email_normalized = $email;
        $admin->role = $role === 'superadmin' ? 'admin' : $role;
        $admin->password = Yii::$app->security->generatePasswordHash($plainPassword);
        $admin->must_change = $generatedPassword ? 1 : 0;
        $admin->online = 0;

        $transaction = Yii::$app->db->beginTransaction();
        try {
            if (!$admin->save()) {
                $transaction->rollBack();
                return [
                    'success' => false,
                    'message' => 'Не удалось сохранить сотрудника.',
                    'errors' => $admin->getErrors(),
                    'status' => 422,
                    'code' => 'validation_error',
                ];
            }

            if ($role === 'superadmin') {
                Admins::updateAll(['role' => 'superadmin'], ['id' => (int)$admin->id]);
                $admin->role = 'superadmin';
            }

            foreach ($groupIds as $groupId) {
                $link = new AdminGroup();
                $link->admin_id = (int)$admin->id;
                $link->group_id = $groupId;
                if (!$link->save()) {
                    $transaction->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Не удалось привязать группы сотрудника.',
                        'errors' => $link->getErrors(),
                        'status' => 422,
                        'code' => 'validation_error',
                    ];
                }
            }

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('staff.create', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'staff',
            'subject_id' => (string)$admin->id,
            'summary' => 'Создан сотрудник ' . trim($firstName . ' ' . $lastName),
            'metadata' => [
                'staff_id' => (int)$admin->id,
                'staff_email' => $email,
                'role' => $role,
                'groups' => $groupIds,
            ],
        ]);

        $result = [
            'success' => true,
            'staff' => StaffDomainSerializer::staffUserWithGroups($admin),
        ];
        if ($generatedPassword) {
            $result['tempPassword'] = $plainPassword;
        }

        return $result;
    }

    public function deleteGroupModule(Admins $actor, int $id): array
    {
        $gm = GroupModule::findOne($id);
        if (!$gm) {
            return $this->fail('Модуль группы не найден.', 404, 'not_found');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$gm->group_id, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        if (Lesson::find()->where(['group_module_id' => $id])->exists()) {
            return $this->fail('Нельзя удалить модуль группы, пока в нём есть занятия.', 409, 'conflict');
        }

        $groupId = (int)$gm->group_id;
        $moduleId = (int)$gm->module_id;
        if ($gm->delete() === false) {
            return $this->fail('Не удалось удалить модуль группы.');
        }

        (new AuditService())->record('group_module.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'group_module',
            'subject_id' => (string)$id,
            'summary' => 'Удалён модуль группы #' . $id,
            'metadata' => ['group_id' => $groupId, 'module_id' => $moduleId],
        ]);

        return ['success' => true, 'message' => 'Модуль группы удалён.'];
    }

    public function deleteAttendance(Admins $actor, int $id): array
    {
        $attendance = Attendance::findOne($id);
        if (!$attendance instanceof Attendance) {
            return $this->fail('Запись посещаемости не найдена.', 404, 'not_found');
        }
        $lesson = $attendance->lesson;
        if (!$lesson instanceof Lesson) {
            return $this->fail('Занятие не найдено.', 404, 'not_found');
        }

        if (!$actor->isAdmin()) {
            $allowed = AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column();
            if (!in_array((int)$lesson->groupId, $allowed, true)) {
                return $this->fail('Доступ запрещён.', 403, 'forbidden');
            }
        }

        $lessonId = (int)$attendance->lesson_id;
        $studentId = (int)$attendance->student_id;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            TypingRecords::deleteAll(['attendance_id' => $id]);
            if ($attendance->delete() === false) {
                $transaction->rollBack();
                return $this->fail('Не удалось удалить запись посещаемости.');
            }
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('attendance.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'attendance',
            'subject_id' => (string)$id,
            'summary' => 'Удалена запись посещаемости #' . $id,
            'metadata' => ['lesson_id' => $lessonId, 'student_id' => $studentId],
        ]);

        return ['success' => true, 'message' => 'Запись посещаемости удалена.'];
    }

    public function trainer(Admins $actor, int $id): array
    {
        if (!$this->canReadAssignedGroups($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $trainer = Trainers::findOne($id);
        if (!$trainer instanceof Trainers) {
            return $this->fail('Тренажёр не найден.', 404, 'not_found');
        }

        return ['success' => true, 'trainer' => StaffDomainSerializer::trainerRecord($trainer)];
    }

    public function createTrainer(Admins $actor, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $trainer = new Trainers();
        $trainer->name = trim((string)($data['name'] ?? ''));
        $trainer->value = trim((string)($data['value'] ?? ''));
        $trainer->url = array_key_exists('url', $data) ? trim((string)$data['url']) : null;
        if ($trainer->url === '') {
            $trainer->url = null;
        }
        $trainer->is_active = array_key_exists('is_active', $data) ? $this->normalizeFlag($data['is_active']) : 1;
        if ($trainer->is_active === null) {
            return ['success' => false, 'message' => 'Некорректное значение is_active.', 'errors' => ['is_active' => ['Ожидается 0 или 1.']], 'status' => 422, 'code' => 'validation_error'];
        }
        $now = date('Y-m-d H:i:s');
        $trainer->created_at = $now;
        $trainer->updated_at = $now;

        if (!$trainer->save()) {
            return ['success' => false, 'message' => 'Некорректные данные тренажёра.', 'errors' => $trainer->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('trainer.create', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer',
            'subject_id' => (string)$trainer->id,
            'summary' => 'Создан тренажёр ' . $trainer->name,
        ]);

        return ['success' => true, 'trainer' => StaffDomainSerializer::trainerRecord($trainer)];
    }

    public function updateTrainer(Admins $actor, int $id, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $trainer = Trainers::findOne($id);
        if (!$trainer instanceof Trainers) {
            return $this->fail('Тренажёр не найден.', 404, 'not_found');
        }

        if (array_key_exists('name', $data)) {
            $trainer->name = trim((string)$data['name']);
        }
        if (array_key_exists('value', $data)) {
            $trainer->value = trim((string)$data['value']);
        }
        if (array_key_exists('url', $data)) {
            $url = trim((string)$data['url']);
            $trainer->url = $url === '' ? null : $url;
        }
        if (array_key_exists('is_active', $data)) {
            $flag = $this->normalizeFlag($data['is_active']);
            if ($flag === null) {
                return ['success' => false, 'message' => 'Некорректное значение is_active.', 'errors' => ['is_active' => ['Ожидается 0 или 1.']], 'status' => 422, 'code' => 'validation_error'];
            }
            $trainer->is_active = $flag;
        }
        $trainer->updated_at = date('Y-m-d H:i:s');

        if (!$trainer->save()) {
            return ['success' => false, 'message' => 'Некорректные данные тренажёра.', 'errors' => $trainer->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('trainer.update', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer',
            'subject_id' => (string)$trainer->id,
            'summary' => 'Обновлён тренажёр ' . $trainer->name,
        ]);

        return ['success' => true, 'trainer' => StaffDomainSerializer::trainerRecord($trainer)];
    }

    public function deleteTrainer(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $trainer = Trainers::findOne($id);
        if (!$trainer instanceof Trainers) {
            return $this->fail('Тренажёр не найден.', 404, 'not_found');
        }
        if (TypingRecords::find()->where(['trainer_id' => $id])->exists()) {
            return $this->fail('Нельзя удалить тренажёра: он используется в записях посещаемости.', 409, 'conflict');
        }

        $name = $trainer->name;
        if ($trainer->delete() === false) {
            return $this->fail('Не удалось удалить тренажёра.');
        }

        (new AuditService())->record('trainer.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer',
            'subject_id' => (string)$id,
            'summary' => 'Удалён тренажёр ' . $name,
        ]);

        return ['success' => true, 'message' => 'Тренажёр удалён.'];
    }

    public function trainerNotes(Admins $actor, array $query): array
    {
        $modelQuery = TrainerNotes::find()->with(['student', 'group', 'admin']);
        if (!$actor->isAdmin()) {
            $allowed = $this->allowed_group_ids($actor);
            if ($allowed === []) {
                return ['success' => true, 'notes' => [], 'trainer_notes' => [], 'data' => []];
            }
            $modelQuery->andWhere(['group_id' => $allowed]);
        }
        if (!empty($query['student_id'])) {
            $modelQuery->andWhere(['student_id' => (int)$query['student_id']]);
        }
        if (!empty($query['group_id'])) {
            $modelQuery->andWhere(['group_id' => (int)$query['group_id']]);
        }
        if (!empty($query['date'])) {
            $date = $this->normalizeDate((string)$query['date']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $modelQuery->andWhere(['date' => $date]);
            }
        }

        $notes = array_map(
            [StaffDomainSerializer::class, 'trainerNote'],
            $modelQuery->orderBy(['date' => SORT_DESC, 'id' => SORT_DESC])->all()
        );

        return ['success' => true, 'notes' => $notes, 'trainer_notes' => $notes, 'data' => $notes];
    }

    public function createTrainerNote(Admins $actor, array $data): array
    {
        $studentId = (int)($data['student_id'] ?? 0);
        $groupId = (int)($data['group_id'] ?? 0);
        $date = $this->normalizeDate((string)($data['date'] ?? ''));

        $errors = [];
        if ($studentId <= 0) {
            $errors['student_id'][] = 'Требуется student_id.';
        } elseif (!Users::find()->where(['id' => $studentId])->exists()) {
            $errors['student_id'][] = 'Ученик не найден.';
        }
        if ($groupId <= 0) {
            $errors['group_id'][] = 'Требуется group_id.';
        } elseif (!Groups::find()->where(['id' => $groupId])->exists()) {
            $errors['group_id'][] = 'Группа не найдена.';
        }
        if ($date === '') {
            $errors['date'][] = 'Требуется date.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
            $errors['date'][] = 'Некорректная дата.';
        }
        if ($errors === [] && !$actor->isAdmin() && !in_array($groupId, $this->allowed_group_ids($actor), true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        if ($errors === [] && !$this->studentBelongsToGroup($studentId, $groupId)) {
            $errors['student_id'][] = 'Ученик не состоит в указанной группе.';
        }
        if ($errors !== []) {
            return ['success' => false, 'message' => 'Некорректные данные заметки.', 'errors' => $errors, 'status' => 422, 'code' => 'validation_error'];
        }

        $note = new TrainerNotes();
        $note->student_id = $studentId;
        $note->group_id = $groupId;
        $note->date = $date;
        $note->note = array_key_exists('note', $data) ? (string)$data['note'] : null;
        $note->admin_id = (int)$actor->id;
        $now = date('Y-m-d H:i:s');
        $note->created_at = $now;
        $note->updated_at = $now;

        if (!$note->save()) {
            return ['success' => false, 'message' => 'Не удалось сохранить заметку.', 'errors' => $note->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('trainernotes.create', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer_note',
            'subject_id' => (string)$note->id,
            'summary' => 'Создана заметка тьютора #' . $note->id,
            'metadata' => ['student_id' => $studentId, 'group_id' => $groupId, 'date' => $date],
        ]);

        $note = TrainerNotes::find()->where(['id' => (int)$note->id])->with(['student', 'group', 'admin'])->one() ?: $note;

        return ['success' => true, 'note' => StaffDomainSerializer::trainerNote($note)];
    }

    public function updateTrainerNote(Admins $actor, int $id, array $data): array
    {
        $note = TrainerNotes::findOne($id);
        if (!$note instanceof TrainerNotes) {
            return $this->fail('Заметка не найдена.', 404, 'not_found');
        }
        if (!$actor->isAdmin() && !in_array((int)$note->group_id, $this->allowed_group_ids($actor), true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $studentId = array_key_exists('student_id', $data) ? (int)$data['student_id'] : (int)$note->student_id;
        $groupId = array_key_exists('group_id', $data) ? (int)$data['group_id'] : (int)$note->group_id;
        $date = array_key_exists('date', $data) ? $this->normalizeDate((string)$data['date']) : (string)$note->date;

        if (!$actor->isAdmin() && !in_array($groupId, $this->allowed_group_ids($actor), true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $errors = [];
        if ($studentId <= 0 || !Users::find()->where(['id' => $studentId])->exists()) {
            $errors['student_id'][] = 'Ученик не найден.';
        }
        if ($groupId <= 0 || !Groups::find()->where(['id' => $groupId])->exists()) {
            $errors['group_id'][] = 'Группа не найдена.';
        }
        if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
            $errors['date'][] = 'Некорректная дата.';
        }
        if ($errors === [] && !$this->studentBelongsToGroup($studentId, $groupId)) {
            $errors['student_id'][] = 'Ученик не состоит в указанной группе.';
        }
        if ($errors !== []) {
            return ['success' => false, 'message' => 'Некорректные данные заметки.', 'errors' => $errors, 'status' => 422, 'code' => 'validation_error'];
        }

        $note->student_id = $studentId;
        $note->group_id = $groupId;
        $note->date = $date;
        if (array_key_exists('note', $data)) {
            $note->note = $data['note'] !== null ? (string)$data['note'] : null;
        }
        $note->updated_at = date('Y-m-d H:i:s');

        if (!$note->save()) {
            return ['success' => false, 'message' => 'Не удалось сохранить заметку.', 'errors' => $note->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('trainernotes.update', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer_note',
            'subject_id' => (string)$note->id,
            'summary' => 'Обновлена заметка тьютора #' . $note->id,
        ]);

        $note = TrainerNotes::find()->where(['id' => (int)$note->id])->with(['student', 'group', 'admin'])->one() ?: $note;

        return ['success' => true, 'note' => StaffDomainSerializer::trainerNote($note)];
    }

    public function deleteTrainerNote(Admins $actor, int $id): array
    {
        $note = TrainerNotes::findOne($id);
        if (!$note instanceof TrainerNotes) {
            return $this->fail('Заметка не найдена.', 404, 'not_found');
        }
        if (!$actor->isAdmin() && !in_array((int)$note->group_id, $this->allowed_group_ids($actor), true)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        if ($note->delete() === false) {
            return $this->fail('Не удалось удалить заметку.');
        }

        (new AuditService())->record('trainernotes.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'trainer_note',
            'subject_id' => (string)$id,
            'summary' => 'Удалена заметка тьютора #' . $id,
        ]);

        return ['success' => true, 'message' => 'Заметка удалена.'];
    }

    private function normalizeStaffCreationRole(string $role): string
    {
        $role = mb_strtolower(trim($role), 'UTF-8');
        return match ($role) {
            'admin', 'администратор' => 'admin',
            'tutor', 'тьютор' => 'tutor',
            'assistant', 'помощник', 'ассистент' => 'assistant',
            'superadmin', 'суперадмин' => 'superadmin',
            default => '',
        };
    }

    private function normalizeFlag($value): ?int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        if (is_string($value)) {
            $lower = mb_strtolower(trim($value), 'UTF-8');
            if (in_array($lower, ['1', 'true', 'yes', 'on'], true)) {
                return 1;
            }
            if (in_array($lower, ['0', 'false', 'no', 'off'], true)) {
                return 0;
            }
            return null;
        }
        if (is_int($value) || is_float($value)) {
            $int = (int)$value;
            return in_array($int, [0, 1], true) ? $int : null;
        }
        if ($value === null) {
            return 0;
        }

        return null;
    }

    private function studentBelongsToGroup(int $studentId, int $groupId): bool
    {
        return StudentGroupMembership::find()
            ->where(['student_id' => $studentId, 'group_id' => $groupId])
            ->exists();
    }

    /**
     * @param array<string,mixed> $data
     */
    private function assignStudent(Users $student, array $data): void
    {
        foreach (['first_name', 'last_name', 'email', 'contract', 'full_name_of_parents', 'phone_number', 'status', 'birthdate'] as $field) {
            if (array_key_exists($field, $data)) {
                $student->{$field} = $data[$field];
            }
        }
    }


    private function stampAttendanceAuthor(Attendance $attendance, Admins $actor): void
    {
        $now = new Expression('CURRENT_TIMESTAMP(6)');
        if ($attendance->isNewRecord) {
            $attendance->created_by_staff_id = (int)$actor->id;
            $attendance->created_at = $now;
        }
        $attendance->updated_by_staff_id = (int)$actor->id;
        $attendance->updated_at = $now;
    }

    private function stampTypingRecordAuthor(TypingRecords $record, Admins $actor): void
    {
        $now = new Expression('CURRENT_TIMESTAMP(6)');
        if ($record->isNewRecord) {
            $record->created_by_staff_id = (int)$actor->id;
        }
        $record->updated_by_staff_id = (int)$actor->id;
        $record->updated_at = $now;
    }

    /**
     * @param array<string,mixed> $data
     */
    private function assignTask(Tasks $task, array $data, Admins $actor): void
    {
        foreach (['direction', 'title', 'description', 'time'] as $field) {
            if (array_key_exists($field, $data)) {
                $task->{$field} = $data[$field];
            }
        }
        // Actor id from bearer context only, never from client
        $task->admin_id = (int)$actor->id;
        if (array_key_exists('date', $data)) {
            $task->date = $this->normalizeDate((string)$data['date']);
        }
        if (array_key_exists('deadline', $data) && !empty($data['deadline'])) {
            $task->deadline = (string)$data['deadline'];
        }
    }

    private function normalizeDate(string $date): string
    {
        $date = trim($date);
        if ($date === '') {
            return $date;
        }

        $parsed = DateTime::createFromFormat('d.m.Y', $date);
        if ($parsed instanceof DateTime) {
            return $parsed->format('Y-m-d');
        }

        return $date;
    }

    private function isEmailUnique(string $email, string $exceptType, int $exceptId): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        if ($email === '') {
            return true;
        }

        // Check Admins
        $adminQuery = Admins::find()->where('LOWER(email) = :email', [':email' => $email]);
        if ($exceptType === PrincipalResolver::ACTOR_STAFF) {
            $adminQuery->andWhere(['!=', 'id', $exceptId]);
        }
        if ($adminQuery->exists()) {
            return false;
        }

        // Check Users (Student)
        $studentQuery = Users::find()->where('LOWER(email) = :email', [':email' => $email]);
        if ($exceptType === PrincipalResolver::ACTOR_STUDENT) {
            $studentQuery->andWhere(['!=', 'id', $exceptId]);
        }
        if ($studentQuery->exists()) {
            return false;
        }

        // Check Parents
        $parentQuery = Parents::find()->where('LOWER(email) = :email', [':email' => $email]);
        if ($exceptType === PrincipalResolver::ACTOR_PARENT) {
            $parentQuery->andWhere(['!=', 'id', $exceptId]);
        }
        if ($parentQuery->exists()) {
            return false;
        }

        return true;
    }

    private function isTutor(Admins $admin): bool
    {
        $role = $this->normalizedStaffRole($admin);
        return $admin->isAdmin() || in_array($role, ['tutor'], true);
    }

    private function canReadAssignedGroups(Admins $admin): bool
    {
        $role = $this->normalizedStaffRole($admin);
        return $admin->isAdmin() || in_array($role, ['tutor', 'assistant'], true);
    }

    private function normalizedStaffRole(Admins $admin): string
    {
        if ($admin->isSuperAdmin()) {
            return 'superadmin';
        }

        $role = mb_strtolower(trim((string)$admin->role), 'UTF-8');
        return match ($role) {
            'администратор' => 'admin',
            'суперадмин' => 'superadmin',
            'тьютор' => 'tutor',
            'помощник', 'ассистент' => 'assistant',
            default => $role,
        };
    }

    private function canManageStaffTarget(Admins $actor, Admins $target): bool
    {
        return !$target->isSuperAdmin() || (int)$actor->id === (int)$target->id;
    }

    /**
     * @return int[]
     */
    private function allowed_group_ids(Admins $actor): array
    {
        return array_values(array_unique(array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])->column())));
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $message, int $status = 422, string $code = 'validation_error'): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status, 'code' => $code];
    }

    /**
     * @deprecated activity_log table has been dropped (DATABASE_AUDIT.md).
     * All audit logging now goes through AuditService / audit_event table.
     * This method is kept as a no-op to avoid removing 11 call-sites;
     * call-sites can be migrated to AuditService incrementally.
     */
    private function logActivity(int $adminId, string $action, string $entityType, int $entityId, ?int $userId = null, ?string $description = null): void
    {
        // No-op: activity_log table removed. See audit_event for current audit trail.
    }
}
