<?php

namespace backend\services\audit;

use InvalidArgumentException;
use Yii;
use yii\db\Query;
use yii\web\ConflictHttpException;

/** Durable receipts for commands that can be retried after a lost response. */
final class MutationInbox
{
    private const TABLE = '{{%api_inbox}}';

    public static function requestKey(?string $key): string
    {
        if ($key === null || $key === '') return bin2hex(random_bytes(16));
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $key)) {
            throw new InvalidArgumentException('Некорректный ключ повторной отправки.');
        }
        return $key;
    }

    /** Caller holds the corresponding account or aggregate lock. */
    public function replay(string $type, int $id, string $operation, string $key, string $hash): ?array
    {
        $receipt = (new Query())->from(self::TABLE)->where($this->identity($type, $id, $operation, $key))->one();
        if (!$receipt) return null;
        if (!hash_equals($receipt['request_hash'], $hash)) {
            throw new ConflictHttpException('Ключ повторной отправки уже использован для других данных.');
        }
        return json_decode($receipt['result_json'], true, 32, JSON_THROW_ON_ERROR);
    }

    public function complete(string $type, int $id, string $operation, string $key, string $hash, array $result): void
    {
        Yii::$app->db->createCommand()->insert(self::TABLE, $this->identity($type, $id, $operation, $key) + [
            'request_hash' => $hash,
            'result_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'completed_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', time() + 30 * 86400),
        ])->execute();
    }

    public function replaceResult(string $type, int $id, string $operation, string $key, array $result): void
    {
        Yii::$app->db->createCommand()->update(self::TABLE, [
            'result_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ], $this->identity($type, $id, $operation, $key))->execute();
    }

    private function identity(string $type, int $id, string $operation, string $key): array
    {
        return ['actor_type' => $type, 'actor_id' => $id, 'operation' => $operation, 'request_key' => hash('sha256', $key)];
    }
}
