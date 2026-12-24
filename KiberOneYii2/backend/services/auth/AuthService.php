<?php

namespace backend\services\auth;

use app\models\Admins;
use app\models\ApiSession;
use app\models\Parents;
use app\models\RateLimitBucket;
use app\models\Users;
use backend\components\EmailService;
use backend\components\auth\PrincipalResolver;
use backend\serializers\AccountSerializer;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\security\RateLimitService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\ActiveRecord;
use yii\web\Request;
use yii\web\TooManyRequestsHttpException;

final class AuthService
{
    public const LOGIN_RATE_LIMIT_BUCKET = 'auth.login';
    private const LOGIN_RATE_LIMIT_MAX_ATTEMPTS = 10;
    private const LOGIN_RATE_LIMIT_WINDOW_SECONDS = 900;
    // Агрегатный лимит на учётную запись со всех IP: ботнет не даёт
    // распределённый перебор по 10 попыток на пару (email, IP).
    private const LOGIN_EMAIL_RATE_LIMIT_MAX_ATTEMPTS = 30;
    private const PARENT_LOGIN_ALLOWED_STATUS = 'active';
    private const TWO_FACTOR_CHALLENGE_TTL = 300;

    private SessionService $sessionService;
    private TwoFactorService $twoFactorService;

    public function __construct(?SessionService $sessionService = null, ?TwoFactorService $twoFactorService = null)
    {
        $this->sessionService = $sessionService ?: new SessionService();
        $this->twoFactorService = $twoFactorService ?: new TwoFactorService();
    }

    public function login(
        string $email,
        string $password,
        string $accountType,
        ?string $userAgent = null,
        ?string $ipAddress = null,
        array $deviceSnapshot = [],
        string $twoFactorCode = ''
    ): ?array {
        $email = mb_strtolower(trim($email));
        $accountType = $accountType ?: 'auto';
        $twoFactorCode = trim($twoFactorCode);
        $allowed = [
            PrincipalResolver::ACTOR_STAFF,
            PrincipalResolver::ACTOR_STUDENT,
            PrincipalResolver::ACTOR_PARENT,
            'auto',
        ];

        if (!in_array($accountType, $allowed, true)) {
            throw new InvalidArgumentException('Неподдерживаемый тип аккаунта.');
        }

        $rateLimiter = new RateLimitService();
        $rateLimitScope = self::loginRateLimitScope($email, $ipAddress);
        $rateLimit = $rateLimiter->attempt(
            self::LOGIN_RATE_LIMIT_BUCKET,
            $rateLimitScope,
            $this->loginRateLimitMaxAttempts(),
            $this->loginRateLimitWindowSeconds()
        );
        if (!$rateLimit['allowed']) {
            (new SecurityEventService())->record('auth.login.rate_limited', 'failure', [
                'account_type' => $accountType,
            ], $email);
            throw new TooManyRequestsHttpException('Слишком много попыток входа. Попробуйте позже.');
        }
        $emailRateLimit = $rateLimiter->attempt(
            self::LOGIN_RATE_LIMIT_BUCKET,
            self::loginRateLimitEmailScope($email),
            self::loginEmailRateLimitMaxAttempts(),
            $this->loginRateLimitWindowSeconds()
        );
        if (!$emailRateLimit['allowed']) {
            (new SecurityEventService())->record('auth.login.email_rate_limited', 'failure', [
                'account_type' => $accountType,
            ], $email);
            throw new TooManyRequestsHttpException('Слишком много попыток входа для учётной записи. Попробуйте позже.');
        }
        $attemptsInWindow = $rateLimit['hits'];

        $principal = $this->authenticateByType($email, $password, $accountType);
        if ($principal === null) {
            (new SecurityEventService())->record('auth.login.failed', 'failure', [
                'account_type' => $accountType,
            ], $email);
            return null;
        }

        [$actorType, $actor] = $principal;

        if ($actorType === PrincipalResolver::ACTOR_STAFF
            && $actor instanceof Admins
            && $this->twoFactorService->isEnabled($actor)) {
            if ($twoFactorCode === '') {
                (new SecurityEventService())->record('auth.login.2fa_required', 'success', [
                    'account_type' => $accountType,
                ], $email);

                return [
                    'two_factor_required' => true,
                    'challenge_token' => $this->issueChallengeToken($actor),
                    'expires_in' => self::TWO_FACTOR_CHALLENGE_TTL,
                ];
            }

            $verification = $this->twoFactorService->verifySecondFactor($actor, $twoFactorCode);
            if (empty($verification['success'])) {
                (new SecurityEventService())->record('auth.login.2fa_failed', 'failure', [
                    'account_type' => $accountType,
                ], $email);
                throw new TwoFactorVerificationException('Неверный код двухфакторной аутентификации.');
            }

            (new SecurityEventService())->record('auth.login.2fa_success', 'success', [
                'account_type' => $accountType,
                'method' => (string)($verification['method'] ?? 'totp'),
            ], $email);
        }

        return $this->finishLogin(
            $actorType,
            $actor,
            $accountType,
            $email,
            $userAgent,
            $ipAddress,
            $deviceSnapshot,
            $rateLimiter,
            $rateLimitScope,
            $attemptsInWindow
        );
    }

