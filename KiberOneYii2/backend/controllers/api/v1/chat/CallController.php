<?php

namespace backend\controllers\api\v1\chat;

use backend\services\chat\CallService;
use Yii;

final class CallController extends BaseChatApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'update' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $actor = $this->actor_chat_user_id();
        if ($actor <= 0) return $this->chatContextRequired();
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $request = Yii::$app->request;
        return $this->success((new CallService())->poll($actor, (int)$request->get('call_id', 0),
            (string)$request->get('client', ''), (int)$request->get('after', 0)));
    }

    public function actionCreate(): array
    {
        $actor = $this->actor_chat_user_id();
        if ($actor <= 0) return $this->chatContextRequired();
        $data = $this->requestBody();
        return $this->success((new CallService())->start($actor, (int)($data['chat_id'] ?? 0),
            (string)($data['kind'] ?? ''), (string)($data['client'] ?? '')), 201);
    }

    public function actionUpdate(): array
    {
        $actor = $this->actor_chat_user_id();
        if ($actor <= 0) return $this->chatContextRequired();
        $data = $this->requestBody();
        return $this->success((new CallService())->act($actor, (int)($data['call_id'] ?? 0),
            (string)($data['client'] ?? ''), (string)($data['operation'] ?? ''), $data));
    }
}
