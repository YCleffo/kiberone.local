<?php

namespace app\models;

use yii\db\ActiveRecord;

/**
 * @property int $id
 * @property string $request_id
 * @property string $occurred_at
 * @property string $channel
 * @property string|null $actor_type
 * @property int|null $actor_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string $action
 * @property string|null $summary
 * @property string $result
 * @property string|null $http_method
 * @property string|null $route
 * @property int|null $session_id
 * @property string|null $ip_hash
 * @property string|null $user_agent_hash
 * @property string|null $changes_json
 * @property string|null $metadata_json
 * @property string $created_at
 */
class AuditEvent extends ActiveRecord
{
    public static function tableName(): string
    {
        return 'audit_event';
    }

    public function rules(): array
    {
        return [
            [['request_id', 'occurred_at', 'channel', 'action', 'result'], 'required'],
            [['occurred_at', 'created_at'], 'safe'],
            [['actor_id', 'session_id'], 'integer'],
            [['changes_json', 'metadata_json'], 'string'],
            [['request_id'], 'string', 'max' => 64],
            [['channel', 'actor_type'], 'string', 'max' => 24],
            [['subject_type'], 'string', 'max' => 64],
            [['subject_id'], 'string', 'max' => 128],
            [['action'], 'string', 'max' => 128],
            [['summary'], 'string', 'max' => 255],
            [['result'], 'string', 'max' => 16],
            [['http_method'], 'string', 'max' => 10],
            [['route'], 'string', 'max' => 190],
            [['ip_hash', 'user_agent_hash'], 'string', 'length' => 64],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'request_id' => 'ИД запроса',
            'occurred_at' => 'Дата события',
            'channel' => 'Канал',
            'actor_type' => 'Тип субъекта',
            'actor_id' => 'ИД субъекта',
            'subject_type' => 'Тип объекта',
            'subject_id' => 'ИД объекта',
            'action' => 'Действие',
            'summary' => 'Описание',
            'result' => 'Результат',
            'http_method' => 'HTTP-метод',
            'route' => 'Маршрут',
            'session_id' => 'ИД сессии',
            'ip_hash' => 'Хэш IP',
            'user_agent_hash' => 'Хэш User-Agent',
            'changes_json' => 'Изменения (JSON)',
            'metadata_json' => 'Метаданные (JSON)',
            'created_at' => 'Создано',
        ];
    }
}
