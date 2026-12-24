<?php

namespace backend\services\settings;

use app\models\AccountSettings;
use backend\components\LockedQuery;
use yii\db\Query;
use backend\services\audit\MutationInbox;
use backend\services\audit\MutationOutbox;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Yii;

final class SettingsService
{
    public const SCOPE_WEBAPP = 'webapp';
    public const SCOPE_ADMIN_PANEL = 'admin_panel';
    public const SCOPE_AUDIO_EQ = 'audio_eq';
    public const SCOPE_NOTIFICATIONS = 'notifications';
    public const SCOPE_PRIVACY = 'privacy';

    private const ALLOWED_SCOPES = [
        self::SCOPE_WEBAPP,
        self::SCOPE_ADMIN_PANEL,
        self::SCOPE_AUDIO_EQ,
        self::SCOPE_NOTIFICATIONS,
        self::SCOPE_PRIVACY,
    ];

    private const TRANSIENT_KEYS = [
        'modalOpen',
        'menuOpen',
        'fullscreen',
        'filterPopup',
        'loading',
        'loader',
        'isOpen',
        'open',
        'temp',
    ];

    /**
     * @param string $actorType
     * @param int $actorId
     * @param string $scope
     * @return array
     */
    public function load(string $actorType, int $actorId, string $scope): array
    {
        $this->assertScope($scope);
        $this->assertTableExists();

        $settings = AccountSettings::find()
            ->where([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'scope' => $scope,
            ])
            ->one();

        if ($settings instanceof AccountSettings) {
            return PreferenceCleanup::clean($this->sanitize($settings->getPayload()), $scope);
        }

        return [];
    }

    /**
     * @param string $actorType
     * @param object $actor
     * @param string $scope
     * @param array|string $payload
     * @param string|null $updatedByType
     * @param int|null $updatedById
     * @return array
     */
    public function saveCanonical(
        string $actorType,
        $actor,
        string $scope,
        $payload,
        ?string $updatedByType = null,
        ?int $updatedById = null,
        ?string $requestKey = null,
        bool $mergeAdminPanel = false
    ): array {
        return $this->saveCanonicalAttempt($actorType, $actor, $scope, $payload, $updatedByType, $updatedById,
            MutationInbox::requestKey($requestKey), 0, $mergeAdminPanel);
    }

