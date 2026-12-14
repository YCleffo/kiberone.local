<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class GroupsController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'assign-students' => ['POST', 'OPTIONS'],
            'transfer-student' => ['POST', 'OPTIONS'],
            'modules' => ['GET', 'OPTIONS'],
            'assign-module' => ['POST', 'OPTIONS'],
            'lessons' => ['GET', 'OPTIONS'],
            'create-lesson' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->serviceResult((new StaffApiService())->groups($this->getActor()));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createGroup($this->getActor(), $body), 201);
    }

    public function actionUpdate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->updateGroup($this->getActor(), $id, $body));
    }

    public function actionDelete(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->deleteGroup($this->getActor(), $id));
    }

    public function actionAssignStudents(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->assignStudents($this->getActor(), $body));
    }

    public function actionTransferStudent(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $studentId = (int)($body['student_id'] ?? 0);
        $newGroupId = (int)($body['group_id'] ?? $body['new_group_id'] ?? 0);
        return $this->serviceResult((new StaffApiService())->transferStudent($this->getActor(), $studentId, $newGroupId));
    }

    public function actionModules(int $id = 0): array
    {
        $groupId = $id > 0 ? $id : (int)Yii::$app->request->get('group_id', 0);
        return $this->serviceResult((new StaffApiService())->groupModules($this->getActor(), $groupId));
    }

    public function actionAssignModule(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $groupId = (int)($body['group_id'] ?? Yii::$app->request->get('id', 0));
        $moduleId = (int)($body['module_id'] ?? 0);
        $position = (int)($body['position'] ?? 1);
        return $this->serviceResult((new StaffApiService())->assignGroupModule($this->getActor(), $groupId, $moduleId, $position));
    }

    public function actionLessons(int $id = 0): array
    {
        $groupId = $id > 0 ? $id : (int)Yii::$app->request->get('group_id', 0);
        $groupModuleId = Yii::$app->request->get('group_module_id') ? (int)Yii::$app->request->get('group_module_id') : null;
        return $this->serviceResult((new StaffApiService())->lessons($this->getActor(), $groupId, $groupModuleId));
    }

    public function actionCreateLesson(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createLesson($this->getActor(), $body), 201);
    }
}
