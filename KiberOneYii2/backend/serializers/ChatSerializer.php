<?php

namespace backend\serializers;

final class ChatSerializer
{
    /**
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public static function createResult(array $result): array
    {
        return [
            'chat_id' => (int)($result['chat_id'] ?? 0),
            'existing' => (bool)($result['existing'] ?? false),
        ];
    }
}
