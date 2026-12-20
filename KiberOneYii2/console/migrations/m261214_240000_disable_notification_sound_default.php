<?php

use yii\db\Migration;

/**
 * Disables notification and haptic click sounds in existing webapp account settings.
 */
final class m261214_240000_disable_notification_sound_default extends Migration
{
    public function up(): bool
    {
        $schema = $this->db->getSchema()->getTableSchema('account_settings', true);
        if ($schema === null || $schema->getColumn('scope') === null || $schema->getColumn('payload_json') === null) {
            return true;
        }

        $updated = $this->db->createCommand(
            "UPDATE `account_settings`
             SET `payload_json` = JSON_SET(
                     `payload_json`,
                     '$.isNotificationSoundEnabled', FALSE,
                     '$.isHapticAudioEnabled', FALSE
                 ),
                 `version` = `version` + 1,
                 `updated_at` = :updated_at
             WHERE `scope` = 'webapp'
               AND `payload_json` IS NOT NULL
               AND (
                   JSON_UNQUOTE(JSON_EXTRACT(`payload_json`, '$.isNotificationSoundEnabled')) = 'true'
                   OR JSON_UNQUOTE(JSON_EXTRACT(`payload_json`, '$.isHapticAudioEnabled')) = 'true'
               )",
            [':updated_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s.u')]
        )->execute();

        if ($updated > 0) {
            echo "account_settings webapp sound defaults disabled: {$updated} row(s).\n";
        }

        return true;
    }

    public function down(): bool
    {
        echo "Previous notification and haptic sound settings cannot be restored automatically.\n";
        return false;
    }
}
