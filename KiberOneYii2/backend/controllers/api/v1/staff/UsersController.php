<?php

namespace backend\controllers\api\v1\staff;

use app\models\Admins;
use backend\components\auth\PrincipalResolver;
use backend\services\auth\PasswordService;
use backend\services\avatar\AvatarService;
use backend\services\profile\ProfileService;
use backend\services\staff\StaffApiService;
use backend\services\students\StudentLoginLinkService;
use Yii;
use yii\web\UploadedFile;

class UsersController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['POST', 'PATCH', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'generate-invite' => ['POST', 'OPTIONS'],
            'student-login-link' => ['POST', 'OPTIONS'],
            'typing-results' => ['GET', 'OPTIONS'],
            'groups' => ['POST', 'OPTIONS'],
            'role' => ['POST', 'OPTIONS'],
            'update-staff' => ['POST', 'OPTIONS'],
            'delete-staff' => ['DELETE', 'OPTIONS'],
            'staff-list' => ['GET', 'OPTIONS'],
            'staff-profile' => ['GET', 'OPTIONS'],
            'reset-staff-password' => ['POST', 'OPTIONS'],
            'reset-password' => ['POST', 'OPTIONS'],
            'create-staff' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->serviceResult((new StaffApiService())->students($this->getActor(), Yii::$app->request->get()));
    }

    public function actionCreate(): array
    {
        $body = $this->requestBody();
        return $this->serviceResult((new StaffApiService())->createStudent($this->getActor(), $body, UploadedFile::getInstanceByName('avatar')), 201);
    }

    public function actionUpdate(): array
    {
        $body = $this->requestBody();
        $id = $this->requestId($body);
        return $this->serviceResult((new StaffApiService())->updateStudent($this->getActor(), $id, $body, UploadedFile::getInstanceByName('avatar')));
    }

    public function actionDelete(): array
    {
        $body = $this->requestBody();
        $id = $this->requestId($body);
        return $this->serviceResult((new StaffApiService())->deleteStudent($this->getActor(), $id));
    }

    public function actionGenerateInvite(): array
    {
        $body = $this->requestBody();
        $studentId = $this->requestStudentId() ?? 0;
        return $this->serviceResult((new StaffApiService())->generateInvite($this->getActor(), $studentId), 201);
    }

    public function actionStudentLoginLink(): array
    {
        $actor = $this->getActor();
        if (!$actor->isSuperAdmin()) {
            return $this->fail('forbidden', 'Ссылку входа может создать только суперадмин.', 403);
        }

        $studentId = $this->requestStudentId() ?? 0;
        if ($studentId <= 0) {
            return $this->fail('validation_error', 'Требуется student_id.', 422);
        }

        $result = (new StudentLoginLinkService())->createForStudent($actor, $studentId);
        if (empty($result['success'])) {
            return $this->fail(
                (string)($result['code'] ?? 'error'),
                (string)($result['message'] ?? 'Не удалось создать ссылку входа.'),
                (int)($result['status'] ?? 400)
            );
        }
        unset($result['success']);

        return $this->success($result, 201);
    }

    public function actionGroups(): array
    {
        $body = $this->requestBody();
        return $this->serviceResult((new StaffApiService())->updateStaffGroups($this->getActor(), $body));
    }

    public function actionRole(): array
    {
        $body = $this->requestBody();
        return $this->serviceResult((new StaffApiService())->updateStaffRole($this->getActor(), $body));
    }

    public function actionUpdateStaff(): array
    {
        $forbidden = $this->requireAdmin();
        if ($forbidden !== null) {
            return $forbidden;
        }

        $body = $this->requestBody();
        $id = $this->requestId($body);
        if ($id <= 0) {
            return $this->fail('validation_error', 'Требуется id.', 422);
        }

        return $this->serviceResult((new ProfileService())->adminUpdateStaff($this->getActor(), $id, $body, UploadedFile::getInstanceByName('avatar')));
    }

    public function actionStaffList(): array
    {
        $forbidden = $this->requireAdmin();
        if ($forbidden !== null) {
            return $forbidden;
        }

        $admins = Admins::find()->with('groups')->all();
        $privacy = (new \backend\services\settings\PrivacySettingsService())->loadMany('staff', array_map(static fn($admin) => (int)$admin->id, $admins));
        $data = [];
        foreach ($admins as $admin) {
            $groups = [];
            try {
                $groupModels = $admin->groups;
                foreach ($groupModels as $group) {
                    $groups[] = [
                        'id' => (int)$group->id,
                        'name' => $group->name,
                    ];
                }
            } catch (\Throwable $exception) {
                $groups = [];
            }

            $data[] = [
                'id' => (int)$admin->id,
                'email' => $admin->email,
                'first_name' => $admin->first_name,
                'last_name' => $admin->last_name,
                'role' => $admin->role,
                'isSuperAdmin' => $admin->isSuperAdmin(),
                'birthdate' => $admin->birthdate,
                'avatar' => AvatarService::getThumbnailPath($admin->avatar, 150),
                'last_visit' => $privacy[$admin->id]['show_online_status'] ? \backend\components\ApiDateTime::iso($admin->last_visit) : null,
                'online' => (int)($privacy[$admin->id]['show_online_status'] && \backend\services\chat\PresenceService::isOnline($admin->last_visit, (bool)$admin->online)),
                'groups' => $groups,
            ];
        }

        return ['success' => true, 'data' => $data];
    }

    public function actionStaffProfile(int $id): array
    {
        return $this->serviceResult((new ProfileService())->viewStaff($this->getActor(), $id));
    }

    public function actionTypingResults(int $studentId): array
    {
        return $this->serviceResult((new StaffApiService())->typingResults($this->getActor(), $studentId));
    }

    public function actionResetPassword(): array
    {
        if (($forbidden = $this->requireAdmin()) !== null) return $forbidden;
        $actorType = (string)Yii::$app->request->post('actor_type', PrincipalResolver::ACTOR_STAFF);
        if (!in_array($actorType, [
            PrincipalResolver::ACTOR_STAFF,
            PrincipalResolver::ACTOR_STUDENT,
            PrincipalResolver::ACTOR_PARENT,
        ], true)) {
            return $this->fail('validation_error', 'Некорректный тип аккаунта.', 422);
        }

        $id = (int)Yii::$app->request->post('id');
        if ($id <= 0) {
            return $this->fail('validation_error', 'Требуется id.', 422);
        }

        return $this->serviceResult(
            (new PasswordService())->issueTemporaryPassword($this->getActor(), $actorType, $id),
            200,
            'password_reset_failed'
        );
    }

    public function actionCreateStaff(): array
    {
        $forbidden = $this->requireAdmin();
        if ($forbidden !== null) {
            return $forbidden;
        }

        $body = $this->requestBody();
        return $this->serviceResult((new StaffApiService())->createStaff($this->getActor(), $body, UploadedFile::getInstanceByName('avatar')), 201);
    }

    public function actionDeleteStaff(): array
    {
        $body = $this->requestBody();
        $id = $this->requestId($body);

        return $this->serviceResult((new StaffApiService())->deleteStaff($this->getActor(), $id));
    }

    public function actionResetStaffPassword(): array
    {
        if (($forbidden = $this->requireAdmin()) !== null) return $forbidden;
        $id = (int)Yii::$app->request->post('id');
        if ($id <= 0) {
            return $this->fail('validation_error', 'Требуется id.', 422);
        }

        return $this->serviceResult(
            (new PasswordService())->issueTemporaryPassword(
                $this->getActor(),
                PrincipalResolver::ACTOR_STAFF,
                $id
            ),
            200,
            'password_reset_failed'
        );
    }
}
