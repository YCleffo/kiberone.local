<?php

namespace app\models;

use InvalidArgumentException;
use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $actor_type
 * @property int $actor_id
 * @property string $scope
 * @property int $schema_version
 * @property int $version
 * @property string $payload_json
 * @property string $created_at
 * @property string $updated_at
 * @property string|null $updated_by_type
 * @property int|null $updated_by_id
 */
class AccountSettings extends ActiveRecord
{
    public const SCOPE_WEBAPP = 'webapp';
    public const SCOPE_ADMIN_PANEL = 'admin_panel';
    public const SCOPE_AUDIO_EQ = 'audio_eq';
    public const SCOPE_NOTIFICATIONS = 'notifications';
    public const SCOPE_PRIVACY = 'privacy';

    public static function tableName(): string
    {
        return 'account_settings';
    }

    public function rules(): array
    {
        return [
            [['actor_type', 'actor_id', 'scope', 'payload_json'], 'required'],
            [['actor_id', 'schema_version', 'version', 'updated_by_id'], 'integer'],
            [['payload_json'], 'safe'],
            [['created_at', 'updated_at'], 'safe'],
            [['actor_type', 'updated_by_type'], 'string', 'max' => 24],
            [['scope'], 'string', 'max' => 64],
            [['schema_version'], 'default', 'value' => 1],
            [['version'], 'default', 'value' => 1],
            [['actor_type', 'actor_id', 'scope'], 'unique', 'targetAttribute' => ['actor_type', 'actor_id', 'scope']],
        ];
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        $this->payload_json = $this->normalizePayloadForStorage($this->payload_json);

        return parent::beforeSave($insert);
    }

    public function getPayload(): array
    {
        if (is_array($this->payload_json)) {
            return $this->payload_json;
        }

        if (is_string($this->payload_json)) {
            $decoded = json_decode($this->payload_json, true);
            if (is_string($decoded)) {
                $decoded = json_decode($decoded, true);
            }
            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    public function setPayload(array $payload): void
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->payload_json = $encoded;
    }

    /**
     * MySQL JSON columns are wrapped into yii\db\JsonExpression by Yii, which
     * encodes strings as JSON strings (double encoding). Convert the payload
     * to an array/object before saving so MySQL stores a real JSON object.
     *
     * @param mixed $value
     * @return mixed
     */
    private function normalizePayloadForStorage($value)
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException('Некорректный JSON настроек.');
            }
            while (is_string($decoded)) {
                $next = json_decode($decoded, true);
                if ($next === null && json_last_error() !== JSON_ERROR_NONE) {
                    throw new InvalidArgumentException('Некорректный JSON настроек.');
                }
                $decoded = $next;
            }
            $value = $decoded;
        }

        if (is_array($value)) {
            return array_is_list($value) ? (object)$value : $value;
        }

        if ($value instanceof \stdClass) {
            return $value;
        }

        throw new InvalidArgumentException('Настройки должны быть JSON-объектом.');
    }
}
