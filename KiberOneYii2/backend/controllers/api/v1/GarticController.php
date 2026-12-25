<?php

namespace backend\controllers\api\v1;

use backend\services\games\gartic\GarticService;
use Yii;

final class GarticController extends BaseApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'action' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $gameId = filter_var(Yii::$app->request->get('game_id', 0), FILTER_VALIDATE_INT);
        return $this->success((new GarticService())->state($context, $gameId === false ? 0 : (int)$gameId));
    }

    public function actionAction(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        return $this->success((new GarticService())->action($context, $this->requestBody()));
    }
}