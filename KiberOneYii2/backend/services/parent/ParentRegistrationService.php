<?php

namespace backend\services\parent;

use app\models\AdminNotifications;
use app\models\ParentInvites;
use app\models\Parents;
use app\models\ParentStudent;
use app\models\Users;
use backend\components\validators\PasswordStrengthValidator;
use backend\services\audit\SecurityEventService;
use backend\services\security\RateLimitService;
use Exception;
use Throwable;
use Yii;

final class ParentRegistrationService
{
    private const DEFAULT_RELATION = 'опекун';

    private const FIND_CHILD_IP_MAX_ATTEMPTS = 12;
    private const FIND_CHILD_IP_WINDOW_SECONDS = 60;
    private const FIND_CHILD_QUERY_MAX_ATTEMPTS = 30;
    private const FIND_CHILD_QUERY_WINDOW_SECONDS = 60;

    private const REGISTER_IP_MAX_ATTEMPTS = 5;
    private const REGISTER_IP_WINDOW_SECONDS = 600;
    private const REGISTER_EMAIL_MAX_ATTEMPTS = 5;
    private const REGISTER_EMAIL_WINDOW_SECONDS = 600;

    public function findChild(string $query, string $inviteCode = ''): array
    {
        $query = trim($query);

        $ipLimit = $this->consumeRateLimit(
            'parent.find_child.ip',
            $this->clientIp(),
            self::FIND_CHILD_IP_MAX_ATTEMPTS,
            self::FIND_CHILD_IP_WINDOW_SECONDS
        );
        if (!$ipLimit['allowed']) {
            return $this->rateLimited('parent.find_child.rate_limited', $ipLimit['retry_after']);
        }

        if (mb_strlen($query) >= 3) {
            $normalizedQuery = mb_strtolower((string)preg_replace('/\s+/u', ' ', $query));
            $queryLimit = $this->consumeRateLimit(
                'parent.find_child.query',
                hash('sha256', $normalizedQuery),
                self::FIND_CHILD_QUERY_MAX_ATTEMPTS,
                self::FIND_CHILD_QUERY_WINDOW_SECONDS
            );
            if (!$queryLimit['allowed']) {
                return $this->rateLimited('parent.find_child.rate_limited', $queryLimit['retry_after']);
            }
        }

        $invite = ParentInvites::findByPlainCode($inviteCode);
        if ($this->registrationInviteError($invite) !== null) {
            return ['success' => true, 'results' => []];
        }

        if (mb_strlen($query) < 3) {
            return [
                'success' => false,
                'message' => 'Поисковый запрос должен содержать минимум 3 символа.',
            ];
        }

        $words = explode(' ', $query);
        $dbQuery = Users::find()->select(['id', 'first_name', 'last_name'])
            ->where(['id' => (int)$invite->student_id]);

        foreach ($words as $word) {
            $word = trim($word);
            if ($word === '') {
                continue;
            }

            $dbQuery->andWhere([
                'OR',
                ['like', 'first_name', $word],
                ['like', 'last_name', $word],
            ]);
        }

        $students = $dbQuery->limit(1)->all();
        $results = array_map(static function (Users $student): array {
            return [
                'id' => (int) $student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
            ];
        }, $students);

        return [
            'success' => true,
            'results' => $results,
        ];
    }