    public function loginWithChallenge(
        string $challengeToken,
        string $twoFactorCode,
        ?string $userAgent = null,
        ?string $ipAddress = null,
        array $deviceSnapshot = []
    ): ?array {
        $challengeToken = trim($challengeToken);
        $twoFactorCode = trim($twoFactorCode);
        if ($challengeToken === '') {
            return null;
        }

        $payload = $this->decodeChallengeToken($challengeToken);
        if ($payload === null) {
            (new SecurityEventService())->record('auth.login.2fa_challenge_invalid', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ]);
            return null;
        }

        $admin = Admins::findOne((int)$payload['sub']);
        if (!$admin instanceof Admins || !$this->challengeMatchesAdmin($payload, $admin)) {
            (new SecurityEventService())->record('auth.login.2fa_challenge_invalid', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ]);
            return null;
        }

        $email = mb_strtolower(trim((string)$admin->email));
        $rateLimiter = new RateLimitService();
        $rateLimitScope = self::loginRateLimitScope($email, $ipAddress);
        $rateLimit = $rateLimiter->attempt(
            self::LOGIN_RATE_LIMIT_BUCKET,
            $rateLimitScope,
            $this->loginRateLimitMaxAttempts(),
            $this->loginRateLimitWindowSeconds()
        );
        if (!$rateLimit['allowed']) {
            (new SecurityEventService())->record('auth.login.rate_limited', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ], $email);
            throw new TooManyRequestsHttpException('Слишком много попыток входа. Попробуйте позже.');
        }
        $emailRateLimit = $rateLimiter->attempt(
            self::LOGIN_RATE_LIMIT_BUCKET,
            self::loginRateLimitEmailScope($email),
            self::loginEmailRateLimitMaxAttempts(),
            $this->loginRateLimitWindowSeconds()
        );
        if (!$emailRateLimit['allowed']) {
            (new SecurityEventService())->record('auth.login.email_rate_limited', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ], $email);
            throw new TooManyRequestsHttpException('Слишком много попыток входа для учётной записи. Попробуйте позже.');
        }
        $attemptsInWindow = $rateLimit['hits'];

        $nonce = (string)$payload['nonce'];
        if ($this->isChallengeNonceUsed($nonce)) {
            (new SecurityEventService())->record('auth.login.2fa_challenge_replayed', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ], $email);
            return null;
        }

        if ($twoFactorCode === '') {
            throw new TwoFactorVerificationException('Введите код двухфакторной аутентификации.');
        }

        $verification = $this->twoFactorService->verifySecondFactor($admin, $twoFactorCode);
        if (empty($verification['success'])) {
            (new SecurityEventService())->record('auth.login.2fa_failed', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ], $email);
            throw new TwoFactorVerificationException('Неверный код двухфакторной аутентификации.');
        }

        if (!$this->consumeChallengeNonce($nonce)) {
            (new SecurityEventService())->record('auth.login.2fa_challenge_replayed', 'failure', [
                'account_type' => PrincipalResolver::ACTOR_STAFF,
            ], $email);
            return null;
        }

        (new SecurityEventService())->record('auth.login.2fa_success', 'success', [
            'account_type' => PrincipalResolver::ACTOR_STAFF,
            'method' => (string)($verification['method'] ?? 'totp'),
        ], $email);

        return $this->finishLogin(
            PrincipalResolver::ACTOR_STAFF,
            $admin,
            PrincipalResolver::ACTOR_STAFF,
            $email,
            $userAgent,
            $ipAddress,
            $deviceSnapshot,
            $rateLimiter,
            $rateLimitScope,
            $attemptsInWindow
        );
    }

    private function finishLogin(
        string $actorType,
        ActiveRecord $actor,
        string $accountType,
        string $email,
        ?string $userAgent,
        ?string $ipAddress,
        array $deviceSnapshot,
        RateLimitService $rateLimiter,
        string $rateLimitScope,
        int $attemptsInWindow
    ): array {
        $rateLimiter->reset(
            self::LOGIN_RATE_LIMIT_BUCKET,
            $rateLimitScope,
            $this->loginRateLimitWindowSeconds()
        );
        if ($attemptsInWindow > 1) {
            (new SecurityEventService())->record('auth.login.success_after_failures', 'success', [
                'account_type' => $accountType,
                'attempts_in_window' => $attemptsInWindow,
            ], $email);
        }

        $sessionData = $this->sessionService->create($actorType, (int) $actor->id, $userAgent, $ipAddress, $deviceSnapshot);
        $session = $sessionData['session'];

        (new AuditService())->record('auth.login.success', 'success', [
            'actor_type' => $actorType,
            'actor_id' => (int)$actor->id,
            'subject_type' => 'api_session',
            'subject_id' => $session->id,
            'metadata' => ['account_type' => $accountType],
        ]);
        $this->notifyNewDeviceLogin($actorType, $actor, $session);

        return [
            'token_type' => 'Bearer',
            'token' => $sessionData['plainToken'],
            'expires_at' => $session->expires_at,
            'account' => AccountSerializer::serialize($actorType, $actor),
        ];
    }

    private function issueChallengeToken(Admins $admin): string
    {
        $payload = [
            'sub' => (int)$admin->id,
            'exp' => time() + self::TWO_FACTOR_CHALLENGE_TTL,
            'nonce' => bin2hex(random_bytes(16)),
            'pw' => $this->passwordFingerprint($admin),
            'sec' => $this->secretFingerprint($admin),
        ];
        $encodedPayload = $this->base64UrlEncode(
            json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
        $signature = hash_hmac('sha256', $encodedPayload, $this->challengeSigningKey(), true);

        return $encodedPayload . '.' . $this->base64UrlEncode($signature);
    }

    private function decodeChallengeToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$encodedPayload, $encodedSignature] = $parts;
        $providedSignature = $this->base64UrlDecode($encodedSignature);
        if ($providedSignature === null) {
            return null;
        }

        try {
            $expectedSignature = hash_hmac('sha256', $encodedPayload, $this->challengeSigningKey(), true);
        } catch (Throwable $exception) {
            return null;
        }
        if (!hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $json = $this->base64UrlDecode($encodedPayload);
        if ($json === null) {
            return null;
        }

        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            return null;
        }

        foreach (['sub', 'exp', 'nonce', 'pw', 'sec'] as $requiredKey) {
            if (!array_key_exists($requiredKey, $payload)) {
                return null;
            }
        }

        if ((int)$payload['sub'] <= 0 || (int)$payload['exp'] <= time()) {
            return null;
        }
        if (!is_string($payload['nonce']) || strlen($payload['nonce']) < 16) {
            return null;
        }

        return $payload;
    }

    private function challengeMatchesAdmin(array $payload, Admins $admin): bool
    {
        if (!$this->twoFactorService->isEnabled($admin)) {
            return false;
        }
        if (!hash_equals($this->passwordFingerprint($admin), (string)$payload['pw'])) {
            return false;
        }

        return hash_equals($this->secretFingerprint($admin), (string)$payload['sec']);
    }

    private function passwordFingerprint(Admins $admin): string
    {
        return substr(hash('sha256', (string)$admin->password), 0, 32);
    }

    private function secretFingerprint(Admins $admin): string
    {
        $secret = $admin->hasAttribute('totp_secret') ? (string)$admin->getAttribute('totp_secret') : '';

        return substr(hash('sha256', $secret), 0, 32);
    }

    private function challengeSigningKey(): string
    {
        $rawKey = trim((string)getenv('API_SESSION_HMAC_KEY'));
        if ($rawKey === '') {
            $rawKey = trim((string)getenv('COOKIE_VALIDATION_KEY'));
        }
        if ($rawKey === '' && Yii::$app !== null && Yii::$app->has('request') && Yii::$app->request instanceof Request) {
            $rawKey = trim((string)Yii::$app->request->cookieValidationKey);
        }
        if ($rawKey === '') {
            throw new RuntimeException('Ключ подписи 2FA не настроен.');
        }

        return hash('sha256', 'kiberone-2fa-challenge:' . $rawKey, true);
    }

    private function isChallengeNonceUsed(string $nonce): bool
    {
        return RateLimitBucket::findOne($this->challengeNonceKey($nonce)) !== null;
    }

    private function consumeChallengeNonce(string $nonce): bool
    {
        $now = time();
        $date = date('Y-m-d H:i:s', $now);
        // A consumed nonce is unique across PHP processes and survives process restarts.
        $inserted = Yii::$app->db->createCommand()->upsert(RateLimitBucket::tableName(), [
            'bucket_key' => $this->challengeNonceKey($nonce),
            'bucket_name' => 'auth.2fa_nonce',
            'window_started_at' => $date,
            'expires_at' => date('Y-m-d H:i:s', $now + self::TWO_FACTOR_CHALLENGE_TTL + 60),
            'hits' => 1,
            'version' => 1,
            'created_at' => $date,
            'updated_at' => $date,
        ], false)->execute();
        return $inserted === 1;
    }

    private function challengeNonceKey(string $nonce): string
    {
        return hash('sha256', 'auth:2fa:nonce:' . $nonce);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $padded = strtr($data, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }

    private function authenticateByType(string $email, string $password, string $accountType): ?array
    {
        $resolvers = [
            PrincipalResolver::ACTOR_STAFF => fn (): ?array => $this->authenticateStaff($email, $password),
            PrincipalResolver::ACTOR_STUDENT => fn (): ?array => $this->authenticateStudent($email, $password),
            PrincipalResolver::ACTOR_PARENT => fn (): ?array => $this->authenticateParent($email, $password),
        ];

        $order = $accountType === 'auto'
            ? array_keys($resolvers)
            : [$accountType];

        foreach ($order as $type) {
            if (isset($resolvers[$type])) {
                $principal = $resolvers[$type]();
                if ($principal !== null) {
                    return $principal;
                }
            }
        }

        return null;
    }

    private function authenticateStaff(string $email, string $password): ?array
    {
        /** @var Admins|null $admin */
        $admin = $this->findByNormalizedEmail(Admins::class, $email);
        if (!$admin || !Yii::$app->security->validatePassword($password, $admin->password)) {
            return null;
        }

        $admin->last_visit = date('Y-m-d H:i:s');
        $admin->save(false, ['last_visit']);

        return [PrincipalResolver::ACTOR_STAFF, $admin];
    }

    private function authenticateStudent(string $email, string $password): ?array
    {
        /** @var Users|null $student */
        $student = $this->findByNormalizedEmail(Users::class, $email);
        if (!$student || !Yii::$app->security->validatePassword($password, $student->password)) {
            return null;
        }

        $student->last_visit = date('Y-m-d H:i:s');
        $student->save(false, ['last_visit']);

        return [PrincipalResolver::ACTOR_STUDENT, $student];
    }

    private function authenticateParent(string $email, string $password): ?array
    {
        /** @var Parents|null $parent */
        $parent = $this->findByNormalizedEmail(Parents::class, $email);
        if (!$parent || !$this->isParentLoginAllowed($parent) || !$parent->validatePassword($password)) {
            return null;
        }

        return [PrincipalResolver::ACTOR_PARENT, $parent];
    }

    /**
     * @param class-string<ActiveRecord> $modelClass
     */
    private function findByNormalizedEmail(string $modelClass, string $email): ?ActiveRecord
    {
        $dummy = new $modelClass();
        if ($dummy->hasAttribute('email_normalized')) {
            return $modelClass::find()->where(['email_normalized' => $email])->one();
        }

        return $modelClass::find()->where('LOWER(email) = :email', [':email' => $email])->one();
    }

    public static function loginRateLimitScope(string $email, ?string $ipAddress): string
    {
        $ip = trim((string)$ipAddress);
        return implode(':', [mb_strtolower(trim($email), 'UTF-8'), $ip]);
    }

    public static function loginRateLimitEmailScope(string $email): string
    {
        return 'email:' . mb_strtolower(trim($email), 'UTF-8');
    }

    public static function loginEmailRateLimitMaxAttempts(): int
    {
        return max(1, (int)(getenv('AUTH_LOGIN_EMAIL_RATE_LIMIT_ATTEMPTS') ?: self::LOGIN_EMAIL_RATE_LIMIT_MAX_ATTEMPTS));
    }

    public static function loginRateLimitMaxAttempts(): int
    {
        return max(1, (int)(getenv('AUTH_LOGIN_RATE_LIMIT_ATTEMPTS') ?: self::LOGIN_RATE_LIMIT_MAX_ATTEMPTS));
    }

    public static function loginRateLimitWindowSeconds(): int
    {
        return max(1, (int)(getenv('AUTH_LOGIN_RATE_LIMIT_WINDOW_SECONDS') ?: self::LOGIN_RATE_LIMIT_WINDOW_SECONDS));
    }

    private function isParentLoginAllowed(Parents $parent): bool
    {
        $status = mb_strtolower(trim((string)$parent->status), 'UTF-8');

        return $status === self::PARENT_LOGIN_ALLOWED_STATUS;
    }

    private function notifyNewDeviceLogin(string $actorType, ActiveRecord $actor, ApiSession $session): void
    {
        if (!$this->isNewSessionFingerprint($actorType, (int)$actor->getAttribute('id'), $session)) {
            return;
        }

        $email = trim((string)($actor->email ?? ''));
        $emailed = false;
        if ($email !== '') {
            $emailed = EmailService::sendSecurityAlertDeferred(
                $email,
                'Зафиксирован вход в аккаунт KiberOne с нового устройства или браузера.',
                [
                    'name' => $this->actorName($actor),
                    'actionUrl' => $this->panelUrl(),
                ]
            );
        }

        (new SecurityEventService())->record('auth.login.new_device', 'success', [
            'account_type' => $actorType,
            'api_session_id' => (int)$session->id,
            'emailed' => $emailed,
        ], $email !== '' ? $email : null);
    }

    private function isNewSessionFingerprint(string $actorType, int $actorId, ApiSession $session): bool
    {
        $userAgentHash = $session->user_agent_hash;
        $ipHash = $session->ip_hash;
        if (!$userAgentHash && !$ipHash) {
            return false;
        }

        $query = ApiSession::findActiveForActor($actorType, $actorId)
            ->andWhere(['<>', 'id', (int)$session->id]);

        if ($userAgentHash) {
            return !(clone $query)->andWhere(['user_agent_hash' => $userAgentHash])->exists();
        }

        return !(clone $query)->andWhere(['ip_hash' => $ipHash])->exists();
    }

    private function actorName(ActiveRecord $actor): ?string
    {
        $name = trim((string)($actor->first_name ?? '') . ' ' . (string)($actor->last_name ?? ''));

        return $name !== '' ? $name : null;
    }

    private function panelUrl(): string
    {
        $frontendUrl = getenv('FRONTEND_BASE_URL') ?: (Yii::$app->params['frontendUrl'] ?? 'https://journal-kiber-one.ru');

        return rtrim((string)$frontendUrl, '/');
    }
}
