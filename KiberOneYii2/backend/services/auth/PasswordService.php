<?php

namespace backend\services\auth;

use app\models\Admins;
use app\models\Parents;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\components\EmailService;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use RuntimeException;
use Yii;
use yii\db\ActiveRecord;

final class PasswordService
{
    public function actorTypeFor(object $actor): string
    {
        if ($actor instanceof Admins) {
            return PrincipalResolver::ACTOR_STAFF;
        }

        if ($actor instanceof Users) {
            return PrincipalResolver::ACTOR_STUDENT;
        }

        if ($actor instanceof Parents) {
            return PrincipalResolver::ACTOR_PARENT;
        }

        throw new RuntimeException('Unsupported password actor.');
    }

    public function setActorPassword(string $actorType, object $actor, string $newPassword, bool $mustChange = false): void
    {
        if (!$actor instanceof ActiveRecord) {
            throw new RuntimeException('Password actor must be an ActiveRecord.');
        }

        if ($actorType === PrincipalResolver::ACTOR_PARENT && $actor instanceof Parents) {
            $actor->setPassword($newPassword);
            $columns = ['password'];

            if ($actor->hasAttribute('token')) {
                $actor->token = null;
                $columns[] = 'token';
            }

            if ($actor->hasAttribute('token_revoked_at')) {
                $actor->token_revoked_at = date('Y-m-d H:i:s');
                $columns[] = 'token_revoked_at';
            }

            $this->applyMustChange($actor, $columns, $mustChange);
            $this->saveActor($actor, $columns, 'Не удалось сохранить пароль родителя.');
            return;
        }

        if ($actorType === PrincipalResolver::ACTOR_STAFF && $actor instanceof Admins) {
            $actor->password = Yii::$app->security->generatePasswordHash($newPassword);
            $columns = ['password'];


            $this->applyMustChange($actor, $columns, $mustChange);
            $this->saveActor($actor, $columns, 'Не удалось сохранить пароль сотрудника.');
            return;
        }

        if ($actorType === PrincipalResolver::ACTOR_STUDENT && $actor instanceof Users) {
            $actor->password = Yii::$app->security->generatePasswordHash($newPassword);
            $columns = ['password'];


            $this->applyMustChange($actor, $columns, $mustChange);
            $this->saveActor($actor, $columns, 'Не удалось сохранить пароль ученика.');
            return;
        }

        throw new RuntimeException('Unsupported password actor.');
    }

    public function resetActorPassword(string $actorType, object $actor, string $newPassword, bool $mustChange = false): void
    {
        $this->setActorPassword($actorType, $actor, $newPassword, $mustChange);
        (new SessionService())->revokeAll($actorType, (int)$actor->id);
    }

    public function issueTemporaryPassword(object $issuer, string $actorType, int $actorId): array
    {
        if (!$issuer instanceof Admins || !$issuer->isAdmin()) {
            return [
                'success' => false,
                'code' => 'forbidden',
                'status' => 403,
                'message' => 'Требуется роль администратора.',
            ];
        }

        $actor = (new PrincipalResolver())->resolveActor($actorType, $actorId);
        if ($actor === null) {
            return [
                'success' => false,
                'code' => 'not_found',
                'status' => 404,
                'message' => 'Аккаунт не найден.',
            ];
        }
        if ($actorType === PrincipalResolver::ACTOR_STAFF && $actor instanceof Admins && $actor->isSuperAdmin()) {
            return [
                'success' => false,
                'code' => 'forbidden',
                'status' => 403,
                'message' => 'Пароль суперадмина меняется только им самим в личном кабинете.',
            ];
        }

        $temporaryPassword = $this->generateTemporaryPassword();
        $this->resetActorPassword($actorType, $actor, $temporaryPassword, true);

        $email = $this->actorEmail($actor);
        $placeholderEmail = self::isPlaceholderEmail($email);
        $emailed = false;
        if (!$placeholderEmail && $email !== '') {
            try {
                $emailed = EmailService::sendTemporaryPassword(
                    $email,
                    $temporaryPassword,
                    $this->actorLogin($actor),
                    $this->actorName($actor),
                    $this->panelUrl()
                );
            } catch (\Throwable $exception) {
                Yii::warning(['event' => 'temporary_password_email_failed'], __METHOD__);
            }
        }

        if ($placeholderEmail) {
            $message = 'Email аккаунта является заглушкой (@kiberone.local). Временный пароль создан, но письмо не отправлено — передайте пароль вручную.';
        } elseif ($emailed) {
            $message = 'Временный пароль создан и отправлен на почту.';
        } else {
            $message = 'Временный пароль создан. Почта не указана или письмо не отправлено.';
        }

        (new AuditService())->record('auth.temporary_password.issue', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => (int)$issuer->id,
            'subject_type' => $actorType,
            'subject_id' => $actorId,
            'metadata' => [
                'emailed' => $emailed,
                'placeholder_email' => $placeholderEmail,
                'must_change_password' => $this->hasMustChangeColumn($actor),
            ],
        ]);

        (new SecurityEventService())->record('auth.temporary_password.issue', 'success', [
            'target_type' => $actorType,
            'target_id' => $actorId,
            'emailed' => $emailed,
            'placeholder_email' => $placeholderEmail,
        ], $email !== '' ? $email : null);

        return [
            'success' => true,
            'tempPassword' => $temporaryPassword,
            'emailed' => $emailed,
            'placeholderEmail' => $placeholderEmail,
            'mustChangePassword' => $this->hasMustChangeColumn($actor),
            'message' => $message,
        ];
    }

    public static function isPlaceholderEmail(string $email): bool
    {
        $normalized = mb_strtolower(trim($email), 'UTF-8');
        if ($normalized === '') {
            return true;
        }

        return str_ends_with($normalized, '@kiberone.local') || str_ends_with($normalized, '.local');
    }

    public function actorEmail(object $actor): string
    {
        return trim((string)($actor->email ?? ''));
    }

    public function actorLogin(object $actor): ?string
    {
        $email = $this->actorEmail($actor);
        return $email !== '' ? $email : null;
    }

    public function actorName(object $actor): ?string
    {
        $name = trim((string)($actor->first_name ?? '') . ' ' . (string)($actor->last_name ?? ''));
        return $name !== '' ? $name : null;
    }

    private function applyMustChange(ActiveRecord $actor, array &$columns, bool $mustChange): void
    {
        if (!$this->hasMustChangeColumn($actor)) {
            return;
        }

        $actor->setAttribute('must_change', $mustChange ? 1 : 0);
        $columns[] = 'must_change';
    }

    private function hasMustChangeColumn(object $actor): bool
    {
        return $actor instanceof ActiveRecord && $actor->hasAttribute('must_change');
    }

    private function saveActor(ActiveRecord $actor, array $columns, string $message): void
    {
        $columns = array_values(array_unique($columns));
        if (!$actor->save(false, $columns)) {
            throw new RuntimeException($message);
        }
    }

    public function generateTemporaryPassword(): string
    {
        return PasswordGenerator::generate(PasswordGenerator::DEFAULT_LENGTH);
    }

    private function panelUrl(): string
    {
        $frontendUrl = getenv('FRONTEND_BASE_URL') ?: (Yii::$app->params['frontendUrl'] ?? 'https://journal-kiber-one.ru');

        return rtrim((string)$frontendUrl, '/');
    }
}
