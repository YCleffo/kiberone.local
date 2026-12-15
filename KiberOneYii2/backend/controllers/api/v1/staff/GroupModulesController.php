<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class GroupModulesController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'activate' => ['POST', 'OPTIONS'],
            'complete' => ['POST', 'OPTIONS'],
            'lessons' => ['GET', 'OPTIONS'],
            'create-lesson' => ['POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionUpdate(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->updateGroupModule($this->getActor(), $id, $body));
    }

    public function actionActivate(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->activateGroupModule($this->getActor(), $id));
    }

    public function actionComplete(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->completeGroupModule($this->getActor(), $id));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $moduleId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($moduleId <= 0) {
            return $this->fail('validation_error', 'Требуется ID модуля группы.', 422);
        }

        return $this->serviceResult((new StaffApiService())->deleteGroupModule($this->getActor(), $moduleId));
    }

    public function actionLessons(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->lessons($this->getActor(), null, $id));
    }

    public function actionCreateLesson(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $body['group_module_id'] = $id;
        return $this->serviceResult((new StaffApiService())->createLesson($this->getActor(), $body), 201);
    }
}
