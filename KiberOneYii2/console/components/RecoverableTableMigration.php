<?php

namespace console\components;

use RuntimeException;
use yii\db\Migration;
use yii\helpers\ArrayHelper;

/**
 * Completes table creation after interrupted MySQL DDL without dropping existing data.
 */
abstract class RecoverableTableMigration extends Migration
{
    protected function ensureTable(string $table, array $columns, array $indexes, array $foreignKeys, array $primaryKey = ['id']): void
    {
        $schema = $this->db->getSchema();
        $tableSchema = $schema->getTableSchema($table, true);
        if ($tableSchema === null) {
            $this->createTable(
                $table,
                $columns,
                'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC'
            );
            $tableSchema = $schema->getTableSchema($table, true);
        }

        $missing = array_diff(array_keys($columns), array_keys($tableSchema->columns));
        if ($missing !== [] || $tableSchema->primaryKey !== $primaryKey) {
            throw new RuntimeException(
                'Несовместимая структура таблицы ' . $tableSchema->name
                . ($missing === [] ? ': отсутствует ожидаемый первичный ключ.'
                    : ': отсутствуют колонки ' . implode(', ', $missing) . '.')
            );
        }

        $existingIndexes = ArrayHelper::index($schema->getTableIndexes($table, true), 'name');
        foreach ($indexes as $name => [$indexColumns, $unique]) {
            $existing = $existingIndexes[$name] ?? null;
            if ($existing === null) {
                $this->createIndex($name, $table, $indexColumns, $unique);
            } elseif ($existing->columnNames !== $indexColumns || $existing->isUnique !== $unique) {
                throw new RuntimeException('Несовместимый индекс ' . $name . ' в таблице ' . $tableSchema->name . '.');
            }
        }

        $existingForeignKeys = ArrayHelper::index($schema->getTableForeignKeys($table, true), 'name');
        foreach ($foreignKeys as $name => [$column, $foreignTable, $foreignColumn, $onDelete, $onUpdate]) {
            $existing = $existingForeignKeys[$name] ?? null;
            if ($existing === null) {
                $this->addForeignKey($name, $table, $column, $foreignTable, $foreignColumn, $onDelete, $onUpdate);
            } elseif (
                $existing->columnNames !== [$column]
                || $existing->foreignTableName !== $schema->getRawTableName($foreignTable)
                || $existing->foreignSchemaName !== null
                || $existing->foreignColumnNames !== [$foreignColumn]
                || $existing->onDelete !== $onDelete
                || $existing->onUpdate !== $onUpdate
            ) {
                throw new RuntimeException('Несовместимый внешний ключ ' . $name . ' в таблице ' . $tableSchema->name . '.');
            }
        }
    }
}
