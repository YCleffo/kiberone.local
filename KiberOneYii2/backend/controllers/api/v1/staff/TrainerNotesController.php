<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class TrainerNotesController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $query = array_merge((array)Yii::$app->request->get(), (array)Yii::$app->request->getQueryParams());
        return $this->serviceResult((new StaffApiService())->trainerNotes($this->getActor(), $query));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createTrainerNote($this->getActor(), $body), 201);
    }

    public function actionUpdate(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $noteId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($noteId <= 0) {
            return $this->fail('validation_error', 'Требуется ID заметки.', 422);
        }

        return $this->serviceResult((new StaffApiService())->updateTrainerNote($this->getActor(), $noteId, $body));
    }

    public function actionDelete(?int $id = null): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $noteId = $id !== null && $id > 0 ? $id : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($noteId <= 0) {
            return $this->fail('validation_error', 'Требуется ID заметки.', 422);
        }

        return $this->serviceResult((new StaffApiService())->deleteTrainerNote($this->getActor(), $noteId));
    }
}
