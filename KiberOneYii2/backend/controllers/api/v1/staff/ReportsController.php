<?php

namespace backend\controllers\api\v1\staff;

use backend\services\reports\AdminReportsService;
use Yii;

class ReportsController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->serviceResult(
            (new AdminReportsService())->build($this->getActor(), (array)Yii::$app->request->get())
        );
    }
}
