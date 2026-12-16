<?php

declare(strict_types=1);

function exportSource(string $backend): PDO
{
    require_once $backend . '/common/config/env.php';
    kiberone_env_bootstrap();

    $dsn = getenv('KIBERONE_DB_DSN_OVERRIDE') ?: getenv('DB_DSN');
    $database = getenv('DB_NAME');
    if (!$dsn && $database) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: 'localhost', getenv('DB_PORT') ?: '3306', $database);
    }
    if (!$dsn || !str_starts_with($dsn, 'mysql:') || !getenv('DB_USERNAME')) {
        throw new RuntimeException('Configure the source MySQL connection in the project .env.');
    }

    $db = new PDO($dsn, (string)getenv('DB_USERNAME'), (string)getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ]);
    $db->exec('SET NAMES utf8mb4');
    $db->exec("SET SESSION time_zone = '+00:00', sql_mode = 'STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION'");
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    return $db;
}

function exportQuoteIdentifier(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function exportSourceColumns(PDO $source): array
{
    $tables = $source->query(<<<'SQL'
SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
SQL)->fetchAll(PDO::FETCH_KEY_PAIR);

    foreach ($tables as $name => $engine) {
        if ($engine !== 'InnoDB') {
            throw new RuntimeException("A consistent MySQL snapshot requires InnoDB for table $name.");
        }
    }

    $columns = array_fill_keys(array_keys($tables), []);
    $query = $source->query(<<<'SQL'
SELECT TABLE_NAME, COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME, ORDINAL_POSITION
SQL);
    foreach ($query as $row) {
        if (isset($columns[$row['TABLE_NAME']]) && !str_contains($row['EXTRA'], ' GENERATED')) {
            $columns[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
        }
    }
    return $columns;
}

function exportReadSchema(string $ddl): array
{
    $count = preg_match_all('/^CREATE TABLE `([a-z_][a-z_0-9]*)` \(\R(.*?)^\)([^;]*);/ms', $ddl, $matches, PREG_SET_ORDER);
    if (!$count || $count !== preg_match_all('/^CREATE TABLE\s/im', $ddl)) {
        throw new RuntimeException('Unsupported table definitions in the baseline schema.');
    }

    $tables = [];
    foreach ($matches as [, $name, $body, $options]) {
        $columns = [];
        $columnDefinitions = [];
        $indexDefinitions = [];
        $definitions = [];
        $foreignKeys = [];
        $lines = preg_split('/\R/', trim($body));
        foreach ($lines as $line) {
            $definition = rtrim(trim($line), ',');
            if ($definition === '') {
                continue;
            }
            if (preg_match('/^(?:CONSTRAINT `[^`]+` )?FOREIGN KEY\s/i', $definition)) {
                $foreignKeys[] = $definition;
                continue;
            }
            $definitions[] = $definition;
            if (preg_match('/^`([^`]+)`\s+/', $definition, $match)) {
                $columnDefinitions[$match[1]] = $definition;
            } elseif (preg_match('/^(?:UNIQUE\s+)?KEY\s+`([^`]+)`/i', $definition, $match)) {
                $indexDefinitions[$match[1]] = $definition;
            }
            if (preg_match('/^`([^`]+)` ([a-z]+)/i', $definition, $match) && !str_contains($definition, ' GENERATED ALWAYS ')) {
                $columns[$match[1]] = [
                    'required' => str_contains($definition, 'NOT NULL') && !preg_match('/\b(?:DEFAULT|AUTO_INCREMENT)\b/', $definition),
                    'binary' => (bool)preg_match('/^(?:varbinary|binary|bit|\w*blob)$/i', $match[2]),
                ];
            }
        }
        $table = exportQuoteIdentifier($name);
        $tables[$name] = [
            'ddl' => "CREATE TABLE $table (\n  " . implode(",\n  ", $definitions) . "\n)$options;\n",
            'columns' => $columns,
            'columnDefinitions' => $columnDefinitions,
            'indexDefinitions' => $indexDefinitions,
            'foreignKeys' => $foreignKeys,
        ];
    }
    return $tables;
}

function exportInsertRows($stream, PDO $source, string $table, array $columns, iterable $rows, bool $ignoreDuplicates = false): int
{
    $header = '';
    $batch = [];
    $bytes = 0;
    $count = 0;
    foreach ($rows as $row) {
        if ($header === '') {
            $names = array_map('exportQuoteIdentifier', array_keys($row));
            $header = 'INSERT ' . ($ignoreDuplicates ? 'IGNORE ' : '') . 'INTO ' . exportQuoteIdentifier($table) . ' (' . implode(', ', $names) . ") VALUES\n";
        }

        $values = [];
        foreach ($row as $column => $value) {
            $values[] = match (true) {
                $value === null => 'NULL',
                is_int($value) => (string)$value,
                $columns[$column]['binary'] => "X'" . bin2hex((string)$value) . "'",
                default => $source->quote((string)$value),
            };
        }
        $tuple = '(' . implode(', ', $values) . ')';
        if ($batch !== [] && ($bytes + strlen($tuple) > 256 * 1024 || count($batch) >= 250)) {
            exportWrite($stream, $header . implode(",\n", $batch) . ";\n");
            $batch = [];
            $bytes = 0;
        }
        $batch[] = $tuple;
        $bytes += strlen($tuple);
        ++$count;
    }
    if ($batch !== []) {
        exportWrite($stream, $header . implode(",\n", $batch) . ";\n");
    }
    return $count;
}

function exportWrite($stream, string $sql): void
{
    if (fwrite($stream, $sql) !== strlen($sql)) {
        throw new RuntimeException('Could not write database.sql.');
    }
}

function exportSqlString(string $value): string
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "''"], $value) . "'";
}

