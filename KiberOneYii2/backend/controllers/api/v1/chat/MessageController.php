<?php

namespace backend\controllers\api\v1\chat;

use backend\components\Pagination;
use backend\services\chat\ChatService;
use backend\services\chat\MessageService;
use Yii;

class MessageController extends BaseChatApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'before' => ['GET', 'OPTIONS'],
            'after' => ['GET', 'OPTIONS'],
            'context' => ['GET', 'OPTIONS'],
            'create' => ['POST', 'OPTIONS'],
            'last' => ['GET', 'OPTIONS'],
            'read' => ['POST', 'OPTIONS'],
            'delete' => ['POST', 'OPTIONS'],
            'update' => ['PATCH', 'POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        return $this->presentRead((new MessageService())->listMessages(
            (int)Yii::$app->request->get('chat_id', 0),
            $this->actor_chat_user_id(),
            (int)Yii::$app->request->get('offset', 0),
            (int)Yii::$app->request->get('limit', Pagination::CHAT_DEFAULT)
        ));
    }

    public function actionBefore(): array
    {
        return $this->presentRead((new MessageService())->messagesBefore(
            (int)Yii::$app->request->get('chat_id', 0),
            (int)Yii::$app->request->get('before_id', 0),
            $this->actor_chat_user_id(),
            (int)Yii::$app->request->get('limit', Pagination::CHAT_DEFAULT)
        ));
    }

    public function actionAfter(): array
    {
        return $this->presentRead((new MessageService())->messagesAfter(
            (int)Yii::$app->request->get('chat_id', 0),
            (int)Yii::$app->request->get('after_id', 0),
            $this->actor_chat_user_id(),
            (int)Yii::$app->request->get('limit', Pagination::CHAT_DEFAULT)
        ));
    }

    public function actionContext(): array
    {
        return $this->presentRead((new MessageService())->messageContext(
            (int)Yii::$app->request->get('chat_id', 0),
            (int)Yii::$app->request->get('message_id', 0),
            $this->actor_chat_user_id(),
            (int)Yii::$app->request->get('limit', Pagination::CHAT_CONTEXT_DEFAULT)
        ));
    }

    public function actionCreate(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $actor_chat_user_id = (new ChatService())->chat_user_idForContext($context);
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $result = (new MessageService())->sendMessage(Yii::$app->request->post(), $actor_chat_user_id);
        $status = (int)($result['_status'] ?? ($result['success'] ? 200 : 400));
        if (empty($result['success'])) {
            return $this->fail(
                $status === 403 ? 'chat_forbidden' : 'message_send_failed',
                (string)($result['message'] ?? 'Не удалось сохранить сообщение'),
                $status,
                (array)($result['details'] ?? [])
            );
        }

        return $this->success(['message' => $result['message']], $status);
    }

    public function actionUpdate(?int $id = null): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }
        $actor_chat_user_id = (new ChatService())->chat_user_idForContext($context);
        if ($actor_chat_user_id <= 0) {
            return $this->chatContextRequired();
        }

        $payload = $this->requestBody();
        $messageId = $id !== null && $id > 0
            ? $id
            : (int)($payload['message_id'] ?? $payload['id'] ?? 0);
        if ($messageId <= 0) {
            return $this->fail('validation_error', 'Требуется ID сообщения.', 422);
        }
        $payload['message_id'] = $messageId;

        return $this->presentMutation((new MessageService())->updateMessage($payload, $actor_chat_user_id));
    }

    public function actionLast(): array
    {
        return $this->presentRead((new MessageService())->lastMessage(
            (int)Yii::$app->request->get('chat_id', 0),
            $this->actor_chat_user_id()
        ));
    }

    public function actionRead(): array
    {
        return $this->presentMutation((new MessageService())->markAsRead(Yii::$app->request->post(), $this->actor_chat_user_id()));
    }

    public function actionDelete(): array
    {
        return $this->presentMutation((new MessageService())->deleteMessages(Yii::$app->request->post(), $this->actor_chat_user_id()));
    }

    private function presentRead(array $result): array
    {
        if ($this->actor_chat_user_id() <= 0) {
            return $this->chatContextRequired();
        }

        return $this->presentChatResult($result, 'chat_read_failed', 'Не удалось прочитать чат.');
    }

    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private function presentMutation(array $result): array
    {
        if ($this->actor_chat_user_id() <= 0) {
            return $this->chatContextRequired();
        }

        return $this->presentChatResult($result, 'message_mutation_failed', 'Не удалось изменить сообщение.');
    }
}
