<?php

namespace backend\services\settings;

use app\models\AccountSettings;
use backend\services\audit\AuditService;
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
        ?int $updatedById = null
    ): array {
        $actorId = (int)$actor->id;
        $payload = PreferenceCleanup::clean($this->normalizePayload($payload), $scope);
        if ($scope === self::SCOPE_PRIVACY) {
            $payload = (new PrivacySettingsService($this))->normalize($payload);
        }
        $previous = $this->load($actorType, $actorId, $scope);
        $changedKeys = $this->changedKeys($previous, $payload);

        if (empty($changedKeys)) {
            return [
                'payload' => $payload,
                'changed_keys' => [],
            ];
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->save($actorType, $actorId, $scope, $payload, $updatedByType, $updatedById);
            $transaction->commit();
        } catch (\Throwable $exception) {
            $transaction->rollBack();
            throw $exception;
        }

        (new AuditService())->record('settings.patch', 'success', [
            'subject_type' => 'account_settings',
            'subject_id' => $actorType . ':' . $actorId . ':' . $scope,
            'changes' => ['keys' => $changedKeys],
            'metadata' => ['scope' => $scope],
        ]);

        return [
            'payload' => $payload,
            'changed_keys' => $changedKeys,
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
        return Yii::$app->db->getTableSchema('{{%account_settings}}', true) !== null;
    }

    private function assertTableExists(): void
    {
        if (!$this->tableExists()) {
            Yii::warning(['event' => 'account_settings.table_missing'], __METHOD__);
            throw new RuntimeException('Требуется таблица account_settings.');
        }
    }

}
