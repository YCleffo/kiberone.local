<?php

namespace backend\controllers\api\v1\chat;

use backend\controllers\api\v1\BaseApiController;
use backend\services\chat\ChatApiGuard;
use backend\services\chat\ChatResponseFactory;

abstract class BaseChatApiController extends BaseApiController
{
    protected function actor_chat_user_id(): int
    {
        return (new ChatApiGuard())->actor_chat_user_id($this->authContext());
    }

    protected function chatContextRequired(): array
    {
        return $this->fail(ChatApiGuard::CONTEXT_REQUIRED_CODE, ChatApiGuard::CONTEXT_REQUIRED_MESSAGE, 422);
    }

    protected function presentChatResult(array $result, string $defaultCode, string $defaultMessage, string $forbiddenCode = 'chat_forbidden'): array
    {
        $response = (new ChatResponseFactory())->present($result, $defaultCode, $defaultMessage, $forbiddenCode);

        if (!empty($response['success'])) {
            return $this->success((array)$response['data'], (int)$response['status']);
        }

        return $this->fail(
            (string)$response['code'],
            (string)$response['message'],
            (int)$response['status'],
            (array)($response['details'] ?? [])
        );
    }
}
