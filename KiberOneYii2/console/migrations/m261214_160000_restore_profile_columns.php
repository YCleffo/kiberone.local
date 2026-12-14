<?php

use yii\db\Migration;

final class m261214_160000_restore_profile_columns extends Migration
{
    public function up(): bool
    {
        if ($this->db->schema->getTableSchema('users', true)->getColumn('avatar') === null) {
            $this->addColumn('users', 'avatar', $this->string(255));
        }

        foreach (['users', 'admins', 'parents'] as $table) {
            if ($this->db->schema->getTableSchema($table, true)->getColumn('must_change') === null) {
                $this->addColumn($table, 'must_change', $this->boolean()->notNull()->defaultValue(false));
            }
        }

        return true;
    }

    public function down(): bool
    {
        echo "Profile columns cannot be removed without losing saved avatars and password-change requirements.\n";
        return false;
    }
}
