<?php

namespace backend\services\auth;

use app\models\PasswordResetToken;
use backend\components\audit\AuditRedactor;
use backend\components\auth\PrincipalResolver;
use backend\components\EmailService;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use RuntimeException;
use Yii;

final class PasswordResetTokenService
{
    private const TTL_SECONDS = 3600;

    public function request(string $actorType, int $actorId): string
    {
        $this->assertTable();

        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        PasswordResetToken::updateAll(
            ['revoked_at' => $now],
            ['actor_type' => $actorType, 'actor_id' => $actorId, 'consumed_at' => null, 'revoked_at' => null]
        );

        $reset = new PasswordResetToken();
        $reset->actor_type = $actorType;
        $reset->actor_id = $actorId;
        $reset->token_hash = hash('sha256', $token);
        $reset->expires_at = date('Y-m-d H:i:s', time() + self::TTL_SECONDS);
        $reset->consumed_at = null;
        $reset->revoked_at = null;
        $reset->created_at = $now;
        $reset->requested_ip_hash = AuditRedactor::hmac(Yii::$app->request->userIP ?? null);
        if ($reset->hasAttribute('requested_user_agent_hash')) {
            $reset->requested_user_agent_hash = AuditRedactor::hmac(Yii::$app->request->userAgent ?? null);
        }

        if (!$reset->save(false)) {
            throw new RuntimeException('Не удалось создать токен восстановления пароля.');
        }

        (new AuditService())->record('auth.password_reset.request', 'success', [
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'subject_type' => 'password_reset_token',
        ]);

        return $token;
    }

    public function revokeToken(string $token): bool
    {
        $this->assertTable();

        return (bool)PasswordResetToken::updateAll(
            ['revoked_at' => date('Y-m-d H:i:s')],
            ['token_hash' => hash('sha256', $token), 'consumed_at' => null, 'revoked_at' => null]
        );
    }

    public function consume(string $token, string $newPassword): bool
    {
        $this->assertTable();
        $hash = hash('sha256', $token);
        $reset = PasswordResetToken::find()
            ->where(['token_hash' => $hash, 'consumed_at' => null, 'revoked_at' => null])
            ->andWhere(['>', 'expires_at', date('Y-m-d H:i:s')])
            ->one();

        if (!$reset instanceof PasswordResetToken) {
            (new SecurityEventService())->record('auth.password_reset.confirm', 'failure', ['reason' => 'invalid_or_expired_token']);
            return false;
        }

        $actorType = (string)$reset->actor_type;
        $actorId = (int)$reset->actor_id;
        $actor = (new PrincipalResolver())->resolveActor($actorType, $actorId);
        if ($actor === null) {
            (new SecurityEventService())->record('auth.password_reset.confirm', 'failure', ['reason' => 'actor_not_found']);
            return false;
        }

        $passwordService = new PasswordService();
        $actorEmail = $passwordService->actorEmail($actor);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $reset->consumed_at = date('Y-m-d H:i:s');
            if (!$reset->save(false, ['consumed_at'])) {
                $transaction->rollBack();
                return false;
            }

            $passwordService->setActorPassword($actorType, $actor, $newPassword, false);
            (new SessionService())->revokeAll($actorType, $actorId);
            (new AuditService())->record('auth.password_reset.confirm', 'success', [
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'subject_type' => 'password_reset_token',
                'subject_id' => $reset->id,
                'required' => true,
            ]);
            (new SecurityEventService())->record('auth.password_reset.confirm', 'success', [], null, true);

            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }

        if ($actorEmail !== '') {
            try {
                EmailService::sendSecurityAlert($actorEmail, 'Пароль аккаунта KiberOne был изменен через восстановление доступа.');
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'password_reset_security_alert_failed'], __METHOD__);
            }
        }

        return true;
    }

    private function assertTable(): void
    {
        if (Yii::$app->db->getTableSchema('{{%password_reset_token}}', true) === null) {
            throw new RuntimeException('Таблица токенов восстановления пароля не обновлена миграциями.');
        }
    }
}