    private function saveCanonicalAttempt(string $actorType, object $actor, string $scope, $payload,
        ?string $updatedByType, ?int $updatedById, string $key, int $attempt, bool $mergeAdminPanel): array
    {
        $actorId = (int)$actor->id;
        $payload = PreferenceCleanup::clean($this->normalizePayload($payload), $scope);
        $requestedPayload = $payload;
        if ($scope === self::SCOPE_PRIVACY) {
            $payload = (new PrivacySettingsService($this))->normalize($payload);
        }
        $inbox = new MutationInbox();
        $outbox = new MutationOutbox();
        $command = $mergeAdminPanel ? [$scope, $payload, 'admin-panel-patch'] : [$scope, $payload];
        $encoded = json_encode($command, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($encoded) > 262144) throw new InvalidArgumentException('Слишком большой объём настроек.');
        $hash = hash('sha256', $encoded);
        $outboxId = null;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            // Serialize settings writes even when the scope does not have a row yet.
            if (LockedQuery::all((new Query())->select('id')->from($actor::tableName())->where(['id' => $actorId]), Yii::$app->db) === []) {
                throw new RuntimeException('Аккаунт не найден.');
            }
            $receipt = $inbox->replay($actorType, $actorId, 'settings.patch', $key, $hash);
            if ($receipt !== null) {
                if ($scope === self::SCOPE_ADMIN_PANEL && $mergeAdminPanel) {
                    $payload = AdminPanelPreferences::resolve($this->load($actorType, $actorId, $scope));
                }
                $transaction->commit();
                return ['payload' => $payload, 'changed_keys' => $receipt['changed_keys'], 'replayed' => true];
            }
            $previous = $this->load($actorType, $actorId, $scope);
            if ($scope === self::SCOPE_ADMIN_PANEL && $mergeAdminPanel) {
                $payload = AdminPanelPreferences::resolve($payload, AdminPanelPreferences::resolve($previous));
            }
            $changedKeys = $this->changedKeys($previous, $payload);
            if ($changedKeys !== []) {
                $this->save($actorType, $actorId, $scope, $payload, $updatedByType, $updatedById);
                $outboxId = $outbox->enqueue('settings.patch', $updatedByType ?? $actorType, $updatedById ?? $actorId,
                    'account_settings', $actorType . ':' . $actorId . ':' . $scope, ['scope' => $scope, 'fields' => $changedKeys]);
            }
            $inbox->complete($actorType, $actorId, 'settings.patch', $key, $hash, ['changed_keys' => $changedKeys]);
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) $transaction->rollBack();
            if ($attempt < 2 && $exception instanceof \yii\db\Exception && in_array((int)($exception->errorInfo[1] ?? 0), [1205, 1213], true)) {
                usleep(random_int(10000, 50000) * ($attempt + 1));
                return $this->saveCanonicalAttempt($actorType, $actor, $scope, $requestedPayload, $updatedByType, $updatedById, $key, $attempt + 1, $mergeAdminPanel);
            }
            throw $exception;
        }

        if ($outboxId !== null) $outbox->publish($outboxId);

        return [
            'payload' => $payload,
            'changed_keys' => $changedKeys,
            'replayed' => false,
        ];
    }

    public function save(
        string $actorType,
        int $actorId,
        string $scope,
        array $payload,
        ?string $updatedByType = null,
        ?int $updatedById = null
    ): void {
        $this->assertScope($scope);
        $this->assertTableExists();
        $payload = PreferenceCleanup::clean($this->sanitize($payload), $scope);
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s.u');

        $settings = AccountSettings::find()
            ->where([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'scope' => $scope,
            ])
            ->one();

        if ($settings instanceof AccountSettings) {
            $settings->version = ((int)$settings->version) + 1;
            $settings->setPayload($payload);
            $settings->updated_at = $now;
            $settings->updated_by_type = $updatedByType;
            $settings->updated_by_id = $updatedById;
            if (!$settings->save(false)) {
                throw new RuntimeException('Не удалось обновить настройки аккаунта.');
            }
            return;
        }

        $settings = new AccountSettings();
        $settings->actor_type = $actorType;
        $settings->actor_id = $actorId;
        $settings->scope = $scope;
        $settings->schema_version = 1;
        $settings->version = 1;
        $settings->setPayload($payload);
        $settings->created_at = $now;
        $settings->updated_at = $now;
        $settings->updated_by_type = $updatedByType;
        $settings->updated_by_id = $updatedById;

        if (!$settings->save(false)) {
            throw new RuntimeException('Не удалось создать настройки аккаунта.');
        }
    }

    /**
     * @param array|string $payload
     * @return array
     * @throws InvalidArgumentException
     */
    public function normalizePayload($payload): array
    {
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('Настройки должны быть JSON-объектом.');
            }
            return $this->sanitize($decoded);
        }

        if (!is_array($payload)) {
            throw new InvalidArgumentException('Настройки должны быть объектом.');
        }

        return $this->sanitize($payload);
    }

    private function sanitize(array $payload, bool $allowList = false): array
    {
        $clean = [];
        $isList = $allowList && array_is_list($payload);
        foreach ($payload as $key => $value) {
            if (!$isList && (!is_string($key) || in_array($key, self::TRANSIENT_KEYS, true))) {
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = $this->sanitize($value, true);
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            }
        }

        return $isList ? array_values($clean) : $clean;
    }

    private function changedKeys(array $previous, array $next): array
    {
        $keys = array_unique(array_merge(array_keys($previous), array_keys($next)));
        $changed = [];
        foreach ($keys as $key) {
            if (($previous[$key] ?? null) !== ($next[$key] ?? null)) {
                $changed[] = $key;
            }
        }

        sort($changed);
        return $changed;
    }

    private function assertScope(string $scope): void
    {
        if (!in_array($scope, self::ALLOWED_SCOPES, true)) {
            throw new InvalidArgumentException('Неподдерживаемая область настроек.');
        }
    }

    private function tableExists(): bool
    {
        return Yii::$app->db->getTableSchema('{{%account_settings}}') !== null;
    }

    private function assertTableExists(): void
    {
        if (!$this->tableExists()) {
            Yii::warning(['event' => 'account_settings.table_missing'], __METHOD__);
            throw new RuntimeException('Требуется таблица account_settings.');
        }
    }

}
