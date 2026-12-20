<?php

use backend\services\settings\PreferenceCleanup;
use yii\db\Expression;
use yii\db\JsonExpression;
use yii\db\Migration;

final class m261220_151000_cleanup_retired_preferences extends Migration
{
    public function safeUp(): bool
    {
        $rows = $this->db->createCommand(
            'SELECT id, scope, payload_json, JSON_TYPE(payload_json) AS payload_type FROM account_settings FOR UPDATE'
        )->queryAll();

        foreach ($rows as $row) {
            $payload = json_decode((string)$row['payload_json'], true);
            while (is_string($payload)) {
                $payload = json_decode($payload, true);
            }
            if (!is_array($payload)) {
                continue;
            }

            $cleaned = PreferenceCleanup::clean($payload, $row['scope']);
            if ($cleaned === $payload && $row['payload_type'] === 'OBJECT') {
                continue;
            }

            $this->update('account_settings', [
                'payload_json' => new JsonExpression((object)$cleaned),
                'version' => new Expression('version + 1'),
                'updated_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s.u'),
            ], ['id' => $row['id']]);
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "Удалённые настройки не восстанавливаются автоматически.\n";
        return false;
    }
}