    public function register(array $data): array
    {
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));

        $ipLimit = $this->consumeRateLimit(
            'parent.register.ip',
            $this->clientIp(),
            self::REGISTER_IP_MAX_ATTEMPTS,
            self::REGISTER_IP_WINDOW_SECONDS
        );
        if (!$ipLimit['allowed']) {
            return $this->rateLimited('parent.registration.rate_limited', $ipLimit['retry_after']);
        }

        if ($email !== '') {
            $emailLimit = $this->consumeRateLimit(
                'parent.register.email',
                hash('sha256', $email),
                self::REGISTER_EMAIL_MAX_ATTEMPTS,
                self::REGISTER_EMAIL_WINDOW_SECONDS
            );
            if (!$emailLimit['allowed']) {
                return $this->rateLimited('parent.registration.rate_limited', $emailLimit['retry_after']);
            }
        }

        $password = (string) ($data['password'] ?? '');
        $first_name = trim((string) ($data['first_name'] ?? ''));
        $last_name = trim((string) ($data['last_name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $inviteCode = trim((string) ($data['inviteCode'] ?? $data['invite_code'] ?? ''));
        $childNameHint = trim((string) ($data['childNameHint'] ?? $data['child_name_hint'] ?? ''));

        if ($email === '' || $password === '' || $first_name === '' || $last_name === '') {
            return [
                'success' => false,
                'message' => 'Требуются имя, фамилия, email и пароль.',
            ];
        }

        $passwordValidator = new PasswordStrengthValidator();
        $passwordError = null;
        if (!$passwordValidator->validate($password, $passwordError)) {
            return [
                'success' => false,
                'message' => (string) $passwordError,
            ];
        }

        if (Parents::findOne(['email' => $email])) {
            return [
                'success' => false,
                'message' => 'Этот email уже зарегистрирован.',
            ];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $invite = null;
            if ($inviteCode !== '') {
                $invite = ParentInvites::findByPlainCode($inviteCode, true);
                $inviteError = $this->registrationInviteError($invite);
                if ($inviteError !== null) {
                    $transaction->rollBack();
                    return ['success' => false, 'message' => $inviteError];
                }
            }
            $parent = new Parents();
            $parent->email = $email;
            $parent->first_name = $first_name;
            $parent->last_name = $last_name;
            $parent->phone = $phone;
            $parent->child_name_hint = $childNameHint;
            $parent->status = 'pending';
            $parent->setPassword($password);

            if (!$parent->save()) {
                $this->logRegistrationFailure('parent_save_failed', $parent->getErrors());
                throw new Exception('parent_save_failed');
            }

            if ($invite) {
                $link = new ParentStudent();
                $link->parent_id = $parent->id;
                $link->student_id = $invite->student_id;
                $link->relation = self::DEFAULT_RELATION;
                if (!$link->save()) {
                    $this->logRegistrationFailure('parent_student_link_failed', $link->getErrors());
                    throw new Exception('parent_student_link_failed');
                }

                if ($invite->attempts_left !== null) {
                    $invite->attempts_left--;
                }
                $invite->markConsumed((int)$parent->id);
                if (!$invite->save(false)) {
                    throw new Exception('parent_invite_consume_failed');
                }
            }

            AdminNotifications::push(AdminNotifications::TYPE_PARENT_REGISTERED, [
                'parent_id' => $parent->id,
                'name' => $parent->first_name . ' ' . $parent->last_name,
                'email' => $parent->email,
                'phone' => $parent->phone,
                'hint' => $childNameHint,
                'has_code' => (bool) $invite,
            ]);

            $transaction->commit();

            return [
                'success' => true,
                'message' => 'Registration request has been accepted.',
                'parent_id' => (int) $parent->id,
            ];
        } catch (Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            $this->logRegistrationFailure($exception->getMessage());

            return [
                'success' => false,
                'message' => 'Не удалось сохранить заявку на регистрацию.',
            ];
        }
    }

    private function registrationInviteError(?ParentInvites $invite): ?string
    {
        if ($invite === null) {
            return 'Некорректный код приглашения.';
        }
        if ($invite->attempts_left !== null && $invite->attempts_left <= 0) {
            return 'Invite code has run out of attempts.';
        }
        if ($invite->used_by || $invite->consumed_at) {
            return 'Код приглашения уже использован.';
        }
        if ($invite->revoked_at) {
            return 'Invite code has been revoked.';
        }
        if ($invite->isExpired()) {
            return 'Срок действия кода приглашения истёк.';
        }
        return null;
    }

    /**
     * @return array{allowed: bool, hits: int, retry_after: int}
     */
    private function consumeRateLimit(string $bucket, string $scope, int $maxAttempts, int $windowSeconds): array
    {
        try {
            $result = (new RateLimitService())->attempt($bucket, $scope, $maxAttempts, $windowSeconds);
        } catch (Throwable $exception) {
            Yii::warning([
                'event' => 'rate_limit_unavailable',
                'bucket' => $bucket,
                'error' => get_class($exception),
            ], __METHOD__);

            return ['allowed' => true, 'hits' => 0, 'retry_after' => 0];
        }

        if (!empty($result['allowed'])) {
            return [
                'allowed' => true,
                'hits' => (int)($result['hits'] ?? 0),
                'retry_after' => 0,
            ];
        }

        $now = time();
        $retryAfter = $windowSeconds - ($now % $windowSeconds);

        return [
            'allowed' => false,
            'hits' => (int)($result['hits'] ?? 0),
            'retry_after' => max(1, (int)$retryAfter),
        ];
    }

    private function rateLimited(string $event, int $retryAfter): array
    {
        Yii::warning([
            'event' => $event,
            'reason' => 'rate_limited',
            'retry_after' => $retryAfter,
        ], __METHOD__);

        try {
            (new SecurityEventService())->record($event, 'failure', ['reason' => 'rate_limited']);
        } catch (Throwable $exception) {
            // Logging failures must never break the rate-limit response.
        }

        return [
            'success' => false,
            'code' => 'rate_limited',
            'status' => 429,
            'retry_after' => $retryAfter,
            'message' => 'Слишком много запросов. Попробуйте позже.',
        ];
    }

    private function clientIp(): string
    {
        try {
            $ip = (string)(Yii::$app->request->userIP ?? '');
        } catch (Throwable $exception) {
            $ip = '';
        }

        return $ip !== '' ? $ip : 'unknown';
    }

    private function logRegistrationFailure(string $event, array $errors = []): void
    {
        Yii::warning([
            'event' => $event,
            'request_id' => Yii::$app->request->headers->get('X-Request-Id'),
            'fields' => array_keys($errors),
        ], __METHOD__);
    }
}
