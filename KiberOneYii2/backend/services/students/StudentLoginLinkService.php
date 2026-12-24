<?php

namespace backend\services\students;

use app\models\Admins;
use app\models\ApiSession;
use app\models\StudentLoginLink;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\serializers\AccountSerializer;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\auth\SessionService;
use backend\services\security\RateLimitService;
use Yii;

final class StudentLoginLinkService
{
    private const DEFAULT_TTL_SECONDS = 10800;
    private const MAX_TTL_SECONDS = 10800;

    /**
     * @param int|Users $student
     * @return array<string, mixed>
     */
    public function createForStudent(Admins $actor, $student): array
    {
        if (!$actor->isSuperAdmin()) {
            return $this->failure('forbidden', 'Ссылку входа может создать только суперадмин.', 403);
        }

        if (!$student instanceof Users) {
            $student = Users::findOne((int)$student);
        }
        if (!$student instanceof Users) {
            return $this->failure('not_found', 'Ученик не найден.', 404);
        }

        $now = time();
        $ttl = $this->ttlSeconds();
        $token = bin2hex(random_bytes(32));

        $link = new StudentLoginLink();
        $link->student_id = (int)$student->id;
        $link->token_hash = hash('sha256', $token);
        $link->created_by = (int)$actor->id;
        $link->created_at = date('Y-m-d H:i:s', $now);
        $link->expires_at = date('Y-m-d H:i:s', $now + $ttl);

        $transaction = Yii::$app->db->beginTransaction();
        try {
            StudentLoginLink::updateAll(
                ['revoked_at' => date('Y-m-d H:i:s', $now)],
                [
                    'and',
                    ['student_id' => (int)$student->id, 'used_at' => null, 'revoked_at' => null],
                    ['>', 'expires_at', date('Y-m-d H:i:s', $now)],
                ]
            );
            if (!$link->save()) {
                throw new \RuntimeException('Не удалось сохранить ссылку входа.');
            }
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error(['event' => 'student_login_link_create_failed', 'error' => $exception->getMessage()], __METHOD__);

            return $this->failure('server_error', 'Не удалось создать ссылку входа. Попробуйте позже.', 500);
        }

        $frontendUrl = rtrim((string)(Yii::$app->params['frontendUrl'] ?? getenv('FRONTEND_BASE_URL') ?: ''), '/');
        if ($frontendUrl === '') {
            $frontendUrl = 'https://journal-kiber-one.ru';
        }
        $url = $frontendUrl . '/login-link?token=' . rawurlencode($token);

        try {
            (new AuditService())->record('student.login_link.generate', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STAFF,
                'actor_id' => (int)$actor->id,
                'subject_type' => 'student',
                'subject_id' => (int)$student->id,
                'metadata' => [
                    'link_id' => (int)$link->id,
                    'expires_at' => $link->expires_at,
                    'login_method' => 'student_link',
                ],
            ]);
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'student_login_link_audit_failed'], __METHOD__);
        }

        return [
            'success' => true,
            'id' => (int)$link->id,
            'student_id' => (int)$student->id,
            'url' => $url,
            'expires_at' => $link->expires_at,
            'expires_in' => $ttl,
        ];
    }

    /**
     * @param array<string, mixed> $deviceSnapshot
     * @return array<string, mixed>
     */
    public function loginByToken(
        string $plainToken,
        ?string $userAgent = null,
        ?string $ipAddress = null,
        array $deviceSnapshot = []
    ): array {
        $plainToken = strtolower(trim($plainToken));
        if (!preg_match('/^[a-f0-9]{64}$/', $plainToken)) {
            return $this->failure('invalid_login_link', 'Ссылка для входа недействительна.', 401);
        }

        $ipScope = 'ip:' . ($ipAddress !== null && $ipAddress !== '' ? $ipAddress : 'unknown');
        try {
            $limit = (new RateLimitService())->attempt('student_login_link', $ipScope, 30, 900);
            if (empty($limit['allowed'])) {
                return $this->failure('rate_limited', 'Слишком много попыток входа по ссылке. Попробуйте позже.', 429);
            }
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'student_login_link_rate_limit_unavailable'], __METHOD__);
            // Fail-closed: при недоступном лимитере отказываем, а не снимаем ограничение.
            return $this->failure('rate_limit_unavailable', 'Вход по ссылке временно недоступен. Попробуйте позже.', 503);
        }

        $tokenHash = hash('sha256', $plainToken);
        $now = time();
        $transaction = Yii::$app->db->beginTransaction();

        try {
            /** @var StudentLoginLink|null $link */
            $link = StudentLoginLink::find()->where(['token_hash' => $tokenHash])->one();
            if (!$link instanceof StudentLoginLink || $link->revoked_at !== null) {
                $transaction->rollBack();
                return $this->failWithEvent('invalid_login_link', 'Ссылка для входа недействительна.', 401, 'not_found');
            }
            if ($link->used_at !== null) {
                $transaction->rollBack();
                return $this->failWithEvent('login_link_used', 'Ссылка уже использована. Попросите администратора создать новую.', 409, 'already_used');
            }
            if (strtotime((string)$link->expires_at) <= $now) {
                $transaction->rollBack();
                return $this->failWithEvent('login_link_expired', 'Срок действия ссылки истёк. Попросите администратора создать новую.', 401, 'expired');
            }

            /** @var Users|null $student */
            $student = Users::findOne((int)$link->student_id);
            if (!$student instanceof Users) {
                $transaction->rollBack();
                return $this->failWithEvent('invalid_login_link', 'Ученик по ссылке не найден.', 401, 'student_missing');
            }

            $updated = StudentLoginLink::updateAll(
                [
                    'used_at' => date('Y-m-d H:i:s', $now),
                    'used_ip' => $ipAddress !== null && filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : null,
                    'used_user_agent' => mb_substr(trim((string)$userAgent), 0, 255) ?: null,
                ],
                ['id' => (int)$link->id, 'used_at' => null, 'revoked_at' => null]
            );
            if ((int)$updated !== 1) {
                $transaction->rollBack();
                return $this->failWithEvent('login_link_used', 'Ссылка уже использована. Попросите администратора создать новую.', 409, 'race_used');
            }

            $sessionData = (new SessionService())->create(
                PrincipalResolver::ACTOR_STUDENT,
                (int)$student->id,
                $userAgent,
                $ipAddress,
                $deviceSnapshot,
                ['login_method' => 'student_link']
            );
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            Yii::error(['event' => 'student_login_link_login_failed', 'error' => $exception->getMessage()], __METHOD__);

            return $this->failure('auth_unavailable', 'Не удалось войти по ссылке. Попробуйте позже.', 503);
        }

        $session = $sessionData['session'];
        try {
            (new AuditService())->record('auth.login.success', 'success', [
                'actor_type' => PrincipalResolver::ACTOR_STUDENT,
                'actor_id' => (int)$student->id,
                'subject_type' => 'api_session',
                'subject_id' => (int)$session->id,
                'metadata' => [
                    'account_type' => 'student',
                    'login_method' => 'student_link',
                    'login_link_id' => (int)$link->id,
                ],
            ]);
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'student_login_link_audit_failed'], __METHOD__);
        }

        return [
            'success' => true,
            'data' => [
                'token_type' => 'Bearer',
                'token' => (string)$sessionData['plainToken'],
                'expires_at' => (string)$session->expires_at,
                'account' => AccountSerializer::serialize(PrincipalResolver::ACTOR_STUDENT, $student, true),
            ],
        ];
    }

    public function isLinkSessionId(?int $sessionId): bool
    {
        if ($sessionId === null || $sessionId <= 0) {
            return false;
        }

        try {
            /** @var ApiSession|null $session */
            $session = ApiSession::findOne($sessionId);
        } catch (\Throwable $exception) {
            return false;
        }
        if (!$session instanceof ApiSession || $session->actor_type !== PrincipalResolver::ACTOR_STUDENT) {
            return false;
        }

        $metadata = json_decode((string)$session->device_snapshot_json, true);

        return is_array($metadata) && ($metadata['login_method'] ?? null) === 'student_link';
    }

    private function ttlSeconds(): int
    {
        $configured = (int)(getenv('KIBERONE_STUDENT_LOGIN_LINK_TTL_SECONDS') ?: 0);
        if ($configured <= 0) {
            return self::DEFAULT_TTL_SECONDS;
        }

        return min($configured, self::MAX_TTL_SECONDS);
    }

    /**
     * @return array<string, mixed>
     */
    private function failWithEvent(string $code, string $message, int $status, string $reason): array
    {
        try {
            (new SecurityEventService())->record(
                'auth.login.link_failed',
                'failure',
                ['reason' => $reason]
            );
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'student_login_link_security_event_failed'], __METHOD__);
        }

        return $this->failure($code, $message, $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $code, string $message, int $status): array
    {
        return [
            'success' => false,
            'code' => $code,
            'message' => $message,
            'status' => $status,
        ];
    }
}
