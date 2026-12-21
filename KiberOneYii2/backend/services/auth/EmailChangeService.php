<?php

namespace backend\services\auth;

use app\models\Admins;
use app\models\EmailChangeChallenge;
use app\models\Parents;
use app\models\Users;
use backend\components\audit\AuditRedactor;
use backend\components\auth\PrincipalResolver;
use backend\components\EmailService;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\security\RateLimitService;
use RuntimeException;
use Yii;
use yii\db\ActiveRecord;

final class EmailChangeService
{
    private const TTL_SECONDS = 600;
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const ATTEMPTS = 5;

    public function request(string $actorType, int $actorId, string $newEmail): array
    {
        $this->assertTable();
        $newEmail = $this->normalizeEmail($newEmail);
        $actor = $this->resolveActor($actorType, $actorId);
        if (!$actor instanceof ActiveRecord) {
            return $this->result(false, 'actor_not_found', 'Учетная запись не найдена.', 404);
        }
        if (PasswordService::isPlaceholderEmail($newEmail)) {
            return $this->result(
                false,
                'invalid_email',
                'Укажите реальный email (адреса-заглушки недопустимы).',
                422
            );
        }
        $currentEmail = $this->normalizeEmail((string)$actor->getAttribute('email'));
        if ($newEmail === $currentEmail) {
            return $this->result(false, 'email_unchanged', 'Новый email совпадает с текущим.', 422);
        }

        if ($this->emailExists($newEmail, $actorType, $actorId)) {
            return $this->result(false, 'email_taken', 'Email уже используется.', 422);
        }

        if (!(new RateLimitService())->hit(
            'auth.email_change.request',
            $actorType . ':' . $actorId . ':' . (string)(Yii::$app->request->userIP ?? ''),
            5,
            900
        )) {
            (new SecurityEventService())->record('auth.email_change.request', 'failure', ['reason' => 'rate_limited'], $newEmail);
            return $this->result(false, 'rate_limited', 'Слишком много запросов. Попробуйте позже.', 429);
        }

        $now = time();
        $active = $this->findLatestActive($actorType, $actorId, $newEmail);
        if ($active instanceof EmailChangeChallenge && $active->resend_after && strtotime((string)$active->resend_after) > $now) {
            return $this->result(false, 'resend_cooldown', 'Код уже отправлен. Попробуйте позже.', 429);
        }

        $code = (string)random_int(100000, 999999);
        $createdAt = $this->formatTime($now);

        EmailChangeChallenge::updateAll(
            ['revoked_at' => $createdAt, 'updated_at' => $createdAt],
            [
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'consumed_at' => null,
                'revoked_at' => null,
            ]
        );

        $challenge = new EmailChangeChallenge();
        $challenge->actor_type = $actorType;
        $challenge->actor_id = $actorId;
        $challenge->new_email_normalized = $newEmail;
        $challenge->code_hash = $this->codeHash($actorType, $actorId, $newEmail, $code);
        $challenge->expires_at = $this->formatTime($now + self::TTL_SECONDS);
        $challenge->consumed_at = null;
        $challenge->revoked_at = null;
        $challenge->attempts_left = self::ATTEMPTS;
        $challenge->resend_after = $this->formatTime($now + self::RESEND_COOLDOWN_SECONDS);
        $challenge->created_at = $createdAt;
        $challenge->updated_at = $createdAt;
        $challenge->requested_ip_hash = AuditRedactor::hmac(Yii::$app->request->userIP ?? null);
        $challenge->active_actor_key = $actorType . ':' . $actorId;

        if (!$challenge->save(false)) {
            throw new RuntimeException('Не удалось создать запрос на смену email.');
        }

        try {
            $sent = EmailService::sendHtmlEmail(
                $newEmail,
                'Подтверждение смены email',
                'change-email-html',
                ['code' => $code]
            );
        } catch (\Throwable $exception) {
            Yii::warning([
                'event' => 'email_change_delivery_failed',
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'error' => $exception->getMessage(),
            ], __METHOD__);
            $sent = false;
        }

        if (!$sent) {
            $this->revokeChallengeAfterDeliveryFailure($challenge);
            Yii::warning([
                'event' => 'email_change_delivery_failed',
                'actor_type' => $actorType,
                'actor_id' => $actorId,
            ], __METHOD__);
            (new SecurityEventService())->record('auth.email_change.request', 'failure', ['reason' => 'delivery_failed'], $newEmail);
            return $this->result(false, 'email_delivery_failed', 'Не удалось отправить код подтверждения.', 502);
        }

        (new AuditService())->record('auth.email_change.request', 'success', [
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'subject_type' => 'email_change_challenge',
            'subject_id' => $challenge->id,
            'metadata' => ['email_hash' => AuditRedactor::hmac($newEmail)],
            'required' => true,
        ]);
        (new SecurityEventService())->record('auth.email_change.request', 'success', [], $newEmail, true);

        return $this->result(true, 'email_change_requested', 'Код подтверждения отправлен.', 200);
    }

