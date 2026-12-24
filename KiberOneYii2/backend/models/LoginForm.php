<?php

namespace app\models;

use backend\services\audit\SecurityEventService;
use backend\services\auth\AuthService;
use backend\services\auth\TwoFactorService;
use backend\services\security\RateLimitService;
use Yii;
use yii\base\Model;

class LoginForm extends Model
{
    public const SCENARIO_TWO_FACTOR = 'two-factor';
    public const CHALLENGE_SESSION_KEY = 'admin-web-login-challenge';
    private const CHALLENGE_TTL = 300;

    public $email;
    public $password;
    public $twoFactorCode = '';
    public $challengeId = '';

    /** @var Admins|false|null */
    private $_user = false;

    public function rules(): array
    {
        return [
            ['email', 'string', 'max' => 190, 'on' => self::SCENARIO_DEFAULT],
            ['email', 'trim', 'on' => self::SCENARIO_DEFAULT],
            ['email', 'required', 'message' => 'Введите электронную почту.', 'on' => self::SCENARIO_DEFAULT],
            ['password', 'required', 'message' => 'Введите пароль.', 'on' => self::SCENARIO_DEFAULT],
            ['password', 'string', 'max' => 4096, 'on' => self::SCENARIO_DEFAULT],
            ['password', 'validatePassword', 'on' => self::SCENARIO_DEFAULT],
            ['challengeId', 'match', 'pattern' => '/\A[a-f0-9]{32}\z/', 'on' => self::SCENARIO_TWO_FACTOR],
            [['challengeId', 'twoFactorCode'], 'required', 'message' => 'Введите код подтверждения.', 'on' => self::SCENARIO_TWO_FACTOR],
            ['twoFactorCode', 'string', 'max' => 128, 'on' => self::SCENARIO_TWO_FACTOR],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'email' => 'Электронная почта',
            'password' => 'Пароль',
        ];
    }

