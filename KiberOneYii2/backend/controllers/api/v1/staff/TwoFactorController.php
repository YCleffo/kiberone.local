<?php

namespace backend\controllers\api\v1\staff;

use backend\components\auth\PrincipalResolver;
use backend\services\audit\AuditService;
use backend\services\audit\SecurityEventService;
use backend\services\auth\TwoFactorService;
use Yii;

class TwoFactorController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'status' => ['GET', 'OPTIONS'],
            'setup' => ['POST', 'OPTIONS'],
            'confirm' => ['POST', 'OPTIONS'],
            'disable' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ]);
    }

    public function actionStatus(): array
    {
        $actor = $this->getActor();
        $service = new TwoFactorService();

        return $this->success($service->status($actor));
    }

    public function actionSetup(): array
    {
        $actor = $this->getActor();
        $service = new TwoFactorService();
        $result = $service->beginSetup($actor);

        if (empty($result['success'])) {
            $this->recordSecurity('auth.2fa.setup', 'failure', (int)$actor->id, (string)$actor->email, [
                'code' => $result['code'] ?? 'error',
            ]);
            return $this->fail(
                (string)($result['code'] ?? 'error'),
                (string)($result['message'] ?? 'Не удалось запустить настройку 2FA.'),
                (int)($result['status'] ?? 422)
            );
        }

        $this->recordAudit('auth.2fa.setup', (int)$actor->id, 'Запущена настройка двухфакторной аутентификации');
        $this->recordSecurity('auth.2fa.setup', 'success', (int)$actor->id, (string)$actor->email);

        return $this->success([
            'secret' => $result['secret'],
            'otpauth_uri' => $result['otpauth_uri'],
            'enabled' => false,
        ]);
    }

    public function actionConfirm(): array
    {
        $actor = $this->getActor();
        $body = $this->body();
        $code = trim((string)($body['code'] ?? $body['totp_code'] ?? $body['two_factor_code'] ?? ''));

        $service = new TwoFactorService();
        $result = $service->confirmSetup($actor, $code);

        if (empty($result['success'])) {
            $this->recordSecurity('auth.2fa.confirm', 'failure', (int)$actor->id, (string)$actor->email, [
                'code' => $result['code'] ?? 'error',
            ]);
            return $this->fail(
                (string)($result['code'] ?? 'error'),
                (string)($result['message'] ?? 'Не удалось подтвердить настройку 2FA.'),
                (int)($result['status'] ?? 422)
            );
        }

        $this->recordAudit('auth.2fa.confirm', (int)$actor->id, 'Двухфакторная аутентификация включена');
        $this->recordSecurity('auth.2fa.confirm', 'success', (int)$actor->id, (string)$actor->email, [
            'recovery_codes_issued' => count($result['recovery_codes'] ?? []),
        ]);

        return $this->success([
            'enabled' => true,
            'enabledAt' => $result['enabled_at'],
            'enabled_at' => $result['enabled_at'],
            'recoveryCodes' => $result['recovery_codes'],
            'recovery_codes' => $result['recovery_codes'],
        ]);
    }

    public function actionDisable(): array
    {
        $actor = $this->getActor();
        $body = $this->body();
        $password = (string)($body['password'] ?? $body['current_password'] ?? $body['currentPassword'] ?? '');
        $code = trim((string)(
            $body['code']
            ?? $body['totp_code']
            ?? $body['two_factor_code']
            ?? $body['recovery_code']
            ?? ''
        ));

        $service = new TwoFactorService();
        $result = $service->disable($actor, $password, $code);

        if (empty($result['success'])) {
            $this->recordSecurity('auth.2fa.disable', 'failure', (int)$actor->id, (string)$actor->email, [
                'code' => $result['code'] ?? 'error',
            ]);
            return $this->fail(
                (string)($result['code'] ?? 'error'),
                (string)($result['message'] ?? 'Не удалось отключить 2FA.'),
                (int)($result['status'] ?? 422)
            );
        }

        $this->recordAudit('auth.2fa.disable', (int)$actor->id, 'Двухфакторная аутентификация отключена');
        $this->recordSecurity('auth.2fa.disable', 'success', (int)$actor->id, (string)$actor->email);

        return $this->success(['enabled' => false]);
    }

    /**
     * @return array<string,mixed>
     */
    private function body(): array
    {
        return array_merge(
            (array)Yii::$app->request->getBodyParams(),
            (array)Yii::$app->request->post()
        );
    }

    private function recordAudit(string $action, int $actorId, string $summary): void
    {
        (new AuditService())->record($action, 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actorId,
            'subject_type' => 'staff',
            'subject_id' => (string)$actorId,
            'summary' => $summary,
        ]);
    }

    private function recordSecurity(
        string $eventType,
        string $result,
        int $actorId,
        string $email,
        array $metadata = []
    ): void {
        (new SecurityEventService())->record(
            $eventType,
            $result,
            $metadata + ['staff_id' => $actorId],
            $email !== '' ? $email : null
        );
    }
}
