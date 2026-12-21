<?php

namespace backend\controllers\api\v1;

use Throwable;
use Yii;

class HealthController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return array_merge(parent::publicActions(), ['index']);
    }

    public function actionIndex(): array
    {
        $time = gmdate('c');

        try {
            Yii::$app->db->createCommand('SELECT 1')->queryScalar();
        } catch (Throwable $exception) {
            Yii::warning([
                'event' => 'health_check_db_failed',
                'error' => get_class($exception),
            ], __METHOD__);

            Yii::$app->response->setStatusCode(503);

            return [
                'success' => false,
                'status' => 'degraded',
                'data' => [
                    'status' => 'degraded',
                    'db' => 'error',
                    'time' => $time,
                ],
                'error' => [
                    'code' => 'service_unavailable',
                    'message' => 'Сервис временно недоступен.',
                    'fields' => [],
                ],
            ];
        }

        return $this->success([
            'status' => 'ok',
            'db' => 'ok',
            'time' => $time,
        ]);
    }
}
