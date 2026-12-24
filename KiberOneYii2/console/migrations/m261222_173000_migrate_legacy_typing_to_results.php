<?php

use yii\db\Migration;

/**
 * Перенос рекордов печати из легаси-таблицы typing_records (привязанных к
 * посещаемости) в новую таблицу student_typing_results и удаление легаси:
 * typing_records + справочник тренажёров trainers.
 *
 * Маппинг:
 *  - student_id берётся из посещаемости ученика;
 *  - practice_date — дата занятия, иначе дата создания легаси-записи;
 *  - wpm/raw_wpm — числовое начало typing_speed, accuracy — из typing_accuracy;
 *  - language выводится из названия/значения тренажёра (ru -> ru, иначе en);
 *  - created_at сохраняется из легаси-записи.
 *
 * Откат невозможен: исходные данные живут только в новой таблице (бэкап базы сделан вручную).
 */
final class m261222_173000_migrate_legacy_typing_to_results extends Migration
{
    public function up(): bool
    {
        $schema = $this->db->getSchema();

        if ($schema->getTableSchema('{{%typing_records}}', true) === null
            || $schema->getTableSchema('{{%trainers}}', true) === null
            || $schema->getTableSchema('{{%student_typing_results}}', true) === null) {
            return true;
        }

        $rows = (new \yii\db\Query())
            ->select([
                'legacy_id' => 'typing_records.id',
                'student_id' => 'attendance.student_id',
                'practice_date' => 'COALESCE(DATE(lessons.starts_at), DATE(attendance.created_at))',
                'typing_speed' => 'typing_records.typing_speed',
                'typing_accuracy' => 'typing_records.typing_accuracy',
                'trainer_name' => 'trainers.name',
                'trainer_value' => 'trainers.value',
                'created_at' => 'typing_records.created_at',
            ])
            ->from(['typing_records' => '{{%typing_records}}'])
            ->innerJoin(['attendance' => '{{%attendance}}'], 'attendance.id = typing_records.attendance_id')
            ->leftJoin(['lessons' => '{{%lessons}}'], 'lessons.id = attendance.lesson_id')
            ->leftJoin(['trainers' => '{{%trainers}}'], 'trainers.id = typing_records.trainer_id')
            ->all($this->db);

        $now = date('Y-m-d H:i:s');
        $alreadyMigrated = $this->db->createCommand(
            'SELECT COUNT(*) FROM ' . $this->db->quoteTableName('{{%student_typing_results}}')
            . " WHERE attempt_id LIKE 'legacy-%'"
        )->queryScalar() > 0;

        $columns = [
            'student_id',
            'practice_date',
            'wpm',
            'raw_wpm',
            'accuracy',
            'consistency',
            'errors',
            'corrections',
            'elapsed_ms',
            'mode',
            'language',
            'words',
            'chars',
            'created_at',
            'attempt_id',
        ];

        if (!$alreadyMigrated) {
            foreach (array_chunk($rows, 200) as $chunk) {
                $placeholders = [];
                $params = [];

                foreach ($chunk as $index => $row) {
                    $studentId = (int)($row['student_id'] ?? 0);
                    if ($studentId <= 0) {
                        continue;
                    }

                    $wpm = $this->leadingNumber($row['typing_speed'] ?? null);
                    $rowValues = [
                        'student_id' => $studentId,
                        'practice_date' => $row['practice_date'] ?: date('Y-m-d', strtotime((string)($row['created_at'] ?? $now))),
                        'wpm' => $wpm,
                        'raw_wpm' => $wpm,
                        'accuracy' => $this->leadingNumber($row['typing_accuracy'] ?? null),
                        'consistency' => 0,
                        'errors' => 0,
                        'corrections' => 0,
                        'elapsed_ms' => 0,
                        'mode' => 'time',
                        'language' => $this->detectLanguage($row['trainer_name'] ?? null, $row['trainer_value'] ?? null),
                        'words' => 0,
                        'chars' => 0,
                        'created_at' => $row['created_at'] ?: $now,
                        'attempt_id' => 'legacy-' . (int)($row['legacy_id'] ?? 0),
                    ];

                    $sets = [];
                    foreach ($columns as $column) {
                        $key = $column . '_' . $index;
                        $sets[] = ':' . $key;
                        $params[$key] = $rowValues[$column];
                    }

                    $placeholders[] = '(' . implode(', ', $sets) . ')';
                }

                if ($placeholders === []) {
                    continue;
                }

                $quotedColumns = array_map(
                    fn (string $column): string => $this->db->quoteColumnName($column),
                    $columns
                );

                $this->db->createCommand(
                    'INSERT INTO ' . $this->db->quoteTableName('{{%student_typing_results}}')
                    . ' (' . implode(', ', $quotedColumns) . ')'
                    . ' VALUES ' . implode(', ', $placeholders),
                    $params
                )->execute();
            }
        }

        $schema = $this->db->getSchema();
        if ($schema->getTableSchema('{{%typing_records}}', true) !== null) {
            $this->dropTable('{{%typing_records}}');
        }
        if ($schema->getTableSchema('{{%trainers}}', true) !== null) {
            $this->dropTable('{{%trainers}}');
        }

        return true;
    }

    public function down(): bool
    {
        return false;
    }

    private function leadingNumber(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float)$value;
        }

        $match = preg_match('/^-?\d+(\.\d+)?/', trim((string)$value), $matches) ? $matches[0] : '0';

        return (float)$match;
    }

    private function detectLanguage(mixed $name, mixed $value): string
    {
        $haystack = mb_strtolower(trim((string)$name . ' ' . (string)$value));

        return str_contains($haystack, 'ru') ? 'ru' : 'en';
    }
}