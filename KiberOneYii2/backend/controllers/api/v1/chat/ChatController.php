<?php

namespace backend\controllers\api\v1\chat;

use backend\serializers\ChatSerializer;
use backend\services\chat\ChatService;
use Yii;

class ChatController extends BaseChatApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'participants' => ['POST', 'OPTIONS'],
            'clear-history' => ['POST', 'OPTIONS'],
            'delete' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        return $this->presentChatResult(
            (new ChatService())->listChats($actor_chat_user_id, Yii::$app->request->get('with_latest') === '1'),
            'chat_list_failed',
            'Не удалось загрузить список чатов.'
        );
    }

    public function actionCreate(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $service = new ChatService();
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = $service->createChat(Yii::$app->request->post(), $actor_chat_user_id);
        $status = (int)($result['_status'] ?? ($result['success'] ? 200 : 400));
        if (empty($result['success'])) {
            $failMsg = (string)($result['message'] ?? 'Не удалось создать чат.');
            Yii::warning("[chat-api] Ошибка создания чата: actor={$actor_chat_user_id}, status={$status}, error={$failMsg}", __METHOD__);
            error_log("[chat-api] Ошибка создания чата: actor={$actor_chat_user_id}, status={$status}, error={$failMsg}");
            return $this->fail(
                $status === 403 ? 'chat_forbidden' : 'chat_create_failed',
                $failMsg,
                $status,
                (array)($result['details'] ?? [])
            );
        }

        return $this->success(ChatSerializer::createResult($result), $status);
    }

    public function actionUpdate(?int $id = null): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }
        $actor_chat_user_id = $this->actor_chat_user_id();
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }
        $payload = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        if ($id !== null && $id > 0) {
            $payload['chat_id'] = $id;
        }

        return $this->presentChatMutation((new ChatService())->updateChat($payload, $actor_chat_user_id));
    }

    public function actionParticipants(): array
    {
        return $this->presentChatMutation((new ChatService())->assignParticipants(Yii::$app->request->post(), $this->actor_chat_user_id()));
    }

    public function actionClearHistory(): array
    {
        return $this->presentChatMutation((new ChatService())->clearHistory(Yii::$app->request->post(), $this->actor_chat_user_id()));
    }

    public function actionDelete(): array
    {
        return $this->presentChatMutation((new ChatService())->deleteChat(Yii::$app->request->post(), $this->actor_chat_user_id()));
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function presentChatMutation(array $result): array
    {
        if ($this->actor_chat_user_id() <= 0) {
            return $this->chatContextRequired();
        }

        return $this->presentChatResult($result, 'chat_mutation_failed', 'Не удалось изменить чат.');
    }
}
