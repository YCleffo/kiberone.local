<?php

namespace backend\controllers\api\v1;

use backend\components\ApiCors;
use backend\components\auth\ApiSessionResolver;
use backend\components\EmailService;
use backend\forms\auth\EmailChangeConfirmForm;
use backend\forms\auth\EmailChangeRequestForm;
use backend\forms\auth\PasswordResetConfirmForm;
use backend\forms\auth\PasswordResetRequestForm;
use backend\serializers\AccountSerializer;
use backend\serializers\ApiSessionSerializer;
use backend\services\audit\AuditService;
use backend\services\auth\AuthService;
use backend\services\auth\EmailChangeService;
use backend\services\auth\LogoutService;
use backend\services\auth\PasswordResetService;
use backend\services\auth\SessionService;
use backend\services\auth\TwoFactorVerificationException;
use backend\services\students\StudentLoginLinkService;
use InvalidArgumentException;
use RuntimeException;
use Yii;
use yii\web\Cookie;
use yii\web\TooManyRequestsHttpException;

class AuthController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'login'      => ['POST', 'OPTIONS'],
            'link-login' => ['POST', 'OPTIONS'],
            'logout'     => ['POST', 'OPTIONS'],
            'logout-all' => ['POST', 'OPTIONS'],
            'me'         => ['GET', 'OPTIONS'],
            'sessions'   => ['GET', 'OPTIONS'],
            'revoke-session' => ['DELETE', 'OPTIONS'],
            'revoke-other-sessions' => ['POST', 'OPTIONS'],
            'restore-password' => ['POST', 'OPTIONS'],
            'confirm-password-reset' => ['POST', 'OPTIONS'],
            'request-email-change' => ['POST', 'OPTIONS'],
            'confirm-email-change' => ['POST', 'OPTIONS'],
            'options'    => ['OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return array_merge(parent::publicActions(), ['login', 'link-login', 'restore-password', 'confirm-password-reset']);
    }

    protected function createsBrowserSession(string $actionId): bool
    {
        return in_array($actionId, ['login', 'link-login'], true);
    }

    public function actionLogin(): array
    {
        $body        = Yii::$app->request->getBodyParams();
        $email       = mb_strtolower(trim((string) ($body['email'] ?? '')));
        $password    = (string) ($body['password'] ?? '');
        $accountType = trim((string) ($body['account_type'] ?? 'auto'));
        $twoFactorCode = trim((string) (
            $body['totp_code']
            ?? $body['two_factor_code']
            ?? $body['code']
            ?? $body['recovery_code']
            ?? ''
        ));
        $challengeToken = trim((string) (
            $body['challenge_token']
            ?? $body['challengeToken']
            ?? $body['two_factor_token']
            ?? ''
        ));
        $deviceSnapshot = is_array($body['device_snapshot'] ?? null) ? $body['device_snapshot'] : [];

        if ($challengeToken !== '') {
            try {
                $data = (new AuthService())->loginWithChallenge(
                    $challengeToken,
                    $twoFactorCode,
                    Yii::$app->request->userAgent,
                    Yii::$app->request->userIP,
                    $deviceSnapshot
                );
            } catch (TwoFactorVerificationException $exception) {
                return $this->fail('invalid_two_factor_code', $exception->getMessage(), 401);
            } catch (TooManyRequestsHttpException $exception) {
                return $this->fail('rate_limited', $exception->getMessage(), 429);
            } catch (RuntimeException $exception) {
                Yii::warning(['event' => 'auth_login_unavailable'], __METHOD__);
                return $this->fail('auth_unavailable', 'Authentication is temporarily unavailable.', 503);
            }

            if ($data === null) {
                return $this->fail(
                    'invalid_two_factor_challenge',
                    'Сессия подтверждения недействительна или истекла. Войдите заново.',
                    401
                );
            }
        } else {
            if ($email === '' || $password === '') {
                return $this->fail('validation_error', 'Требуются email и пароль.', 422);
            }

            try {
                $data = (new AuthService())->login(
                    $email,
                    $password,
                    $accountType,
                    Yii::$app->request->userAgent,
                    Yii::$app->request->userIP,
                    $deviceSnapshot,
                    $twoFactorCode
                );
            } catch (InvalidArgumentException $exception) {
                return $this->fail('validation_error', $exception->getMessage(), 422);
            } catch (TwoFactorVerificationException $exception) {
                return $this->fail('invalid_two_factor_code', $exception->getMessage(), 401);
            } catch (TooManyRequestsHttpException $exception) {
                return $this->fail('rate_limited', $exception->getMessage(), 429);
            } catch (RuntimeException $exception) {
                Yii::warning(['event' => 'auth_login_unavailable'], __METHOD__);
                return $this->fail('auth_unavailable', 'Authentication is temporarily unavailable.', 503);
            }

            if ($data === null) {
                return $this->fail('invalid_credentials', 'Неверный email или пароль.', 401);
            }

            if (!empty($data['two_factor_required'])) {
                return $this->twoFactorRequired(
                    (string)($data['challenge_token'] ?? ''),
                    (int)($data['expires_in'] ?? 300)
                );
            }
        }

        return $this->success($this->finalizeSessionResponse($data));
    }

    public function actionLinkLogin(): array
    {
        $body = Yii::$app->request->getBodyParams();
        $token = trim((string)($body['token'] ?? ''));
        $deviceSnapshot = is_array($body['device_snapshot'] ?? null) ? $body['device_snapshot'] : [];

        if ($token === '') {
            return $this->fail('validation_error', 'Требуется токен ссылки для входа.', 422);
        }

        $result = (new StudentLoginLinkService())->loginByToken(
            $token,
            Yii::$app->request->userAgent,
            Yii::$app->request->userIP,
            $deviceSnapshot
        );
        if (empty($result['success'])) {
            return $this->fail(
                (string)($result['code'] ?? 'invalid_login_link'),
                (string)($result['message'] ?? 'Ссылка для входа недействительна.'),
                (int)($result['status'] ?? 401)
            );
        }

        return $this->success($this->finalizeSessionResponse((array)$result['data']));
    }

    private function finalizeSessionResponse(array $data): array
    {
        if (ApiCors::hasTrustedRequestOrigin(Yii::$app->request)) {
            $this->setApiSessionCookie((string)$data['token'], (string)$data['expires_at']);
        }
        $returnBearer = $this->shouldReturnBearerToken();
        $data['auth_transport'] = $returnBearer ? 'bearer' : 'cookie';
        if (!$returnBearer) {
            unset($data['token']);
        }

        return $data;
    }

    private function twoFactorRequired(string $challengeToken, int $expiresIn = 300): array
    {
        Yii::$app->response->setStatusCode(200);

        return [
            'success' => false,
            'error' => [
                'code' => 'totp_required',
                'message' => 'Введите код двухфакторной аутентификации',
                'fields' => [],
            ],
            'challengeToken' => $challengeToken,
            'challenge_token' => $challengeToken,
            'twoFactorRequired' => true,
            'two_factor_required' => true,
            'expiresIn' => $expiresIn,
            'data' => [
                'twoFactorRequired' => true,
                'two_factor_required' => true,
                'challengeToken' => $challengeToken,
                'challenge_token' => $challengeToken,
                'expiresIn' => $expiresIn,
            ],
        ];
    }

    public function actionLogout(): array
    {
        $resolver = new ApiSessionResolver();
        $session  = $resolver->resolveSession();

        if ($session === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        (new LogoutService())->logoutCurrent($session);
        $this->clearApiSessionCookie();

        return $this->success(['revoked' => true]);
    }

    public function actionLogoutAll(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $revoked = (new LogoutService())->logoutAll($context->actorType, $context->actorId);
        $this->clearApiSessionCookie();

        return $this->success(['revoked' => $revoked]);
    }

    public function actionRestorePassword(): array
    {
        $form = new PasswordResetRequestForm();
        $form->load(Yii::$app->request->getBodyParams(), '');

        if (!$form->validate()) {
            return $this->fail('validation_error', 'Некорректный email.', 422, ['fields' => $form->getErrors()]);
        }

        try {
            $result = (new PasswordResetService())->requestByEmail(
                (string)$form->email,
                (string)$form->account_type
            );
        } catch (RuntimeException $exception) {
            Yii::warning(['event' => 'password_reset_unavailable'], __METHOD__);
            return $this->fail('password_reset_unavailable', 'Восстановление пароля временно недоступно.', 503);
        }

        return $this->success(['message' => $result['message']]);
    }

    public function actionConfirmPasswordReset(): array
    {
        $form = new PasswordResetConfirmForm();
        $form->load(Yii::$app->request->getBodyParams(), '');

        if (!$form->validate()) {
            return $this->fail('validation_error', 'Некорректные данные восстановления пароля.', 422, ['fields' => $form->getErrors()]);
        }

        try {
            $confirmed = (new PasswordResetService())->confirm((string)$form->token, (string)$form->newPassword);
        } catch (RuntimeException $exception) {
            Yii::warning(['event' => 'password_reset_unavailable'], __METHOD__);
            return $this->fail('password_reset_unavailable', 'Восстановление пароля временно недоступно.', 503);
        }

        if (!$confirmed) {
            return $this->fail('invalid_reset_token', 'Токен восстановления пароля некорректен или истёк.', 400);
        }

        return $this->success(['message' => 'Пароль обновлён.']);
    }

    public function actionRequestEmailChange(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $form = new EmailChangeRequestForm();
        $body = Yii::$app->request->getBodyParams();
        $form->load($body, '');

        if (!$form->validate()) {
            return $this->fail('validation_error', 'Некорректные данные смены email.', 422, ['fields' => $form->getErrors()]);
        }
        if (!$this->clientActorIdMatches($body, $context->actorId)) {
            return $this->fail('forbidden_actor', 'ID клиента не совпадает с авторизованной сессией.', 403);
        }

        try {
            $result = (new EmailChangeService())->request($context->actorType, $context->actorId, (string)$form->newEmail);
        } catch (RuntimeException $exception) {
            Yii::warning(['event' => 'email_change_unavailable'], __METHOD__);
            return $this->fail('email_change_unavailable', 'Смена email временно недоступна.', 503);
        }

        if (!$result['success']) {
            return $this->fail($result['code'], $result['message'], (int)$result['status']);
        }

        return $this->success(['message' => $result['message']]);
    }

    public function actionConfirmEmailChange(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $form = new EmailChangeConfirmForm();
        $body = Yii::$app->request->getBodyParams();
        $form->load($body, '');

        if (!$form->validate()) {
            return $this->fail('validation_error', 'Некорректные данные смены email.', 422, ['fields' => $form->getErrors()]);
        }
        if (!$this->clientActorIdMatches($body, $context->actorId)) {
            return $this->fail('forbidden_actor', 'ID клиента не совпадает с авторизованной сессией.', 403);
        }

        try {
            $result = (new EmailChangeService())->confirm(
                $context->actorType,
                $context->actorId,
                (string)$form->newEmail,
                (string)$form->confirmCode
            );
        } catch (RuntimeException $exception) {
            Yii::warning(['event' => 'email_change_unavailable'], __METHOD__);
            return $this->fail('email_change_unavailable', 'Смена email временно недоступна.', 503);
        }

        if (!$result['success']) {
            return $this->fail($result['code'], $result['message'], (int)$result['status']);
        }

        return $this->success(['message' => $result['message']]);
    }

    public function actionMe(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        try {
            $suppressMustChange = $context->actorType === 'student'
                && (new StudentLoginLinkService())->isLinkSessionId($context->sessionId);
            $data = [
                'account'          => AccountSerializer::serialize($context->actorType, $context->actor, $suppressMustChange),
                'roles'            => $context->roles,
                'subjectStudentId' => $context->subjectStudentId,
            ];

            if ($this->shouldReturnBearerToken()) {
                $token = ApiSessionResolver::getSessionToken();
                if ($token !== null) {
                    $data['token_type'] = 'Bearer';
                    $data['token'] = $token;
                    $data['auth_transport'] = 'bearer';
                }
            }

            return $this->success($data);
        } catch (RuntimeException $exception) {
            Yii::warning(['event' => 'auth_me_unavailable'], __METHOD__);
            return $this->fail('auth_unavailable', 'Профиль аккаунта временно недоступен.', 503);
        }
    }

    public function actionSessions(): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $sessions = (new SessionService())->activeForActor($context->actorType, $context->actorId);

        return $this->success([
            'sessions' => ApiSessionSerializer::serializeList($sessions, $context->sessionId),
        ]);
    }

    public function actionRevokeSession(int $id): array
    {
        $context = $this->authContext();
        if ($context === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        if ($context->sessionId !== null && $id === (int)$context->sessionId) {
            return $this->fail('current_session', 'Для текущей сессии используйте endpoint выхода.', 422);
        }

        $sessionService = new SessionService();
        $session = $sessionService->activeForActorById($context->actorType, $context->actorId, $id);
        if ($session === null) {
            return $this->fail('not_found', 'Активная сессия не найдена.', 404);
        }

        $sessionService->revoke($session);
        (new AuditService())->record('auth.session.revoke', 'success', [
            'actor_type' => $context->actorType,
            'actor_id' => $context->actorId,
            'subject_type' => 'api_session',
            'subject_id' => $session->id,
            'metadata' => ['current_session_id' => $context->sessionId],
        ]);
        $this->sendSecurityAlert($context->actor, 'Одна из активных сессий KiberOne была завершена.');

        return $this->success(['revoked' => true, 'session_id' => (int)$session->id]);
    }

    public function actionRevokeOtherSessions(): array
    {
        $context = $this->authContext();
        if ($context === null || $context->sessionId === null) {
            return $this->fail('unauthorized', 'Требуется авторизация.', 401);
        }

        $revoked = (new SessionService())->revokeOthers($context->actorType, $context->actorId, $context->sessionId);
        (new AuditService())->record('auth.session.revoke_others', 'success', [
            'actor_type' => $context->actorType,
            'actor_id' => $context->actorId,
            'metadata' => [
                'current_session_id' => $context->sessionId,
                'revoked' => $revoked,
            ],
        ]);
        $this->sendSecurityAlert($context->actor, 'Остальные активные сессии KiberOne были завершены.');

        return $this->success(['revoked' => $revoked]);
    }

    private function sendSecurityAlert(object $actor, string $message): void
    {
        $email = trim((string)($actor->email ?? ''));
        if ($email === '') {
            return;
        }

        EmailService::sendSecurityAlertDeferred($email, $message);
    }

    private function clientActorIdMatches(array $body, int $actorId): bool
    {
        if (!array_key_exists('id', $body) || $body['id'] === null || $body['id'] === '') {
            return true;
        }

        return (int)$body['id'] === $actorId;
    }

    private function setApiSessionCookie(string $plainToken, string $expiresAt): void
    {
        $options = [
            'name' => $this->apiSessionCookieName(),
            'value' => $plainToken,
            'expire' => strtotime($expiresAt) ?: (time() + 1209600),
            'httpOnly' => true,
            'secure' => $this->apiSessionCookieSecure(),
            'sameSite' => Cookie::SAME_SITE_LAX,
            'path' => '/',
        ];
        if ($this->apiSessionCookieDomain() !== '') {
            $options['domain'] = $this->apiSessionCookieDomain();
        }

        Yii::$app->response->cookies->add(new Cookie($options));
    }

    private function clearApiSessionCookie(): void
    {
        $options = [
            'name' => $this->apiSessionCookieName(),
            'value' => '',
            'httpOnly' => true,
            'secure' => $this->apiSessionCookieSecure(),
            'sameSite' => Cookie::SAME_SITE_LAX,
            'path' => '/',
        ];
        if ($this->apiSessionCookieDomain() !== '') {
            $options['domain'] = $this->apiSessionCookieDomain();
        }

        Yii::$app->response->cookies->remove(new Cookie($options));
    }

    private function apiSessionCookieName(): string
    {
        return (string)(Yii::$app->params['api.sessionCookieName'] ?? 'kiberone_api_session');
    }

    private function apiSessionCookieDomain(): string
    {
        return trim((string)(Yii::$app->params['api.sessionCookieDomain'] ?? ''));
    }

    private function apiSessionCookieSecure(): bool
    {
        $configured = Yii::$app->params['api.sessionCookieSecure'] ?? null;
        if ($configured !== null) {
            return (bool)$configured;
        }

        return Yii::$app->request->isSecureConnection;
    }

    private function shouldReturnBearerToken(): bool
    {
        return (bool)(Yii::$app->params['api.sessionReturnBearer'] ?? false);
    }
}
