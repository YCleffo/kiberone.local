<?php

namespace backend\controllers\api\v1;

use backend\services\mafia\MafiaService;
use Yii;

final class MafiaController extends BaseApiController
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
        $group = filter_var(Yii::$app->request->get('group_id', 0), FILTER_VALIDATE_INT);
        if ($group === false || $group < 0) {
            return $this->fail('validation_error', 'Некорректная группа.', 400);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        if (Yii::$app->request->get('mode') === 'host') {
            return $this->success((new MafiaService())->hostedState($context));
        }
        return $this->success((new MafiaService())->state(
            $context, $group, Yii::$app->request->get('list_only') === '1'
        ));
    }

    public function actionAction(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $body = $this->requestBody();
        $service = new MafiaService();
        return $this->success(($body['mode'] ?? null) === 'host'
            ? $service->hostedAction($context, $body)
            : $service->action($context, $body));
    }
}
