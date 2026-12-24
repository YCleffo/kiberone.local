<?php

namespace backend\services\settings;

use app\models\Chat;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class PrivacySettingsService
{
    public const DEFAULTS = [
        'allow_messages' => true,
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
            foreach (array_keys(self::DEFAULTS) as $key) {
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

    /** @param int[] $ids @return array<int,array<string,bool>> */
    public function loadMany(string $actorType, array $ids): array
    {
        if ($ids === []) return [];
        $rows = \app\models\AccountSettings::find()->where([
            'actor_type' => $actorType, 'actor_id' => $ids, 'scope' => SettingsService::SCOPE_PRIVACY,
        ])->indexBy('actor_id')->all();
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $this->normalize(isset($rows[$id]) ? $rows[$id]->getPayload() : []);
        }
        return $result;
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
