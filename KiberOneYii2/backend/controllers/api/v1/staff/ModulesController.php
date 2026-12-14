<?php

namespace backend\controllers\api\v1\staff;

use backend\services\staff\StaffApiService;
use Yii;

class ModulesController extends BaseStaffApiController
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
        return $this->serviceResult((new StaffApiService())->modules($this->getActor()));
    }

    public function actionCreate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        return $this->serviceResult((new StaffApiService())->createModule($this->getActor(), $body), 201);
    }

    public function actionUpdate(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->updateModule($this->getActor(), $id, $body));
    }

    public function actionDelete(): array
    {
        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $id = (int)(Yii::$app->request->get('id') ?: ($body['id'] ?? 0));
        return $this->serviceResult((new StaffApiService())->deleteModule($this->getActor(), $id));
    }
}
