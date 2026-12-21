<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class TasksController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'load' => ['GET', 'POST', 'OPTIONS'],
            'update' => ['POST', 'PATCH', 'OPTIONS'],
            'delete' => ['DELETE', 'POST', 'OPTIONS'],
            'birthdays' => ['GET', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->actionLoad();
    }

    public function actionCreate(): array
    {
        $body = $this->requestBody();
        return $this->serviceResult((new StaffApiService())->createTask($this->getActor(), $body), 201);
    }

    public function actionLoad(): array
    {
        $data = $this->requestBody(true);
        return $this->serviceResult((new StaffApiService())->loadTasks($this->getActor(), $data));
    }

    public function actionUpdate(): array
    {
        $body = $this->requestBody();
        $id = $this->requestId($body);
        return $this->serviceResult((new StaffApiService())->updateTask($this->getActor(), $id, $body));
    }

    public function actionDelete(): array
    {
        $body = $this->requestBody();
        $id = $this->requestId($body);
        return $this->serviceResult((new StaffApiService())->deleteTask($this->getActor(), $id));
    }

    public function actionBirthdays(): array
    {
        return $this->serviceResult((new StaffApiService())->birthdays($this->getActor(), Yii::$app->request->get()));
    }
}
