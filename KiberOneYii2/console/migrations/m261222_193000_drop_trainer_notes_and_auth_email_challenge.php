<?php

use yii\db\Migration;

/**
 * Удаляет мёртвые таблицы:
 *  - trainer_notes — заметки тьюторов: фича выпилена целиком (CRUD, staff API,
 *    родительский endpoint и пункт меню удалены из кода);
 *  - auth_email_challenge — устаревшие одноразовые коды подтверждения email:
 *    подтверждение email делает email_change_challenge, 2FA — токены AuthService.
 *
 * Обе таблицы пустые на момент удаления; код, который к ним обращался, удалён.
 * Откат невозможен (данных нет, код удалён).
 */
final class m261222_193000_drop_trainer_notes_and_auth_email_challenge extends Migration
{
    public function up(): bool
    {
        $schema = $this->db->getSchema();

        if ($schema->getTableSchema('{{%trainer_notes}}', true) !== null) {
            $this->dropTable('{{%trainer_notes}}');
        }

        if ($schema->getTableSchema('{{%auth_email_challenge}}', true) !== null) {
            $this->dropTable('{{%auth_email_challenge}}');
        }

        return true;
    }
}