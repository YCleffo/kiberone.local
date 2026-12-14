<?php

namespace backend\services\settings;

use app\models\Chat;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class PrivacySettingsService
{
    public const DEFAULTS = [
        'allow_messages' => true,
        'allow_audio_calls' => true,
        'allow_video_calls' => true,
        'allow_screen_share' => true,
        'show_online_status' => true,
    ];

    private SettingsService $settings;
    private ChatParticipantService $participants;

    public function __construct(?SettingsService $settings = null, ?ChatParticipantService $participants = null)
    {
        $this->settings = $settings ?: new SettingsService();
        $this->participants = $participants ?: new ChatParticipantService();
    }

    /** @param array<string,mixed> $payload */
    public function normalize(array $payload): array
    {
        $normalized = self::DEFAULTS;
        foreach (array_keys(self::DEFAULTS) as $key) {
            if (array_key_exists($key, $payload)) {
                $normalized[$key] = filter_var($payload[$key], FILTER_VALIDATE_BOOL);
            }
        }

        return $normalized;
    }

    /** @return array<string,bool> */
    public function load(string $actorType, int $actorId): array
    {
        if ($actorId <= 0) {
            return self::DEFAULTS;
        }

        return $this->normalize($this->settings->load($actorType, $actorId, SettingsService::SCOPE_PRIVACY));
    }

    /** @return array<string,bool> */
    public function capabilitiesForChat(int $chatId, int $actorChatUserId): array
    {
        $capabilities = self::DEFAULTS;
        $chat = Chat::findOne($chatId);
        if (!$chat instanceof Chat || (int)$chat->is_group === 1) {
            return $capabilities;
        }

        foreach ($this->recipientPrincipals($chatId, $actorChatUserId) as $principal) {
            $recipient = $this->load($principal['type'], $principal['id']);
            foreach (['allow_messages', 'allow_audio_calls', 'allow_video_calls', 'allow_screen_share'] as $key) {
                $capabilities[$key] = $capabilities[$key] && $recipient[$key];
            }
        }

        return $capabilities;
    }

    public function assertCanSendMessage(int $chatId, int $actorChatUserId): void
    {
        if (!$this->capabilitiesForChat($chatId, $actorChatUserId)['allow_messages']) {
            throw new ForbiddenHttpException('Собеседник запретил личные сообщения.');
        }
    }

    public function assertCanStartCall(int $chatId, int $actorChatUserId, string $mode): void
    {
        $capabilities = $this->capabilitiesForChat($chatId, $actorChatUserId);
        $key = $mode === 'video' ? 'allow_video_calls' : 'allow_audio_calls';
        if (!$capabilities[$key]) {
            throw new ForbiddenHttpException('Собеседник запретил этот тип звонков.');
        }
    }

    public function canShowPresence(int $targetChatUserId): bool
    {
        if ($targetChatUserId <= 0) {
            return false;
        }
        $principal = $this->participants->principalFromLegacyChatUserId($targetChatUserId);

        return $this->load($principal['type'], $principal['id'])['show_online_status'];
    }

    /** @return array<int,array{type:string,id:int}> */
    private function recipientPrincipals(int $chatId, int $actorChatUserId): array
    {
        $recipients = [];
        foreach ($this->participants->activeChatUserIds($chatId) as $participantId) {
            if ($participantId === $actorChatUserId) {
                continue;
            }
            $recipients[] = $this->participants->principalFromLegacyChatUserId($participantId);
        }

        return $recipients;
    }
}
