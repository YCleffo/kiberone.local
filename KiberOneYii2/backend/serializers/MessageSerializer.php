<?php

namespace backend\serializers;

use backend\components\ApiDateTime;
use app\models\Message;

final class MessageSerializer
{
    /**
     * @param Message $message
     * @param string $mediaUrl
     * @param bool $read
     * @param array $attachments
     * @return array<string,mixed>
     */
    public static function serialize(Message $message, string $mediaUrl = 'none', bool $read = false, array $attachments = [], string $senderName = ''): array
    {
        $firstAttachment = $attachments[0] ?? null;

        $text = (string)$message->encrypted_text;

        return [
            'id' => (int)$message->id,
            'chat_id' => (int)$message->chat_id,
            'user_id' => (int)$message->sender_id,
            'sender_id' => (int)$message->sender_id,
            'sender_name' => $senderName,
            'created_at' => ApiDateTime::iso($message->created_at),
            'client_message_id' => $message->client_message_id,
            'encrypted_text' => $message->encrypted_text,
            'text' => $text,
            'type' => $message->type,
            'media_url' => $mediaUrl,
            'media_id' => $firstAttachment ? (int)$firstAttachment['id'] : null,
            'media' => $firstAttachment ?: null,
            'attachments' => $attachments,
            'read' => $read,
        ];
    }
}