    public function confirm(string $actorType, int $actorId, string $newEmail, string $code): array
    {
        $this->assertTable();
        $newEmail = $this->normalizeEmail($newEmail);
        $actor = $this->resolveActor($actorType, $actorId);
        if (!$actor instanceof ActiveRecord) {
            return $this->result(false, 'actor_not_found', 'Учетная запись не найдена.', 404);
        }
        if (PasswordService::isPlaceholderEmail($newEmail)) {
            return $this->result(
                false,
                'invalid_email',
                'Укажите реальный email (адреса-заглушки недопустимы).',
                422
            );
        }
        $previousEmail = $this->normalizeEmail((string)$actor->getAttribute('email'));

        $challenge = $this->findLatestActive($actorType, $actorId, $newEmail);
        if (!$challenge instanceof EmailChangeChallenge) {
            return $this->result(false, 'challenge_not_found', 'Код подтверждения недействителен или истёк.', 400);
        }

        $expectedHash = $this->codeHash($actorType, $actorId, $newEmail, $code);
        if (!hash_equals((string)$challenge->code_hash, $expectedHash)) {
            $this->recordFailedAttempt($challenge, $newEmail);
            return $this->result(false, 'invalid_code', 'Неверный код подтверждения.', 400);
        }

        if ($this->emailExists($newEmail, $actorType, $actorId)) {
            return $this->result(false, 'email_taken', 'Email уже используется.', 422);
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $now = $this->formatTime();
            $actor->setAttribute('email', $newEmail);
            $columns = ['email'];
            if ($actor->hasAttribute('email_normalized')) {
                $actor->setAttribute('email_normalized', $newEmail);
                $columns[] = 'email_normalized';
            }
            if ($actor->hasAttribute('updated_at')) {
                $actor->setAttribute('updated_at', $now);
                $columns[] = 'updated_at';
            }
            if (!$actor->save(false, $columns)) {
                $transaction->rollBack();
                return $this->result(false, 'email_save_failed', 'Не удалось сохранить новый email.', 500);
            }

            $challenge->consumed_at = $now;
            $challenge->updated_at = $now;
            if (!$challenge->save(false, ['consumed_at', 'updated_at'])) {
                $transaction->rollBack();
                return $this->result(false, 'challenge_save_failed', 'Не удалось завершить подтверждение email.', 500);
            }

            (new AuditService())->record('auth.email_change.confirm', 'success', [
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'subject_type' => 'email_change_challenge',
                'subject_id' => $challenge->id,
                'changes' => ['email' => '[changed]'],
                'required' => true,
            ]);
            (new SecurityEventService())->record('auth.email_change.confirm', 'success', [], $newEmail, true);

            $transaction->commit();
            if (
                $previousEmail !== ''
                && !PasswordService::isPlaceholderEmail($previousEmail)
                && $previousEmail !== $newEmail
            ) {
                try {
                    EmailService::sendSecurityAlert($previousEmail, 'Email аккаунта KiberOne был изменён.');
                } catch (\Throwable $exception) {
                    Yii::warning(['event' => 'email_change_security_alert_failed'], __METHOD__);
                }
            }
            return $this->result(true, 'email_changed', 'Email успешно изменён.', 200);
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }
    }

