<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class TrainersController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'view' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->serviceResult((new StaffApiService())->trainers($this->getActor()));
    }

    public function actionView(int $id): array
    {
        return $this->serviceResult((new StaffApiService())->trainer($this->getActor(), $id));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createTrainer($this->getActor(), $body), 201);
    }

    public function actionUpdate(int $id): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->updateTrainer($this->getActor(), $id, $body));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $trainerId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($trainerId <= 0) {
            return $this->fail('validation_error', 'Требуется ID тренажёра.', 422);
        }

        return $this->serviceResult((new StaffApiService())->deleteTrainer($this->getActor(), $trainerId));
    }
}
