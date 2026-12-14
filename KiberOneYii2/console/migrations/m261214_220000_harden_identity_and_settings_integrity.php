<?php

use yii\db\Migration;

final class m261214_220000_harden_identity_and_settings_integrity extends Migration
{
    public function up(): bool
    {
        $this->hardenUsersEmailNormalized();
        $this->normalizeAccountSettingsPayload();

        return true;
    }

    public function down(): bool
    {
        $this->restoreUsersEmailNormalizedIndex();
        echo "Normalized account_settings payload cannot be restored to double-encoded JSON automatically.\n";

        return true;
    }

    private function hardenUsersEmailNormalized(): void
    {
        $schema = $this->db->getSchema()->getTableSchema('users', true);
        if ($schema === null || $schema->getColumn('email_normalized') === null) {
            return;
        }

        $this->db->createCommand(
            "UPDATE `users` SET `email_normalized` = NULL WHERE `email_normalized` = ''"
        )->execute();

        $duplicates = $this->db->createCommand(
            "SELECT `email_normalized`, MIN(`id`) AS keep_id
             FROM `users`
             WHERE `email_normalized` IS NOT NULL
             GROUP BY `email_normalized`
             HAVING COUNT(*) > 1"
        )->queryAll();

        foreach ($duplicates as $duplicate) {
            $email = (string)$duplicate['email_normalized'];
            $keepId = (int)$duplicate['keep_id'];
            $this->db->createCommand()->update(
                'users',
                ['email_normalized' => null],
                ['and', ['email_normalized' => $email], ['<>', 'id', $keepId]]
            )->execute();
            echo "users.email_normalized duplicate '{$email}': kept id {$keepId}, other rows set to NULL.\n";
        }

        $indexes = $this->indexMap('users');
        $hasUnique = array_key_exists('uq_users_email_normalized', $indexes)
            && (int)$indexes['uq_users_email_normalized'] === 0;

        if (array_key_exists('uq_users_email_normalized', $indexes) && !$hasUnique) {
            $this->db->createCommand('ALTER TABLE `users` DROP INDEX `uq_users_email_normalized`')->execute();
            unset($indexes['uq_users_email_normalized']);
        }

        if (array_key_exists('idx_users_email_normalized', $indexes)) {
            $this->db->createCommand('ALTER TABLE `users` DROP INDEX `idx_users_email_normalized`')->execute();
        }

        if (!$hasUnique) {
            $this->db->createCommand(
                'ALTER TABLE `users` ADD UNIQUE KEY `uq_users_email_normalized` (`email_normalized`)'
            )->execute();
        }
    }

    private function restoreUsersEmailNormalizedIndex(): void
    {
        $schema = $this->db->getSchema()->getTableSchema('users', true);
        if ($schema === null || $schema->getColumn('email_normalized') === null) {
            return;
        }

        $indexes = $this->indexMap('users');
        if (array_key_exists('uq_users_email_normalized', $indexes)) {
            $this->db->createCommand('ALTER TABLE `users` DROP INDEX `uq_users_email_normalized`')->execute();
        }
        if (!array_key_exists('idx_users_email_normalized', $indexes)) {
            $this->db->createCommand(
                'ALTER TABLE `users` ADD KEY `idx_users_email_normalized` (`email_normalized`)'
            )->execute();
        }
    }

    /**
     * @return array<string,int>
     */
    private function indexMap(string $table): array
    {
        $rows = $this->db->createCommand('SHOW INDEX FROM `' . str_replace('`', '``', $table) . '`')->queryAll();
        $indexes = [];
        foreach ($rows as $row) {
            $indexes[(string)$row['Key_name']] = (int)$row['Non_unique'];
        }

        return $indexes;
    }

    private function normalizeAccountSettingsPayload(): void
    {
        $schema = $this->db->getSchema()->getTableSchema('account_settings', true);
        if ($schema === null || $schema->getColumn('payload_json') === null) {
            return;
        }

        $rows = $this->db->createCommand(
            "SELECT `id`, CAST(`payload_json` AS CHAR) AS payload
             FROM `account_settings`
             WHERE JSON_TYPE(`payload_json`) = 'STRING'"
        )->queryAll();

        $updated = 0;
        $skipped = 0;
        foreach ($rows as $row) {
            $raw = (string)$row['payload'];
            $decoded = json_decode($raw, true);
            if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
                $decoded = null;
            }
            while (is_string($decoded)) {
                $next = json_decode($decoded, true);
                if ($next === null && json_last_error() !== JSON_ERROR_NONE) {
                    $decoded = null;
                    break;
                }
                $decoded = $next;
            }

            if (!is_array($decoded)) {
                $skipped++;
                echo "account_settings #{$row['id']}: payload is not a JSON object after unwrap, skipped.\n";
                continue;
            }

            $object = array_is_list($decoded) ? (object)$decoded : $decoded;
            $encoded = json_encode(
                $object,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
            $now = (new DateTimeImmutable())->format('Y-m-d H:i:s.u');

            $this->db->createCommand(
                "UPDATE `account_settings`
                 SET `payload_json` = CAST(:json AS JSON),
                     `version` = `version` + 1,
                     `updated_at` = :updated_at
                 WHERE `id` = :id",
                [
                    ':json' => $encoded,
                    ':updated_at' => $now,
                    ':id' => (int)$row['id'],
                ]
            )->execute();
            $updated++;
        }

        if ($updated > 0) {
            echo "account_settings.payload_json normalized to JSON objects: {$updated} row(s).\n";
        }
        if ($skipped > 0) {
            echo "account_settings.payload_json skipped invalid rows: {$skipped}.\n";
        }

        $nonObjects = (int)$this->db->createCommand(
            "SELECT COUNT(*) FROM `account_settings` WHERE JSON_TYPE(`payload_json`) <> 'OBJECT'"
        )->queryScalar();
        if ($nonObjects > 0) {
            echo "account_settings.payload_json: {$nonObjects} row(s) are still not JSON objects (check manually).\n";
        }
    }
}
