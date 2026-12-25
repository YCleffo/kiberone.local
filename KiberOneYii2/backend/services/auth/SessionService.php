<?php

namespace backend\services\auth;

use app\models\ApiSession;
use RuntimeException;
use Yii;

final class SessionService
{
    /**
     * @return ApiSession[]
     */
    public function activeForActor(string $actorType, int $actorId): array
    {
        return ApiSession::findActiveForActor($actorType, $actorId)
            ->orderBy([
                'last_used_at' => SORT_DESC,
                'created_at' => SORT_DESC,
                'id' => SORT_DESC,
            ])
            ->all();
    }

    public function activeForActorById(string $actorType, int $actorId, int $sessionId): ?ApiSession
    {
        /** @var ApiSession|null $session */
        $session = ApiSession::findActiveForActor($actorType, $actorId)
            ->andWhere(['id' => $sessionId])
            ->one();

        return $session;
    }

    /**
     * @param array<string,mixed> $deviceSnapshot
     * @param array<string,mixed> $trustedMetadata
     */
    public function create(string $actorType, int $actorId, ?string $userAgent = null, ?string $ipAddress = null, array $deviceSnapshot = [], array $trustedMetadata = []): array
    {
        $plainToken = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $ttl = (int) (getenv('API_SESSION_TTL_SECONDS') ?: 1209600);

        $session = new ApiSession();
        $session->actor_type = $actorType;
        $session->actor_id = $actorId;
        $session->token_hash = hash('sha256', $plainToken);
        $session->created_at = $now;
        $session->expires_at = date('Y-m-d H:i:s', time() + $ttl);

        if (!$session->hasAttribute('user_agent_hash') || !$session->hasAttribute('ip_hash') || !$session->hasAttribute('device_snapshot_json')) {
            throw new RuntimeException('Колонки privacy hash API-сессий не обновлены миграциями.');
        }

        $session->user_agent_hash = $this->hmac($userAgent);
        $session->ip_hash = $this->hmac($ipAddress);

        $session->user_agent = mb_substr(trim((string)$userAgent), 0, 255) ?: null;
        $session->ip_address = filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : null;
        $metadata = (new SessionMetadataService())->build(
            $userAgent,
            $session->ip_address,
            $deviceSnapshot,
            Yii::$app->has('request') && Yii::$app->request instanceof \yii\web\Request ? Yii::$app->request : null,
            $trustedMetadata
        );
        $session->device_snapshot_json = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!$session->save()) {
            throw new RuntimeException('Не удалось создать API-сессию.');
        }

        return [
            'plainToken' => $plainToken,
            'session' => $session,
        ];
    }

    public function revokeToken(string $plainToken): bool
    {
        $session = ApiSession::findActiveByTokenHash(hash('sha256', $plainToken));
        if ($session === null) {
            return false;
        }

        return $this->revoke($session);
    }

    public function revoke(ApiSession $session): bool
    {
        $session->revoked_at = date('Y-m-d H:i:s');
        return (bool) $session->save(false, ['revoked_at']);
    }

    public function revokeAll(string $actorType, int $actorId): int
    {
        return (int) ApiSession::updateAll(
            ['revoked_at' => date('Y-m-d H:i:s')],
            [
                'and',
                ['actor_type' => $actorType, 'actor_id' => $actorId, 'revoked_at' => null],
                ['>', 'expires_at', date('Y-m-d H:i:s')],
            ]
        );
    }

    public function revokeOthers(string $actorType, int $actorId, int $currentSessionId): int
    {
        return (int) ApiSession::updateAll(
            ['revoked_at' => date('Y-m-d H:i:s')],
            [
                'and',
                ['actor_type' => $actorType, 'actor_id' => $actorId, 'revoked_at' => null],
                ['<>', 'id', $currentSessionId],
                ['>', 'expires_at', date('Y-m-d H:i:s')],
            ]
        );
    }

    /**
     * Отметить активность текущей сессии (last_used_at) для присутствия.
     */
    public function touchLastUsed(int $sessionId): int
    {
        return (int) ApiSession::updateAll(
            ['last_used_at' => date('Y-m-d H:i:s')],
            ['id' => $sessionId, 'revoked_at' => null]
        );
    }

    private function hmac(?string $value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        $key = (string)getenv('API_SESSION_HMAC_KEY');
        if ($key === '') {
            throw new RuntimeException('API_SESSION_HMAC_KEY не настроен.');
        }

        $cookieKey = '';
        if (Yii::$app->has('request') && Yii::$app->request instanceof \yii\web\Request) {
            $cookieKey = (string)Yii::$app->request->cookieValidationKey;
        }
        if ($cookieKey !== '' && hash_equals($cookieKey, $key)) {
            throw new RuntimeException('API_SESSION_HMAC_KEY не должен совпадать с cookieValidationKey.');
        }

        return hash_hmac('sha256', $value, $key);
    }
}
