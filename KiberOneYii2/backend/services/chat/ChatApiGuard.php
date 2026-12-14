<?php

namespace backend\services\chat;

use backend\components\auth\AuthContext;

final class ChatApiGuard
{
    public const CONTEXT_REQUIRED_CODE = 'chat_context_required';
    public const CONTEXT_REQUIRED_MESSAGE = 'Для родительского контекста чата нужен отдельный родительский сценарий чата.';

    public function actor_chat_user_id(?AuthContext $context): int
    {
        if ($context === null) {
            return 0;
        }

        return (new ChatService())->chat_user_idForContext($context);
    }
}
