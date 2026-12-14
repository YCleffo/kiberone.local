<?php

use yii\db\Migration;

/**
 * Clean end-to-end refactoring of the educational domain:
 * - student_group_memberships with virtual active_student_id enforcing single active membership
 * - modules (clean global catalog without group-specific fields)
 * - group_modules with virtual active_group_id enforcing single active group module and unique(group_id, position)
 * - lessons without group_id; scoped unique(group_module_id, lesson_number)
 * - attendance scoped to lesson_id + student_id; unique(lesson_id, student_id)
 * - typing_records referencing attendance_id + trainer_id; unique(attendance_id, trainer_id)
 * - homeworks without group_module_id; referencing lesson_id
 * - homework_assignments scoped to homework_id + student_id; unique(homework_id, student_id)
 * - homework_submissions referencing homework_assignment_id NOT NULL UNIQUE
 * - drops legacy columns (users.group_id, moduls table)
 * - NO fake historical data generation
 */
final class m260918_230000_refactor_educational_domain extends Migration
{
    public function up(): bool
    {
        $db = $this->db;
        $this->assertLegacyTablesCanBeReplaced();

        // 1. student_group_memberships
        if ($db->getTableSchema('{{%student_group_memberships}}', true) === null) {
            $this->createTable('{{%student_group_memberships}}', [
                'id' => $this->primaryKey(),
                'student_id' => $this->integer()->notNull(),
                'group_id' => $this->integer()->notNull(),
                'joined_at' => $this->dateTime()->notNull(),
                'left_at' => $this->dateTime()->defaultValue(null),
                'status' => "enum('active','completed','transferred') NOT NULL DEFAULT 'active'",
                'active_student_id' => "int GENERATED ALWAYS AS (if((`status` = 'active'),`student_id`,NULL)) VIRTUAL",
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_sgm_active_student', '{{%student_group_memberships}}', 'active_student_id', true);
            $this->createIndex('idx_sgm_student', '{{%student_group_memberships}}', 'student_id');
            $this->createIndex('idx_sgm_group', '{{%student_group_memberships}}', 'group_id');
            $this->createIndex('idx_sgm_student_status', '{{%student_group_memberships}}', ['student_id', 'status']);
            $this->createIndex('idx_sgm_group_status', '{{%student_group_memberships}}', ['group_id', 'status']);
            $this->createIndex('idx_sgm_interval', '{{%student_group_memberships}}', ['group_id', 'joined_at', 'left_at']);

            $this->addForeignKey('fk_sgm_student', '{{%student_group_memberships}}', 'student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_sgm_group', '{{%student_group_memberships}}', 'group_id', '{{%groups}}', 'id', 'CASCADE', 'CASCADE');

            // Snapshot current membership from users.group_id if it exists
            $usersSchema = $db->getTableSchema('{{%users}}', true);
            if ($usersSchema !== null && isset($usersSchema->columns['group_id'])) {
                $db->createCommand(
                    "INSERT INTO student_group_memberships (student_id, group_id, joined_at, status, created_at, updated_at)
                     SELECT id, group_id, NOW(), 'active', NOW(6), NOW(6)
                     FROM users
                     WHERE group_id IS NOT NULL AND group_id > 0"
                )->execute();
            }
        } else {
            // Ensure active_student_id virtual column exists
            $sgmSchema = $db->getTableSchema('{{%student_group_memberships}}', true);
            if (!isset($sgmSchema->columns['active_student_id'])) {
                $this->execute("ALTER TABLE {{%student_group_memberships}} ADD COLUMN `active_student_id` int GENERATED ALWAYS AS (if((`status` = 'active'),`student_id`,NULL)) VIRTUAL");
                $this->createIndex('uq_sgm_active_student', '{{%student_group_memberships}}', 'active_student_id', true);
            }
        }

        // 2. modules (clean handbook/catalog)
        if ($db->getTableSchema('{{%modules}}', true) === null) {
            $this->createTable('{{%modules}}', [
                'id' => $this->primaryKey(),
                'name' => $this->string(100)->notNull(),
                'description' => $this->text()->defaultValue(null),
                'lessons_count' => $this->integer()->notNull()->defaultValue(8),
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('idx_modules_name', '{{%modules}}', 'name');
        }

        // 3. group_modules
        if ($db->getTableSchema('{{%group_modules}}', true) === null) {
            $this->createTable('{{%group_modules}}', [
                'id' => $this->primaryKey(),
                'group_id' => $this->integer()->notNull(),
                'module_id' => $this->integer()->notNull(),
                'position' => $this->integer()->notNull()->defaultValue(1),
                'status' => "enum('planned','active','completed','cancelled') NOT NULL DEFAULT 'planned'",
                'started_at' => $this->dateTime()->defaultValue(null),
                'finished_at' => $this->dateTime()->defaultValue(null),
                'active_group_id' => "int GENERATED ALWAYS AS (if((`status` = 'active'),`group_id`,NULL)) VIRTUAL",
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_gm_group_position', '{{%group_modules}}', ['group_id', 'position'], true);
            $this->createIndex('uq_gm_active_group', '{{%group_modules}}', 'active_group_id', true);
            $this->createIndex('idx_gm_group', '{{%group_modules}}', 'group_id');
            $this->createIndex('idx_gm_module', '{{%group_modules}}', 'module_id');
            $this->createIndex('idx_gm_group_status', '{{%group_modules}}', ['group_id', 'status']);

            $this->addForeignKey('fk_gm_group', '{{%group_modules}}', 'group_id', '{{%groups}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_gm_module', '{{%group_modules}}', 'module_id', '{{%modules}}', 'id', 'RESTRICT', 'CASCADE');
        } else {
            $gmSchema = $db->getTableSchema('{{%group_modules}}', true);
            if (!isset($gmSchema->columns['active_group_id'])) {
                $this->execute("ALTER TABLE {{%group_modules}} ADD COLUMN `active_group_id` int GENERATED ALWAYS AS (if((`status` = 'active'),`group_id`,NULL)) VIRTUAL");
                $this->createIndex('uq_gm_active_group', '{{%group_modules}}', 'active_group_id', true);
            }
        }

        // 4. lessons (NO group_id!)
        if ($db->getTableSchema('{{%lessons}}', true) === null) {
            $this->createTable('{{%lessons}}', [
                'id' => $this->primaryKey(),
                'group_module_id' => $this->integer()->notNull(),
                'lesson_number' => $this->integer()->notNull(),
                'starts_at' => $this->dateTime()->notNull(),
                'ends_at' => $this->dateTime()->defaultValue(null),
                'tutor_id' => $this->integer()->defaultValue(null),
                'status' => "enum('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled'",
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_lessons_group_module_number', '{{%lessons}}', ['group_module_id', 'lesson_number'], true);
            $this->createIndex('idx_lessons_group_module', '{{%lessons}}', 'group_module_id');
            $this->createIndex('idx_lessons_starts_at', '{{%lessons}}', 'starts_at');
            $this->createIndex('idx_lessons_tutor', '{{%lessons}}', 'tutor_id');

            $this->addForeignKey('fk_lessons_group_module', '{{%lessons}}', 'group_module_id', '{{%group_modules}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_lessons_tutor', '{{%lessons}}', 'tutor_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
        } else {
            $lessonSchema = $db->getTableSchema('{{%lessons}}', true);
            if (isset($lessonSchema->columns['group_id'])) {
                try { $this->dropForeignKey('fk_lessons_group', '{{%lessons}}'); } catch (\Throwable $e) {}
                try { $this->dropIndex('idx_lessons_group', '{{%lessons}}'); } catch (\Throwable $e) {}
                $this->dropColumn('{{%lessons}}', 'group_id');
            }
        }

        // 5. attendance
        if ($db->getTableSchema('{{%attendance}}', true) === null) {
            $this->createTable('{{%attendance}}', [
                'id' => $this->primaryKey(),
                'lesson_id' => $this->integer()->notNull(),
                'student_id' => $this->integer()->notNull(),
                'status' => "enum('present','absent','late','excused') NOT NULL DEFAULT 'present'",
                'additional_cyberon' => $this->integer()->notNull()->defaultValue(0),
                'penalty' => $this->integer()->notNull()->defaultValue(0),
                'penalty_count' => $this->integer()->notNull()->defaultValue(0),
                'cyberon' => $this->integer()->notNull()->defaultValue(0),
                'restorative' => $this->boolean()->notNull()->defaultValue(false),
                'comment' => $this->text()->defaultValue(null),
                'created_by_staff_id' => $this->integer()->defaultValue(null),
                'updated_by_staff_id' => $this->integer()->defaultValue(null),
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_attendance_lesson_student', '{{%attendance}}', ['lesson_id', 'student_id'], true);
            $this->createIndex('idx_attendance_lesson', '{{%attendance}}', 'lesson_id');
            $this->createIndex('idx_attendance_student', '{{%attendance}}', 'student_id');
            $this->createIndex('idx_attendance_created_by', '{{%attendance}}', 'created_by_staff_id');
            $this->createIndex('idx_attendance_updated_by', '{{%attendance}}', 'updated_by_staff_id');

            $this->addForeignKey('fk_attendance_lesson', '{{%attendance}}', 'lesson_id', '{{%lessons}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_attendance_student', '{{%attendance}}', 'student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_attendance_created_by', '{{%attendance}}', 'created_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_attendance_updated_by', '{{%attendance}}', 'updated_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
        } else {
            $attSchema = $db->getTableSchema('{{%attendance}}', true);
            if (isset($attSchema->columns['user_id']) || isset($attSchema->columns['group_id'])) {
                // Drop legacy table and recreate clean
                $this->dropTable('{{%attendance}}');
                $this->createTable('{{%attendance}}', [
                    'id' => $this->primaryKey(),
                    'lesson_id' => $this->integer()->notNull(),
                    'student_id' => $this->integer()->notNull(),
                    'status' => "enum('present','absent','late','excused') NOT NULL DEFAULT 'present'",
                    'additional_cyberon' => $this->integer()->notNull()->defaultValue(0),
                    'penalty' => $this->integer()->notNull()->defaultValue(0),
                    'penalty_count' => $this->integer()->notNull()->defaultValue(0),
                    'cyberon' => $this->integer()->notNull()->defaultValue(0),
                    'restorative' => $this->boolean()->notNull()->defaultValue(false),
                    'comment' => $this->text()->defaultValue(null),
                    'created_by_staff_id' => $this->integer()->defaultValue(null),
                    'updated_by_staff_id' => $this->integer()->defaultValue(null),
                    'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                    'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

                $this->createIndex('uq_attendance_lesson_student', '{{%attendance}}', ['lesson_id', 'student_id'], true);
                $this->createIndex('idx_attendance_lesson', '{{%attendance}}', 'lesson_id');
                $this->createIndex('idx_attendance_student', '{{%attendance}}', 'student_id');
                $this->createIndex('idx_attendance_created_by', '{{%attendance}}', 'created_by_staff_id');
                $this->createIndex('idx_attendance_updated_by', '{{%attendance}}', 'updated_by_staff_id');

                $this->addForeignKey('fk_attendance_lesson', '{{%attendance}}', 'lesson_id', '{{%lessons}}', 'id', 'CASCADE', 'CASCADE');
                $this->addForeignKey('fk_attendance_student', '{{%attendance}}', 'student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE');
                $this->addForeignKey('fk_attendance_created_by', '{{%attendance}}', 'created_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
                $this->addForeignKey('fk_attendance_updated_by', '{{%attendance}}', 'updated_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
            }
        }

        // 6. typing_records (attendance_id + trainer_id)
        $trSchema = $db->getTableSchema('{{%typing_records}}', true);
        if ($trSchema !== null && isset($trSchema->columns['user_id'])) {
            $this->dropTable('{{%typing_records}}');
            $trSchema = null;
        }

        if ($trSchema === null) {
            $this->createTable('{{%typing_records}}', [
                'id' => $this->primaryKey(),
                'attendance_id' => $this->integer()->notNull(),
                'trainer_id' => $this->integer()->notNull(),
                'typing_time' => $this->string(255)->defaultValue(null),
                'typing_speed' => $this->string(255)->defaultValue(null),
                'typing_accuracy' => $this->string(255)->defaultValue(null),
                'typing_typed' => $this->string(255)->defaultValue(null),
                'typed_word' => $this->string(255)->defaultValue(null),
                'created_at' => 'timestamp NULL DEFAULT CURRENT_TIMESTAMP',
                'created_by_staff_id' => $this->integer()->defaultValue(null),
                'updated_by_staff_id' => $this->integer()->defaultValue(null),
                'updated_at' => 'datetime(6) DEFAULT NULL',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('ux_typing_records_attendance_trainer', '{{%typing_records}}', ['attendance_id', 'trainer_id'], true);
            $this->createIndex('idx_typing_records_attendance_id', '{{%typing_records}}', 'attendance_id');
            $this->createIndex('idx_typing_records_trainer_id', '{{%typing_records}}', 'trainer_id');
            $this->createIndex('idx_typing_records_created_by_staff', '{{%typing_records}}', 'created_by_staff_id');
            $this->createIndex('idx_typing_records_updated_by_staff', '{{%typing_records}}', 'updated_by_staff_id');

            $this->addForeignKey('fk_typing_records_attendance_id', '{{%typing_records}}', 'attendance_id', '{{%attendance}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_typing_records_trainer_id', '{{%typing_records}}', 'trainer_id', '{{%trainers}}', 'id', 'RESTRICT', 'CASCADE');
            $this->addForeignKey('fk_typing_records_created_by_staff', '{{%typing_records}}', 'created_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
            $this->addForeignKey('fk_typing_records_updated_by_staff', '{{%typing_records}}', 'updated_by_staff_id', '{{%admins}}', 'id', 'SET NULL', 'CASCADE');
        }

        // 7. homeworks (NO group_module_id, NO group_id)
        $hwSchema = $db->getTableSchema('{{%homeworks}}', true);
        if ($hwSchema !== null && (isset($hwSchema->columns['group_id']) || isset($hwSchema->columns['group_module_id']))) {
            if (isset($hwSchema->columns['group_id'])) {
                try { $this->dropForeignKey('fk_homeworks_group_id', '{{%homeworks}}'); } catch (\Throwable $e) {}
                try { $this->dropForeignKey('fk_homeworks_module_id', '{{%homeworks}}'); } catch (\Throwable $e) {}
                try { $this->dropForeignKey('fk_homeworks_tutor_id', '{{%homeworks}}'); } catch (\Throwable $e) {}
            }
            if (isset($hwSchema->columns['group_module_id'])) {
                try { $this->dropForeignKey('fk_homeworks_group_module', '{{%homeworks}}'); } catch (\Throwable $e) {}
                try { $this->dropIndex('idx_homeworks_group_module', '{{%homeworks}}'); } catch (\Throwable $e) {}
                $this->dropColumn('{{%homeworks}}', 'group_module_id');
            }
            if (isset($hwSchema->columns['group_id'])) {
                $this->dropColumn('{{%homeworks}}', 'group_id');
            }
        } elseif ($hwSchema === null) {
            $this->createTable('{{%homeworks}}', [
                'id' => $this->primaryKey(),
                'lesson_id' => $this->integer()->notNull(),
                'author_id' => $this->integer()->notNull(),
                'title' => $this->string(255)->notNull(),
                'description' => $this->text()->notNull(),
                'deadline_at' => $this->dateTime()->defaultValue(null),
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('idx_homeworks_lesson', '{{%homeworks}}', 'lesson_id');
            $this->createIndex('idx_homeworks_author', '{{%homeworks}}', 'author_id');
            $this->createIndex('idx_homeworks_deadline', '{{%homeworks}}', 'deadline_at');

            $this->addForeignKey('fk_homeworks_lesson', '{{%homeworks}}', 'lesson_id', '{{%lessons}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_homeworks_author', '{{%homeworks}}', 'author_id', '{{%admins}}', 'id', 'RESTRICT', 'CASCADE');
        }

        // 8. homework_assignments
        if ($db->getTableSchema('{{%homework_assignments}}', true) === null) {
            $this->createTable('{{%homework_assignments}}', [
                'id' => $this->primaryKey(),
                'homework_id' => $this->integer()->notNull(),
                'student_id' => $this->integer()->notNull(),
                'assigned_at' => $this->dateTime()->notNull()->defaultExpression('CURRENT_TIMESTAMP'),
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_hwa_homework_student', '{{%homework_assignments}}', ['homework_id', 'student_id'], true);
            $this->createIndex('idx_hwa_homework', '{{%homework_assignments}}', 'homework_id');
            $this->createIndex('idx_hwa_student', '{{%homework_assignments}}', 'student_id');

            $this->addForeignKey('fk_hwa_homework', '{{%homework_assignments}}', 'homework_id', '{{%homeworks}}', 'id', 'CASCADE', 'CASCADE');
            $this->addForeignKey('fk_hwa_student', '{{%homework_assignments}}', 'student_id', '{{%users}}', 'id', 'CASCADE', 'CASCADE');
        }

        // 9. homework_submissions
        $subSchema = $db->getTableSchema('{{%homework_submissions}}', true);
        if ($subSchema !== null && (isset($subSchema->columns['homework_id']) || isset($subSchema->columns['student_id']))) {
            $this->dropTable('{{%homework_submissions}}');
            $subSchema = null;
        }

        if ($subSchema === null) {
            $this->createTable('{{%homework_submissions}}', [
                'id' => $this->primaryKey(),
                'homework_assignment_id' => $this->integer()->notNull(),
                'status' => "enum('not_submitted','submitted','in_review','accepted','revision_required') NOT NULL DEFAULT 'submitted'",
                'content' => $this->text()->defaultValue(null),
                'tutor_comment' => $this->text()->defaultValue(null),
                'submitted_at' => $this->dateTime()->defaultValue(null),
                'checked_at' => $this->dateTime()->defaultValue(null),
                'created_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
                'updated_at' => 'datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)',
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC');

            $this->createIndex('uq_homework_submissions_assignment', '{{%homework_submissions}}', 'homework_assignment_id', true);
            $this->createIndex('idx_homework_submissions_status', '{{%homework_submissions}}', 'status');

            $this->addForeignKey('fk_homework_submissions_assignment', '{{%homework_submissions}}', 'homework_assignment_id', '{{%homework_assignments}}', 'id', 'CASCADE', 'CASCADE');
        }

        // 10. Drop users.group_id and old moduls table
        $usersSchema = $db->getTableSchema('{{%users}}', true);
        if ($usersSchema !== null && isset($usersSchema->columns['group_id'])) {
            try { $this->dropForeignKey('fk_users_group_id', '{{%users}}'); } catch (\Throwable $e) {}
            try { $this->dropForeignKey('fk_users_groupId', '{{%users}}'); } catch (\Throwable $e) {}
            try { $this->dropIndex('fk_users_group_id', '{{%users}}'); } catch (\Throwable $e) {}
            $this->dropColumn('{{%users}}', 'group_id');
        }

        if ($db->getTableSchema('{{%moduls}}', true) !== null) {
            $this->dropTable('{{%moduls}}');
        }

        return true;
    }

    private function assertLegacyTablesCanBeReplaced(): void
    {
        $legacyColumns = [
            'attendance' => ['user_id', 'group_id'],
            'typing_records' => ['user_id'],
            'homework_submissions' => ['homework_id', 'student_id'],
            'moduls' => [],
        ];

        foreach ($legacyColumns as $table => $columns) {
            $schema = $this->db->getTableSchema('{{%' . $table . '}}', true);
            if ($schema === null || ($columns !== [] && !array_intersect($columns, $schema->columnNames))) {
                continue;
            }

            if ((new \yii\db\Query())->from($schema->fullName)->exists($this->db)) {
                throw new RuntimeException("Legacy table $table contains records. Convert its data before applying this migration.");
            }
        }
    }

    public function down(): bool
    {
        echo "The educational domain refactoring is non-reversible.\n";
        return false;
    }
}
