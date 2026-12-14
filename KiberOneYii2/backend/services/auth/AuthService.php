<?php

namespace backend\services\auth;

use app\models\Admins;
use app\models\ApiSession;
use app\models\Parents;
use app\models\Users;
use backend\components\EmailService;
use backend\components\auth\PrincipalResolver;
use backend\serializers\AccountSerializer;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\security\RateLimitService;
use InvalidArgumentException;
use Yii;
use yii\db\ActiveRecord;
use yii\web\TooManyRequestsHttpException;

final class AuthService
{
    private const LOGIN_RATE_LIMIT_BUCKET = 'auth.login';
    private const LOGIN_RATE_LIMIT_MAX_ATTEMPTS = 10;
    private const LOGIN_RATE_LIMIT_WINDOW_SECONDS = 900;
    private const PARENT_LOGIN_ALLOWED_STATUS = 'active';

    private SessionService $sessionService;

    public function __construct(?SessionService $sessionService = null)
    {
        $this->sessionService = $sessionService ?: new SessionService();
    }

    public function login(
        string $email,
        string $password,
        string $accountType,
        ?string $userAgent = null,
        ?string $ipAddress = null,
        array $deviceSnapshot = []
    ): ?array {
        $email = mb_strtolower(trim($email));
        $accountType = $accountType ?: 'auto';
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
        $rateLimitScope = $this->loginRateLimitScope($accountType, $email, $ipAddress, $userAgent);
        $this->assertLoginRateLimit($rateLimiter, $accountType, $email, $rateLimitScope);
        $attemptsInWindow = $rateLimiter->currentHits(
            self::LOGIN_RATE_LIMIT_BUCKET,
            $rateLimitScope,
            $this->loginRateLimitWindowSeconds()
        );

        $principal = $this->authenticateByType($email, $password, $accountType);
        if ($principal === null) {
            (new SecurityEventService())->record('auth.login.failed', 'failure', [
                'account_type' => $accountType,
            ], $email);
            return null;
        }

        [$actorType, $actor] = $principal;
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

    private function authenticateByType(string $email, string $password, string $accountType): ?array
    {
        $resolvers = [
            PrincipalResolver::ACTOR_STAFF => fn (): ?array => $this->authenticateStaff($email, $password),
            PrincipalResolver::ACTOR_STUDENT => fn (): ?array => $this->authenticateStudent($email, $password),
            PrincipalResolver::ACTOR_PARENT => fn (): ?array => $this->authenticateParent($email, $password),
        ];

        $order = $accountType === 'auto'
            ? array_keys($resolvers)
            : array_values(array_unique([$accountType, ...array_keys($resolvers)]));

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

    private function assertLoginRateLimit(RateLimitService $rateLimiter, string $accountType, string $email, string $scope): void
    {
        if ($rateLimiter->hit(
            self::LOGIN_RATE_LIMIT_BUCKET,
            $scope,
            $this->loginRateLimitMaxAttempts(),
            $this->loginRateLimitWindowSeconds()
        )) {
            return;
        }

        (new SecurityEventService())->record('auth.login.rate_limited', 'failure', [
            'account_type' => $accountType,
        ], $email);

        throw new TooManyRequestsHttpException('Слишком много попыток входа. Попробуйте позже.');
    }

    private function loginRateLimitScope(string $accountType, string $email, ?string $ipAddress, ?string $userAgent): string
    {
        $ip = trim((string)$ipAddress);
        $uaHash = hash('sha256', mb_substr(trim((string)$userAgent), 0, 512, 'UTF-8'));

        return implode(':', [$accountType, $email, $ip, $uaHash]);
    }

    private function loginRateLimitMaxAttempts(): int
    {
        return max(1, (int)(getenv('AUTH_LOGIN_RATE_LIMIT_ATTEMPTS') ?: self::LOGIN_RATE_LIMIT_MAX_ATTEMPTS));
    }

    private function loginRateLimitWindowSeconds(): int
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
            try {
                $emailed = EmailService::sendSecurityAlert(
                    $email,
                    'Зафиксирован вход в аккаунт KiberOne с нового устройства или браузера.',
                    [
                        'name' => $this->actorName($actor),
                        'actionUrl' => $this->panelUrl(),
                    ]
                );
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'new_device_login_email_failed'], __METHOD__);
            }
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
