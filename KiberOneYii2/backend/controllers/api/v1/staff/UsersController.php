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

class UsersController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['POST', 'PATCH', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'transfer' => ['POST', 'OPTIONS'],
            'generate-invite' => ['POST', 'OPTIONS'],
            'student-login-link' => ['POST', 'OPTIONS'],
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
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createStudent($this->getActor(), $body), 201);
    }

    public function actionUpdate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->updateStudent($this->getActor(), $id, $body));
    }

    public function actionDelete(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->deleteStudent($this->getActor(), $id));
    }

    public function actionTransfer(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $studentId = (int)(Yii::$app->request->get('id') ?: ($body['student_id'] ?? $body['id'] ?? 0));
        $newGroupId = (int)($body['group_id'] ?? $body['new_group_id'] ?? 0);
        return $this->serviceResult((new StaffApiService())->transferStudent($this->getActor(), $studentId, $newGroupId));
    }

    public function actionGenerateInvite(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $studentId = (int)($body['student_id'] ?? Yii::$app->request->get('student_id', 0));
        return $this->serviceResult((new StaffApiService())->generateInvite($this->getActor(), $studentId), 201);
    }

    public function actionStudentLoginLink(): array
    {
        $actor = $this->getActor();
        if (!$actor->isSuperAdmin()) {
            return $this->fail('forbidden', 'Ссылку входа может создать только суперадмин.', 403);
        }

        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $studentId = (int)($body['student_id'] ?? Yii::$app->request->get('student_id', 0));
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
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->updateStaffGroups($this->getActor(), $body));
    }

    public function actionRole(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->updateStaffRole($this->getActor(), $body));
    }

    public function actionUpdateStaff(): array
    {
        if (!$this->getActor()->isAdmin()) {
            return $this->fail('forbidden', 'Требуется роль администратора.', 403);
        }

        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) {
            return $this->fail('validation_error', 'Требуется id.', 422);
        }

        return $this->serviceResult((new ProfileService())->adminUpdateStaff($this->getActor(), $id, $body));
    }

    public function actionStaffList(): array
    {
        if (!$this->getActor()->isAdmin()) {
            return $this->fail('forbidden', 'Требуется роль администратора.', 403);
        }

        $admins = Admins::find()->all();
        $data = [];
        foreach ($admins as $admin) {
            $groups = [];
            try {
                $groupModels = $admin->getGroups()->all();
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
                'last_visit' => $admin->last_visit,
                'online' => $admin->online,
                'groups' => $groups,
            ];
        }

        return ['success' => true, 'data' => $data];
    }

    public function actionStaffProfile(int $id): array
    {
        return $this->serviceResult((new ProfileService())->viewStaff($this->getActor(), $id));
    }

    public function actionResetPassword(): array
    {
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
        if (!$this->getActor()->isAdmin()) {
            return $this->fail('forbidden', 'Требуется роль администратора.', 403);
        }

        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createStaff($this->getActor(), $body), 201);
    }

    public function actionDeleteStaff(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));

        return $this->serviceResult((new StaffApiService())->deleteStaff($this->getActor(), $id));
    }

    public function actionResetStaffPassword(): array
    {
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
