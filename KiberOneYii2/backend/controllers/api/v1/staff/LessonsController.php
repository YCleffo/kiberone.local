<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class LessonsController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['POST', 'PATCH', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'attendance' => ['GET', 'POST', 'PUT', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $groupId = Yii::$app->request->get('group_id') ? (int)Yii::$app->request->get('group_id') : null;
        $groupModuleId = Yii::$app->request->get('group_module_id') ? (int)Yii::$app->request->get('group_module_id') : null;
        return $this->serviceResult((new StaffApiService())->lessons($this->getActor(), $groupId, $groupModuleId));
    }

    public function actionView(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->lesson($this->getActor(), $id));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createLesson($this->getActor(), $body), 201);
    }

    public function actionUpdate(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->updateLesson($this->getActor(), $id, $body));
    }

    public function actionDelete(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->deleteLesson($this->getActor(), $id));
    }

    public function actionAttendance(int $id): array
    {
        if (Yii::$app->request->isPost || Yii::$app->request->isPut) {
            $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
            $records = array_keys($body) === range(0, count($body) - 1) ? $body : ($body['records'] ?? [$body]);
            return $this->serviceResult((new StaffApiService())->saveLessonAttendance($this->getActor(), $id, $records));
        }

        $lessonRes = (new StaffApiService())->lesson($this->getActor(), $id);
        if (empty($lessonRes['success'])) {
            return $this->serviceResult($lessonRes);
        }

        return [
            'success' => true,
            'lesson' => $lessonRes['lesson'] ?? null,
            'attendance' => $lessonRes['attendance'] ?? [],
        ];
    }
}