function exportConditionalAlter($stream, string $condition, string $statement): void
{
    exportWrite($stream,
        'SET @kiberone_schema_sql = IF((' . $condition . ') = 0, ' . exportSqlString($statement) . ", 'DO 0');\n" .
        "PREPARE kiberone_schema_stmt FROM @kiberone_schema_sql;\n" .
        "EXECUTE kiberone_schema_stmt;\n" .
        "DEALLOCATE PREPARE kiberone_schema_stmt;\n");
}

function exportSchemaPatches($stream, array $tables): void
{
    exportWrite($stream, "\n-- Add missing columns and indexes to existing tables without changing existing rows.\n");
    foreach ($tables as $table => $definition) {
        foreach ($definition['columnDefinitions'] as $column => $columnDefinition) {
            $condition = 'SELECT COUNT(*) FROM information_schema.COLUMNS'
                . ' WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = ' . exportSqlString($table)
                . ' AND COLUMN_NAME = ' . exportSqlString($column);
            exportConditionalAlter(
                $stream,
                $condition,
                'ALTER TABLE ' . exportQuoteIdentifier($table) . ' ADD COLUMN ' . $columnDefinition
            );
        }
        foreach ($definition['indexDefinitions'] as $index => $indexDefinition) {
            $condition = 'SELECT COUNT(*) FROM information_schema.STATISTICS'
                . ' WHERE TABLE_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = ' . exportSqlString($table)
                . ' AND INDEX_NAME = ' . exportSqlString($index);
            exportConditionalAlter(
                $stream,
                $condition,
                'ALTER TABLE ' . exportQuoteIdentifier($table) . ' ADD ' . $indexDefinition
            );
        }
    }
}

function exportForeignKeyPatches($stream, array $tables): void
{
    exportWrite($stream, "\n-- Add missing foreign keys without changing existing rows.\n");
    foreach ($tables as $table => $definition) {
        foreach ($definition['foreignKeys'] as $foreignKey) {
            if (!preg_match('/^CONSTRAINT `([^`]+)`/i', $foreignKey, $match)) {
                throw new RuntimeException("Unsupported foreign key definition on $table: $foreignKey");
            }
            $condition = 'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS'
                . ' WHERE CONSTRAINT_SCHEMA = DATABASE()'
                . ' AND TABLE_NAME = ' . exportSqlString($table)
                . ' AND CONSTRAINT_NAME = ' . exportSqlString($match[1])
                . " AND CONSTRAINT_TYPE = 'FOREIGN KEY'";
            exportConditionalAlter(
                $stream,
                $condition,
                'ALTER TABLE ' . exportQuoteIdentifier($table) . ' ADD ' . $foreignKey
            );
        }
    }
}

