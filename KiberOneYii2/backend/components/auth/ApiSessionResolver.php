<?php

namespace backend\components\auth;

use app\models\ApiSession;
use Yii;
use yii\web\Request;

final class ApiSessionResolver
{
    private const DEFAULT_LAST_USED_REFRESH_SECONDS = 300;

    private PrincipalResolver $principalResolver;

    public function __construct(?PrincipalResolver $principalResolver = null)
    {
        $this->principalResolver = $principalResolver ?: new PrincipalResolver();
    }

    public static function getBearerToken(?Request $request = null): ?string
    {
        $token = self::getBearerCredential($request);

        return $token !== null && preg_match('/^[a-f0-9]{64}$/i', $token) ? $token : null;
    }

    public static function getBearerCredential(?Request $request = null): ?string
    {
        $request = $request ?: Yii::$app->request;
        $header = (string) $request->headers->get('Authorization', '');

        return preg_match('/^Bearer\s+(.+)$/i', $header, $matches) ? trim($matches[1]) : null;
    }

    public static function getCookieToken(?Request $request = null): ?string
    {
        $request = $request ?: Yii::$app->request;
        $cookieName = (string)(Yii::$app->params['api.sessionCookieName'] ?? 'kiberone_api_session');
        $token = (string)$request->cookies->getValue($cookieName, '');

        return preg_match('/^[a-f0-9]{64}$/i', $token) ? $token : null;
    }

    public static function getSessionToken(?Request $request = null): ?string
    {
        return self::getBearerToken($request) ?: self::getCookieToken($request);
    }

    public function resolve(?Request $request = null): ?AuthContext
    {
        $session = $this->resolveSession($request);
        if ($session === null) {
            return null;
        }

        return $this->principalResolver->buildContext(
            (string) $session->actor_type,
            (int) $session->actor_id,
            null,
            (int) $session->id
        );
    }

    public function resolveSession(?Request $request = null): ?ApiSession
    {
        $token = self::getSessionToken($request);
        if ($token === null) {
            return null;
        }

        $session = ApiSession::findActiveByTokenHash(hash('sha256', $token));
        if ($session === null) {
            return null;
        }

        $this->touchLastUsedAt($session);

        return $session;
    }

    private function touchLastUsedAt(ApiSession $session): void
    {
        $now = time();
        $refreshSeconds = (int) (getenv('API_SESSION_LAST_USED_REFRESH_SECONDS') ?: self::DEFAULT_LAST_USED_REFRESH_SECONDS);

        if ($refreshSeconds > 0 && $session->last_used_at !== null) {
            $lastUsedAt = strtotime((string) $session->last_used_at);
            if ($lastUsedAt !== false && ($now - $lastUsedAt) < $refreshSeconds) {
                return;
            }
        }

        $session->last_used_at = date('Y-m-d H:i:s', $now);
        $session->save(false, ['last_used_at']);
    }
}