    public function validatePassword(): void
    {
        if ($this->hasErrors() || !$this->allowAttempt('password')) {
            return;
        }

        $user = $this->getUser();
        $reason = null;
        if (!$user) {
            $reason = 'staff_not_found';
        } elseif (!Yii::$app->security->validatePassword($this->password, $user->password)) {
            $reason = 'staff_bad_password';
        } elseif (!$user->isAdmin()) {
            $reason = 'staff_not_admin';
        }
        if ($reason !== null) {
            (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => $reason], $this->email);
            Yii::warning(['event' => 'staff_login_failed', 'reason' => $reason], __METHOD__);
            $this->addError('password', 'Неверный email или пароль.');
        } elseif ((int)$user->getAttribute('must_change') === 1) {
            $this->addError('password', 'Смените временный пароль в личном кабинете.');
        }
    }

    public function login(): bool
    {
        if ($this->scenario === self::SCENARIO_TWO_FACTOR) {
            return $this->completeTwoFactor();
        }

        $this->cancelTwoFactor();
        if (!$this->validate()) {
            return false;
        }

        $user = $this->getUser();
        if (!$user || !$user->isAdmin()) {
            return false;
        }
        if ((new TwoFactorService())->isEnabled($user)) {
            // The challenge remains in the server session, with no password retained.
            Yii::$app->session->regenerateID(true);
            Yii::$app->session->set(self::CHALLENGE_SESSION_KEY, [
                'id' => bin2hex(random_bytes(16)),
                'adminId' => (int)$user->id,
                'authKey' => $user->getAuthKey(),
                'expiresAt' => time() + self::CHALLENGE_TTL,
            ]);
            (new SecurityEventService())->record('auth.login.2fa_required', 'success', ['account_type' => 'staff'], $user->email);
            return false;
        }

        return $this->finishLogin($user);
    }

    public function cancelTwoFactor(): void
    {
        Yii::$app->session->remove(self::CHALLENGE_SESSION_KEY);
    }

    public function getPendingChallengeId(): ?string
    {
        return $this->pendingChallenge()['id'] ?? null;
    }

    private function pendingChallenge(): ?array
    {
        $challenge = Yii::$app->session->get(self::CHALLENGE_SESSION_KEY);
        if (!is_array($challenge) || ($challenge['expiresAt'] ?? 0) <= time()) {
            $this->cancelTwoFactor();
            return null;
        }

        $admin = Admins::findOne((int)($challenge['adminId'] ?? 0));
        if (!$admin || !$admin->isAdmin() || !(new TwoFactorService())->isEnabled($admin)
            || !$admin->validateAuthKey($challenge['authKey'] ?? null)) {
            $this->cancelTwoFactor();
            return null;
        }

        $challenge['admin'] = $admin;
        return $challenge;
    }

    private function completeTwoFactor(): bool
    {
        $challenge = $this->pendingChallenge();
        if ($challenge === null || !is_string($this->challengeId) || !hash_equals($challenge['id'], $this->challengeId)) {
            $this->addError('twoFactorCode', 'Попытка входа истекла. Введите почту и пароль заново.');
            $this->cancelTwoFactor();
            return false;
        }
        if (!$this->validate()) {
            return false;
        }

        /** @var Admins $admin */
        $admin = $challenge['admin'];
        $this->email = $admin->email;
        if (!$this->allowAttempt('twoFactorCode')) {
            return false;
        }

        $verification = (new TwoFactorService())->verifySecondFactor($admin, (string)$this->twoFactorCode);
        if (empty($verification['success'])) {
            (new SecurityEventService())->record('auth.login.2fa_failed', 'failure', ['account_type' => 'staff'], $admin->email);
            $this->addError('twoFactorCode', 'Неверный код подтверждения.');
            return false;
        }

        // Consume the challenge before establishing the authenticated session.
        $this->cancelTwoFactor();
        if (!$admin->refresh() || !$admin->validateAuthKey($challenge['authKey']) || !$admin->isAdmin()) {
            $this->addError('twoFactorCode', 'Данные аккаунта изменились. Войдите заново.');
            return false;
        }
        (new SecurityEventService())->record('auth.login.2fa_success', 'success', [
            'account_type' => 'staff',
            'method' => (string)($verification['method'] ?? 'totp'),
        ], $admin->email);

        return $this->finishLogin($admin);
    }

    private function allowAttempt(string $attribute): bool
    {
        $rateLimiter = new RateLimitService();
        $windowSeconds = AuthService::loginRateLimitWindowSeconds();
        if ($rateLimiter->hit(
            AuthService::LOGIN_RATE_LIMIT_BUCKET,
            $this->rateLimitScope(),
            AuthService::loginRateLimitMaxAttempts(),
            $windowSeconds
        ) && $rateLimiter->hit(
            AuthService::LOGIN_RATE_LIMIT_BUCKET,
            AuthService::loginRateLimitEmailScope((string)$this->email),
            AuthService::loginEmailRateLimitMaxAttempts(),
            $windowSeconds
        )) {
            return true;
        }

        $this->addError($attribute, 'Слишком много попыток входа. Попробуйте позже.');
        (new SecurityEventService())->record('auth.login.rate_limited', 'failure', ['account_type' => 'staff'], $this->email);
        return false;
    }

    private function finishLogin(Admins $user): bool
    {
        if (!Yii::$app->user->login($user, 1209600)) {
            return false;
        }

        $rateLimiter = new RateLimitService();
        $windowSeconds = AuthService::loginRateLimitWindowSeconds();
        $rateLimiter->reset(
            AuthService::LOGIN_RATE_LIMIT_BUCKET,
            $this->rateLimitScope(),
            $windowSeconds
        );
        $rateLimiter->reset(
            AuthService::LOGIN_RATE_LIMIT_BUCKET,
            AuthService::loginRateLimitEmailScope((string)$this->email),
            $windowSeconds
        );
        return true;
    }

    protected function getUser(): ?Admins
    {
        if ($this->_user === false) {
            $email = mb_strtolower(trim((string)$this->email), 'UTF-8');
            $this->_user = Admins::findOne(['email_normalized' => $email]);
        }
        return $this->_user;
    }

    private function rateLimitScope(): string
    {
        return AuthService::loginRateLimitScope((string)$this->email, Yii::$app->request->userIP);
    }
}
