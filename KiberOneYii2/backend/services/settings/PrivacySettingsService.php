<?php

namespace backend\services\settings;

use app\models\Chat;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class PrivacySettingsService
{
    public const DEFAULTS = [
        'allow_messages' => true,
        'allow_calls' => true,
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

        // В старых настройках запрет личных сообщений распространялся и на звонки.
        if (!array_key_exists('allow_calls', $payload)) {
            $normalized['allow_calls'] = $normalized['allow_messages'];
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
        $chat = Chat::findOne($chatId);
        if (!$chat instanceof Chat || (int)$chat->is_group === 1) {
            return self::DEFAULTS;
        }

        return $this->combineCapabilities($this->recipientPrincipals($chatId, $actorChatUserId));
    }

    /**
     * Capability-объединение для готового списка получателей (батчинг в listChats).
     *
     * @param array<int,array{type:string,id:int}> $recipientPrincipals
     * @return array<string,bool>
     */
    public function combineCapabilities(array $recipientPrincipals): array
    {
        return $this->combineCapabilitiesFromMap($recipientPrincipals, $this->loadManyPrincipals($recipientPrincipals));
    }

    /**
     * Пакетная загрузка приватности для списка принципалов: по одному
     * запросу на тип актора вместо запроса на каждого получателя (N+1).
     *
     * @param array<int,array{type:string,id:int}> $principals
     * @return array<string,array<string,bool>> карта "type:id" => capabilities
     */
    public function loadManyPrincipals(array $principals): array
    {
        $idsByType = [];
        foreach ($principals as $principal) {
            $type = (string)($principal['type'] ?? '');
            $id = (int)($principal['id'] ?? 0);
            if ($type === '' || $id <= 0) {
                continue;
            }
            $idsByType[$type][$id] = true;
        }

        $loaded = [];
        foreach ($idsByType as $type => $ids) {
            foreach ($this->loadMany($type, array_keys($ids)) as $id => $capabilities) {
                $loaded[$type . ':' . $id] = $capabilities;
            }
        }

        return $loaded;
    }

    /**
     * Capability-объединение из предзагруженной карты loadManyPrincipals.
     *
     * @param array<int,array{type:string,id:int}> $recipientPrincipals
     * @param array<string,array<string,bool>> $loaded
     * @return array<string,bool>
     */
    public function combineCapabilitiesFromMap(array $recipientPrincipals, array $loaded): array
    {
        $capabilities = self::DEFAULTS;
        foreach ($recipientPrincipals as $principal) {
            $recipient = $loaded[(string)($principal['type'] ?? '') . ':' . (int)($principal['id'] ?? 0)] ?? self::DEFAULTS;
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

    public function canReceiveCall(int $targetChatUserId): bool
    {
        $principal = $this->participants->principalFromLegacyChatUserId($targetChatUserId);
        return $this->load($principal['type'], $principal['id'])['allow_calls'];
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
