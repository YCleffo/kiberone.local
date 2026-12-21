<?php

namespace backend\controllers\api\v1;

use Yii;
use yii\web\Response;

class OpenApiController extends BaseApiController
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

    /**
     * @return array|string
     */
    public function actionIndex()
    {
        $path = Yii::getAlias('@webroot') . DIRECTORY_SEPARATOR . 'openapi.yaml';
        if (!is_file($path)) {
            return $this->fail('not_found', 'Спецификация OpenAPI не найдена.', 404);
        }

        $content = file_get_contents($path);
        if (!is_string($content)) {
            return $this->fail('not_found', 'Спецификация OpenAPI недоступна.', 404);
        }

        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'application/yaml; charset=UTF-8');
        $response->headers->set('Cache-Control', 'public, max-age=300');

        return $content;
    }
}
