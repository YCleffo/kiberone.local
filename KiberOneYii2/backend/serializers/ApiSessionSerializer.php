<?php

namespace backend\serializers;

use app\models\ApiSession;

final class ApiSessionSerializer
{
    public static function serialize(ApiSession $session, ?int $currentSessionId = null): array
    {
        $device = json_decode((string)$session->device_snapshot_json, true);
        if (!is_array($device)) {
            $device = [];
        }

        return [
            'id' => (int)$session->id,
            'actor_type' => (string)$session->actor_type,
            'created_at' => $session->created_at,
            'last_used_at' => $session->last_used_at,
            'last_activity_at' => $session->last_used_at ?: $session->created_at,
            'expires_at' => $session->expires_at,
            'current' => $currentSessionId !== null && (int)$session->id === $currentSessionId,
            'device' => [
                'browser' => $device['browser'] ?? null,
                'platform' => $device['platform'] ?? null,
                'device_type' => $device['device_type'] ?? null,
                'language' => $device['language'] ?? null,
                'timezone' => $device['timezone'] ?? null,
                'screen' => $device['screen'] ?? null,
                'location' => $device['location'] ?? null,
                'ip_address' => $session->ip_address,
                'known' => !empty($device['browser']) || !empty($device['platform']),
            ],
        ];
    }

    /**
     * @param ApiSession[] $sessions
     */
    public static function serializeList(array $sessions, ?int $currentSessionId = null): array
    {
        return array_map(
            static fn(ApiSession $session): array => self::serialize($session, $currentSessionId),
            $sessions
        );
    }
}