function exportHasRows(PDO $source, string $table): bool
{
    $statement = $source->query('SELECT 1 FROM ' . exportQuoteIdentifier($table) . ' LIMIT 1');
    $result = $statement->fetchColumn() !== false;
    $statement->closeCursor();
    return $result;
}

function exportCopiedRows(PDO $source, string $table, array $from, array $to): iterable
{
    $unmapped = array_diff_key($from, $to);
    $missing = array_filter(array_diff_key($to, $from), static fn (array $column): bool => $column['required']);
    if ($unmapped !== [] || $missing !== []) {
        if (exportHasRows($source, $table)) {
            $differences = implode(', ', array_keys($unmapped + $missing));
            throw new RuntimeException("The populated table $table has unmapped columns: $differences.");
        }
        return [];
    }
    $fields = implode(', ', array_map('exportQuoteIdentifier', array_keys(array_intersect_key($to, $from))));
    return $source->query('SELECT ' . $fields . ' FROM ' . exportQuoteIdentifier($table));
}

function exportMigrationRows(PDO $source, bool $hasHistory, string $snapshot): array
{
    $history = $hasHistory ? $source->query('SELECT version, apply_time FROM migration')->fetchAll() : [];
    $recorded = array_fill_keys(array_column($history, 'version'), true);
    foreach ([
        'm000000_000000_base',
        'm260913_140000_create_current_database_baseline',
        'm260918_230000_refactor_educational_domain',
        'm261214_160000_restore_profile_columns',
        'm261214_180000_drop_storage_device_calls',
        'm261214_190000_cleanup_legacy_tables_and_indexes',
        'm261214_200000_remove_removed_feature_remnants',
        'm261214_210000_remove_device_display_settings',
        'm261215_120000_create_student_typing_results',
        'm261216_120000_create_student_login_links',
    ] as $version) {
        if (!isset($recorded[$version])) {
            $history[] = ['version' => $version, 'apply_time' => strtotime($snapshot . ' UTC')];
        }
    }
    return $history;
}

