<?php

use yii\db\Migration;

/**
 * Creates the complete current KiberOne schema for a new empty database.
 * Existing installations are already at this schema and are only baselined.
 */
final class m260913_140000_create_current_database_baseline extends Migration
{
    public function up(): bool
    {
        $schemaFile = dirname(__DIR__) . '/schema/kiberone_baseline.sql';
        $sql = is_file($schemaFile) ? file_get_contents($schemaFile) : false;
        if (!is_string($sql) || trim($sql) === '') {
            throw new RuntimeException('Baseline schema file is missing or empty: ' . $schemaFile);
        }

        $tables = array_diff($this->db->schema->getTableNames('', true), ['migration']);
        if ($tables !== []) {
            preg_match_all('/^CREATE TABLE `([^`]+)`/m', $sql, $expectedTables);
            $missingTables = array_diff($expectedTables[1], $tables);
            if ($missingTables !== []) {
                throw new RuntimeException('Existing database does not match the KiberOne baseline. Missing tables: '
                    . implode(', ', $missingTables));
            }
            echo "Current KiberOne schema already exists; baseline recorded.\n";
            return true;
        }

        $sql = preg_replace('/\/\*M!999999\\\\- enable the sandbox mode \*\//', '', $sql);
        if (!is_string($sql)) {
            throw new RuntimeException('Unable to normalize baseline schema.');
        }

        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
        if (!is_array($statements)) {
            throw new RuntimeException('Unable to parse baseline schema.');
        }

        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->db->pdo->exec($statement);
            }
        }
        return true;
    }

    public function down(): bool
    {
        echo "The complete database baseline cannot be reverted automatically.\n";
        return false;
    }
}
