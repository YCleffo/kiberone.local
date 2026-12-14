<?php

namespace backend\services\auth;

use app\models\ApiSession;
use backend\components\auth\PrincipalResolver;
use backend\components\EmailService;
use backend\services\audit\AuditService;
use Yii;

final class LogoutService
{
    private SessionService $sessionService;

    public function __construct(
        ?SessionService $sessionService = null
    ) {
        $this->sessionService = $sessionService ?? new SessionService();
    }

    /**
     * Revoke the given API session.
     */
    public function logoutCurrent(ApiSession $session): void
    {
        $this->sessionService->revoke($session);
        (new AuditService())->record('auth.logout', 'success', [
            'actor_type' => (string)$session->actor_type,
            'actor_id' => (int)$session->actor_id,
            'subject_type' => 'api_session',
            'subject_id' => $session->id,
        ]);
    }

    /**
     * Revoke all active sessions for the actor.
     *
     * @return int Number of api_session rows revoked.
     */
    public function logoutAll(string $actorType, int $actorId): int
    {
        $count = $this->sessionService->revokeAll($actorType, $actorId);
        (new AuditService())->record('auth.logout_all', 'success', [
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'metadata' => ['revoked' => $count],
        ]);
        $this->sendSecurityAlert($actorType, $actorId, 'Выполнен выход со всех устройств KiberOne.');
        return $count;
    }

    private function sendSecurityAlert(string $actorType, int $actorId, string $message): void
    {
        $actor = (new PrincipalResolver())->resolveActor($actorType, $actorId);
        $email = trim((string)($actor->email ?? ''));
        if ($email === '') {
            return;
        }

        try {
            EmailService::sendSecurityAlert($email, $message);
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'security_alert_email_failed', 'actor_type' => $actorType, 'actor_id' => $actorId], __METHOD__);
        }
    }
}