function exportDatabase(PDO $source, string $baseline, $stream, bool $updateMode = false): array
{
    $ddl = file_get_contents($baseline);
    if ($ddl === false) {
        throw new RuntimeException('The baseline schema could not be read.');
    }
    $tables = exportReadSchema($ddl);
    $tables += exportReadSchema(<<<'SQL'
CREATE TABLE `migration` (
  `version` varchar(180) NOT NULL,
  `apply_time` int DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    $from = exportSourceColumns($source);
    $snapshot = $source->query('SELECT UTC_TIMESTAMP()')->fetchAll(PDO::FETCH_COLUMN)[0];
    foreach (array_diff_key($from, $tables) as $table => $_) {
        if (exportHasRows($source, $table)) {
            throw new RuntimeException("The populated table $table is missing from the destination schema.");
        }
    }
    foreach (array_diff_key($tables, $from) as $table => $_) {
        throw new RuntimeException("The table $table is missing from the source database.");
    }
    $converted = [
        'migration' => exportMigrationRows($source, isset($from['migration']), $snapshot),
    ];

    if ($updateMode) {
        exportWrite($stream, "-- KiberOne database update. Safe to import into an existing MySQL 8 database:\n"
            . "-- creates missing tables, columns, indexes and foreign keys, and inserts only missing rows.\n");
    } else {
        exportWrite($stream, "-- KiberOne database. Import into a new, empty MySQL 8 database.\n");
    }
    exportWrite($stream, <<<'SQL'
SET NAMES utf8mb4;
SET @kiberone_sql_mode = @@SESSION.sql_mode;
SET @kiberone_time_zone = @@SESSION.time_zone;
SET @kiberone_fk_checks = @@SESSION.foreign_key_checks;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';
SET SESSION time_zone = '+00:00';

SQL);
    foreach ($tables as $definition) {
        $tableDdl = $definition['ddl'];
        if ($updateMode) {
            $tableDdl = preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $tableDdl, 1);
        }
        exportWrite($stream, $tableDdl);
    }

    if ($updateMode) {
        exportSchemaPatches($stream, $tables);
        exportWrite($stream, "\nSET SESSION foreign_key_checks = 0;\nSTART TRANSACTION;\n");
    } else {
        exportWrite($stream, "\nSTART TRANSACTION;\n");
    }
    $counts = [];
    foreach ($tables as $table => $definition) {
        $rows = $converted[$table] ?? (isset($from[$table])
            ? exportCopiedRows($source, $table, $from[$table], $definition['columns'])
            : []);
        $counts[$table] = exportInsertRows($stream, $source, $table, $definition['columns'], $rows, $updateMode);
    }

    if ($updateMode) {
        exportWrite($stream, "COMMIT;\nSET SESSION foreign_key_checks = @kiberone_fk_checks;\n");
        exportForeignKeyPatches($stream, $tables);
        exportWrite($stream, "SET SESSION time_zone = @kiberone_time_zone;\nSET SESSION sql_mode = @kiberone_sql_mode;\n");
        return $counts;
    }

    exportWrite($stream, "COMMIT;\nSET SESSION foreign_key_checks = 1;\n");

    // Check existing rows when adding the keys, including references within the same table.
    foreach ($tables as $table => $definition) {
        if ($definition['foreignKeys'] !== []) {
            $clauses = 'ADD ' . implode(",\n  ADD ", $definition['foreignKeys']);
            exportWrite($stream, 'ALTER TABLE ' . exportQuoteIdentifier($table) . "\n  $clauses;\n");
        }
    }
    exportWrite($stream, "SET SESSION foreign_key_checks = @kiberone_fk_checks;\nSET SESSION time_zone = @kiberone_time_zone;\nSET SESSION sql_mode = @kiberone_sql_mode;\n");

    return $counts;
}

$args = array_slice($argv, 1);
$updateMode = in_array('--update', $args, true);
$args = array_values(array_filter($args, static fn (string $arg): bool => $arg !== '--update'));
if (count($args) !== 1) {
    fwrite(STDERR, "Usage: php scripts/shared-hosting/export-database.php <new-database.sql> [--update]\n");
    exit(2);
}

$output = $args[0];
$backend = dirname(__DIR__, 2) . '/KiberOneYii2';
$partial = $output . '.part';
$stream = false;
try {
    if (file_exists($output) || is_link($output)) {
        throw new RuntimeException('The requested SQL file already exists.');
    }
    $stream = fopen($partial, 'xb');
    if ($stream === false) {
        throw new RuntimeException('Could not create the temporary SQL file.');
    }
    chmod($partial, 0600);

    $source = exportSource($backend);
    try {
        $counts = exportDatabase($source, $backend . '/console/schema/kiberone_baseline.sql', $stream, $updateMode);
    } finally {
        $source->exec('ROLLBACK');
    }
    if (!fflush($stream) || !fclose($stream)) {
        throw new RuntimeException('Could not finalize the database export.');
    }
    if (!rename($partial, $output)) {
        throw new RuntimeException('Could not move the completed export into place.');
    }

    printf(
        $updateMode ? "Database update SQL exported: %d students, %d group memberships, %d attendance rows, %d typing records.\n"
            : "Database exported: %d students, %d group memberships, %d attendance rows, %d typing records.\n",
        $counts['users'], $counts['student_group_memberships'], $counts['attendance'], $counts['typing_records']
    );
} catch (Throwable $error) {
    if (is_resource($stream)) {
        fclose($stream);
    }
    if ($stream !== false && is_file($partial)) {
        unlink($partial);
    }
    fwrite(STDERR, $error instanceof PDOException ? "MySQL export failed (SQLSTATE {$error->getCode()}).\n" : $error->getMessage() . "\n");
    exit(1);
}
