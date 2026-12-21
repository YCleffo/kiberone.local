<?php

namespace app\models;

use Yii;

/**
 * This is the model class for table "admin_notifications".
 *
 * @property int $id
 * @property string $type
 * @property string|null $payload
 * @property string|null $recipient_type
 * @property int|null $recipient_id
 * @property int|null $is_read
 * @property string|null $read_at
 * @property string|null $created_at
 */
class AdminNotifications extends \yii\db\ActiveRecord
{
    const TYPE_PARENT_REGISTERED = 'parent_registered';
    const TYPE_PARENT_LINKED     = 'parent_linked';
    const TYPE_PARENT_REJECTED   = 'parent_rejected';

    const TYPE_HOMEWORK_CREATED  = 'homework_created';
    const TYPE_HOMEWORK_CHECKED  = 'homework_checked';
    const TYPE_HOMEWORK_DEADLINE = 'homework_deadline';

    public const RECIPIENT_ADMIN = 'admin';
    public const RECIPIENT_STAFF = 'staff';
    public const RECIPIENT_SYSTEM = 'system';
    public const RECIPIENT_STUDENT = 'student';
    public const RECIPIENT_PARENT = 'parent';

    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'admin_notifications';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['type'], 'required'],
            [['payload', 'created_at', 'read_at'], 'safe'],
            [['is_read', 'recipient_id'], 'integer'],
            [['type'], 'string', 'max' => 50],
            [['recipient_type'], 'string', 'max' => 24],
            [['recipient_type'], 'in', 'range' => [
                self::RECIPIENT_ADMIN,
                self::RECIPIENT_STAFF,
                self::RECIPIENT_SYSTEM,
                self::RECIPIENT_STUDENT,
                self::RECIPIENT_PARENT,
            ]],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id'         => 'ID',
            'type'       => 'Тип',
            'payload'    => 'Данные',
            'recipient_type' => 'Тип получателя',
            'recipient_id' => 'ID получателя',
            'is_read'    => 'Прочитано',
            'read_at'    => 'Прочитано в',
            'created_at' => 'Создано',
        ];
    }

    /**
     * Создаёт уведомление для всех админов
     */
    public static function push(string $type, array $payload = [], ?string $recipientType = null, ?int $recipientId = null): void
    {
        self::createNotification($type, $payload, $recipientType, $recipientId);
    }

    public static function pushForRecipient(string $recipientType, int $recipientId, string $type, array $payload = []): ?int
    {
        $notification = self::createNotification($type, $payload, $recipientType, $recipientId);

        return $notification !== null ? (int)$notification->id : null;
    }

    /**
     * @param int[] $studentIds
     */
    public static function pushForStudents(array $studentIds, string $type, array $payload = []): int
    {
        $created = 0;
        foreach (self::normalizeRecipientIds($studentIds) as $studentId) {
            if (self::pushForRecipient(self::RECIPIENT_STUDENT, $studentId, $type, $payload) !== null) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * @param int[] $parentIds
     */
    public static function pushForParents(array $parentIds, string $type, array $payload = []): int
    {
        $created = 0;
        foreach (self::normalizeRecipientIds($parentIds) as $parentId) {
            if (self::pushForRecipient(self::RECIPIENT_PARENT, $parentId, $type, $payload) !== null) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * Проверяет наличие уведомления с подходящим payload для получателя.
     */
    public static function hasRecent(
        string $type,
        string $recipientType,
        int $recipientId,
        array $payloadMatch = [],
        int $withinSeconds = 0
    ): bool {
        try {
            $query = static::find()
                ->select(['id', 'payload', 'created_at'])
                ->where([
                    'type' => $type,
                    'recipient_type' => $recipientType,
                    'recipient_id' => $recipientId,
                ]);

            if ($withinSeconds > 0) {
                $query->andWhere(['>=', 'created_at', date('Y-m-d H:i:s', time() - $withinSeconds)]);
            }

            foreach ($query->orderBy(['id' => SORT_DESC])->each(100) as $notification) {
                if (self::payloadMatches($notification->getPayloadData(), $payloadMatch)) {
                    return true;
                }
            }
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'admin_notifications_recent_check_failed'], __METHOD__);
        }

        return false;
    }

    public static function existsForRecipient(
        string $type,
        string $recipientType,
        int $recipientId,
        array $payloadMatch = []
    ): bool {
        return self::hasRecent($type, $recipientType, $recipientId, $payloadMatch, 0);
    }

    private static function createNotification(
        string $type,
        array $payload,
        ?string $recipientType,
        ?int $recipientId
    ): ?self {
        $notification = new self();
        $notification->type    = $type;
        $notification->payload = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $notification->is_read = 0;
        if ($recipientType !== null && $notification->hasAttribute('recipient_type')) {
            $notification->recipient_type = $recipientType;
        }
        if ($recipientId !== null && $notification->hasAttribute('recipient_id')) {
            $notification->recipient_id = $recipientId;
        }
        if ($notification->hasAttribute('created_at') && empty($notification->created_at)) {
            $notification->created_at = date('Y-m-d H:i:s');
        }

        if (!$notification->save(false)) {
            return null;
        }

        return $notification;
    }

    /**
     * @param array<string,mixed> $actual
     * @param array<string,mixed> $expected
     */
    private static function payloadMatches(array $actual, array $expected): bool
    {
        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $actual)) {
                return false;
            }
            if (is_scalar($value) && is_scalar($actual[$key])) {
                if ((string)$value !== (string)$actual[$key]) {
                    return false;
                }
                continue;
            }
            if ($actual[$key] != $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return int[]
     */
    private static function normalizeRecipientIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }

        return array_values($normalized);
    }

    public function markRead(?string $timestamp = null): void
    {
        $this->is_read = 1;
        if ($this->hasAttribute('read_at')) {
            $this->read_at = $timestamp ?: date('Y-m-d H:i:s');
        }
    }

    /**
     * Человекочитаемый payload
     */
    public function getPayloadData(): array
    {
        if (is_array($this->payload)) {
            return $this->payload;
        }
        return $this->payload ? (array) json_decode((string)$this->payload, true) : [];
    }

    /**
     * Число непрочитанных
     */
    public static function unreadCount(): int
    {
        try {
            return (int) static::find()
                ->where(['is_read' => 0])
                ->andWhere([
                    'or',
                    ['recipient_type' => null],
                    ['recipient_type' => [
                        self::RECIPIENT_ADMIN,
                        self::RECIPIENT_STAFF,
                        self::RECIPIENT_SYSTEM,
                    ]],
                ])
                ->count();
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'admin_notifications_unread_count_failed'], __METHOD__);
            return 0;
        }
    }
}
