<?php

namespace backend\services\auth;

use app\models\Admins;
use app\models\Parents;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\components\EmailService;
use backend\services\audit\SecurityEventService;
use backend\services\security\RateLimitService;
use Yii;

final class PasswordResetService
{
    private const PUBLIC_MESSAGE = 'Если аккаунт найден, ссылка для сброса будет отправлена на почту';
    // Даммовый bcrypt-хэш: ветка «аккаунт не найден» тратит сопоставимое время,
    // чтобы ответ не выдавал наличие учётки по таймингу.
    private const ENUMERATION_DUMMY_HASH = '$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy';

    public function requestByEmail(string $email, string $accountType = 'auto'): array
    {
        $email = $this->normalizeEmail($email);
        if (!(new RateLimitService())->hit(
            'auth.password_reset.request',
            $email . ':' . (string)(Yii::$app->request->userIP ?? ''),
            5,
            900
        )) {
            (new SecurityEventService())->record('auth.password_reset.request', 'failure', ['reason' => 'rate_limited'], $email);
            return ['success' => true, 'message' => self::PUBLIC_MESSAGE, 'sent' => false];
        }

        $principal = $this->findActor($email, $accountType);

        if ($principal === null) {
            password_verify('timing-equalization-dummy', self::ENUMERATION_DUMMY_HASH);
            (new SecurityEventService())->record('auth.password_reset.request', 'success', ['account' => 'not_found'], $email);
            return ['success' => true, 'message' => self::PUBLIC_MESSAGE, 'sent' => false];
        }

        [$actorType, $actor] = $principal;
        $tokenService = new PasswordResetTokenService();
        $token = $tokenService->request($actorType, (int)$actor->id);
        $link = $this->buildResetLink($token, $actorType);

        $passwordService = new PasswordService();
        try {
            $sent = EmailService::sendPasswordResetLink(
                $email,
                $link,
                $passwordService->actorName($actor),
                $actorType
            );
        } catch (\Throwable $exception) {
            $sent = false;
            Yii::warning([
                'event' => 'password_reset_email_exception',
                'actor_type' => $actorType,
                'actor_id' => (int)$actor->id,
            ], __METHOD__);
        }

        if (!$sent) {
            $tokenService->revokeToken($token);
            Yii::warning([
                'event' => 'password_reset_email_failed',
                'actor_type' => $actorType,
                'actor_id' => (int)$actor->id,
            ], __METHOD__);
            (new SecurityEventService())->record('auth.password_reset.request', 'failure', ['reason' => 'delivery_failed'], $email);
        } else {
            (new SecurityEventService())->record('auth.password_reset.request', 'success', [], $email, true);
        }

        return ['success' => true, 'message' => self::PUBLIC_MESSAGE, 'sent' => $sent];
    }

    public function confirm(string $token, string $newPassword): bool
    {
        if (!(new RateLimitService())->hit(
            'auth.password_reset.confirm',
            (string)(Yii::$app->request->userIP ?? ''),
            10,
            600
        )) {
            (new SecurityEventService())->record('auth.password_reset.confirm', 'failure', ['reason' => 'rate_limited']);
            return false;
        }

        return (new PasswordResetTokenService())->consume($token, $newPassword);
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    /**
     * @return array{0:string,1:object}|null
     */
    private function findActor(string $email, string $accountType): ?array
    {
        $lookups = [
            PrincipalResolver::ACTOR_STAFF => static function() use ($email): ?\app\models\Admins {
                $dummy = new Admins();
                if ($dummy->hasAttribute('email_normalized')) {
                    return Admins::find()->where(['email_normalized' => $email])->one();
                }
                return Admins::find()->where('LOWER(email) = :email', [':email' => $email])->one();
            },
            PrincipalResolver::ACTOR_STUDENT => static function() use ($email): ?\app\models\Users {
                $dummy = new Users();
                if ($dummy->hasAttribute('email_normalized')) {
                    return Users::find()->where(['email_normalized' => $email])->one();
                }
                return Users::find()->where('LOWER(email) = :email', [':email' => $email])->one();
            },
            PrincipalResolver::ACTOR_PARENT => static function() use ($email): ?\app\models\Parents {
                $dummy = new Parents();
                if ($dummy->hasAttribute('email_normalized')) {
                    return Parents::find()->where(['email_normalized' => $email])->one();
                }
                return Parents::find()->where('LOWER(email) = :email', [':email' => $email])->one();
            },
        ];

        if (isset($lookups[$accountType])) {
            $actor = $lookups[$accountType]();
            return $actor ? [$accountType, $actor] : null;
        }

        if ($accountType !== 'auto') {
            $accountType = 'auto';
        }

        foreach ($lookups as $type => $lookup) {
            $actor = $lookup();
            if ($actor) {
                return [$type, $actor];
            }
        }

        return null;
    }

    private function buildResetLink(string $token, string $actorType): string
    {
        $frontendBaseUrl = rtrim((string)(getenv('FRONTEND_BASE_URL') ?: 'http://kiberone.local'), '/');
        $baseUrl = rtrim((string)(getenv('PASSWORD_RESET_BASE_URL') ?: $frontendBaseUrl . '/restore-password'), '?&');

        return $baseUrl
            . (strpos($baseUrl, '?') === false ? '?' : '&')
            . http_build_query(['token' => $token, 'account_type' => $actorType]);
    }
}