    private function revokeChallengeAfterDeliveryFailure(EmailChangeChallenge $challenge): void
    {
        $now = $this->formatTime();
        $challenge->revoked_at = $now;
        $challenge->updated_at = $now;
        $challenge->save(false, ['revoked_at', 'updated_at']);
    }

    private function recordFailedAttempt(EmailChangeChallenge $challenge, string $newEmail): void
    {
        $challenge->attempts_left = max(0, (int)$challenge->attempts_left - 1);
        $challenge->updated_at = $this->formatTime();
        $columns = ['attempts_left', 'updated_at'];
        if ((int)$challenge->attempts_left <= 0) {
            $challenge->revoked_at = $challenge->updated_at;
            $columns[] = 'revoked_at';
        }
        $challenge->save(false, $columns);

        (new SecurityEventService())->record(
            'auth.email_change.confirm',
            'failure',
            ['reason' => 'invalid_code', 'attempts_left' => (int)$challenge->attempts_left],
            $newEmail
        );
    }

    private function findLatestActive(string $actorType, int $actorId, string $newEmail): ?EmailChangeChallenge
    {
        /** @var EmailChangeChallenge|null $challenge */
        $challenge = EmailChangeChallenge::find()
            ->where([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'new_email_normalized' => $newEmail,
                'consumed_at' => null,
                'revoked_at' => null,
            ])
            ->andWhere(['>', 'expires_at', $this->formatTime()])
            ->orderBy(['id' => SORT_DESC])
            ->one();

        return $challenge;
    }

    private function emailExists(string $email, string $exceptActorType, int $exceptActorId): bool
    {
        $models = [
            PrincipalResolver::ACTOR_STAFF => Admins::class,
            PrincipalResolver::ACTOR_STUDENT => Users::class,
            PrincipalResolver::ACTOR_PARENT => Parents::class,
        ];

        foreach ($models as $actorType => $modelClass) {
            $dummy = new $modelClass();
            if ($dummy->hasAttribute('email_normalized')) {
                $query = $modelClass::find()->where(['email_normalized' => $email]);
            } else {
                $query = $modelClass::find()->where('LOWER(email) = :email', [':email' => $email]);
            }

            if ($actorType === $exceptActorType) {
                $query->andWhere(['<>', 'id', $exceptActorId]);
            }
            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    private function resolveActor(string $actorType, int $actorId): \app\models\Admins|\app\models\Users|\app\models\Parents|null
    {
        return (new PrincipalResolver())->resolveActor($actorType, $actorId);
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    private function codeHash(string $actorType, int $actorId, string $newEmail, string $code): string
    {
        $key = (string)(getenv('EMAIL_CHANGE_HMAC_KEY') ?: getenv('AUDIT_HMAC_KEY') ?: getenv('COOKIE_VALIDATION_KEY'));
        if ($key === '') {
            throw new RuntimeException('EMAIL_CHANGE_HMAC_KEY не настроен.');
        }

        return hash_hmac('sha256', $actorType . '|' . $actorId . '|' . $newEmail . '|' . $code, $key);
    }

    private function assertTable(): void
    {
        if (Yii::$app->db->getTableSchema('{{%email_change_challenge}}', true) === null) {
            throw new RuntimeException('Таблица запросов смены email не обновлена миграциями.');
        }
    }

    private function formatTime(?int $timestamp = null): string
    {
        return date('Y-m-d H:i:s', $timestamp ?? time());
    }

    private function result(bool $success, string $code, string $message, int $status): array
    {
        return [
            'success' => $success,
            'code' => $code,
            'message' => $message,
            'status' => $status,
        ];
    }
}
