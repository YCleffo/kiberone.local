<?php

namespace backend\services\auth;

use app\models\ApiSession;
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
}
