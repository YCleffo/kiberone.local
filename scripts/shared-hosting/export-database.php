<?php

declare(strict_types=1);

require __DIR__ . '/legacy-education.php';

function exportSource(string $backend): PDO
{
    require $backend . '/common/config/env.php';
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
        $definitions = [];
        $foreignKeys = [];
        $lines = preg_split('/\R/', trim($body));
        foreach ($lines as $line) {
            $definition = rtrim(trim($line), ',');
            if (preg_match('/^(?:CONSTRAINT `[^`]+` )?FOREIGN KEY\s/i', $definition)) {
                $foreignKeys[] = $definition;
                continue;
            }
            $definitions[] = $definition;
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
            'foreignKeys' => $foreignKeys,
        ];
    }
    return $tables;
}

function exportInsertRows($stream, PDO $source, string $table, array $columns, iterable $rows): int
{
    $header = '';
    $batch = [];
    $bytes = 0;
    $count = 0;
    foreach ($rows as $row) {
        if ($header === '') {
            $names = array_map('exportQuoteIdentifier', array_keys($row));
            $header = 'INSERT INTO ' . exportQuoteIdentifier($table) . ' (' . implode(', ', $names) . ") VALUES\n";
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
    ] as $version) {
        if (!isset($recorded[$version])) {
            $history[] = ['version' => $version, 'apply_time' => strtotime($snapshot . ' UTC')];
        }
    }
    return $history;
}

function exportDatabase(PDO $source, string $baseline, $stream): array
{
    $ddl = file_get_contents($baseline);
    if ($ddl === false) {
        throw new RuntimeException('The baseline schema could not be read.');
    }
    $tables = exportReadSchema($ddl);
    $archive = exportReadSchema(<<<'SQL'
CREATE TABLE `legacy_education_rows` (
  `source_table` varchar(32) NOT NULL,
  `source_id` bigint unsigned NOT NULL,
  `target_id` bigint unsigned DEFAULT NULL,
  `reason` varchar(32) DEFAULT NULL,
  `source_row` json NOT NULL,
  PRIMARY KEY (`source_table`, `source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `migration` (
  `version` varchar(180) NOT NULL,
  `apply_time` int DEFAULT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    $tables += $archive;
    $from = exportSourceColumns($source);
    $snapshot = $source->query('SELECT UTC_TIMESTAMP()')->fetchAll(PDO::FETCH_COLUMN)[0];
    $converting = isset($from['attendance']['user_id'], $from['users']['group_id'], $from['moduls']);
    $converted = [];
    if ($converting) {
        foreach (['modules', 'group_modules', 'lessons', 'homework_assignments', 'student_group_memberships', 'legacy_education_rows'] as $table) {
            if (isset($from[$table]) && exportHasRows($source, $table)) {
                throw new RuntimeException("Source already has rows in $table alongside the legacy schema.");
            }
        }
        $converted = convertLegacyEducation($source, $snapshot);
        unset($from['users']['group_id'], $from['moduls']);
    }
    foreach (array_diff_key($from, $tables) as $table => $_) {
        if (exportHasRows($source, $table)) {
            throw new RuntimeException("The populated table $table is missing from the destination schema.");
        }
    }
    foreach (array_diff_key($tables, $from, $converted, $archive) as $table => $_) {
        if (!$converting || $table !== 'homework_assignments') {
            throw new RuntimeException("The table $table is missing from the source database.");
        }
    }
    $converted['migration'] = exportMigrationRows($source, isset($from['migration']), $snapshot);

    exportWrite($stream, <<<'SQL'
-- KiberOne database. Import into a new, empty MySQL 8 database.
SET NAMES utf8mb4;
SET @kiberone_sql_mode = @@SESSION.sql_mode;
SET @kiberone_time_zone = @@SESSION.time_zone;
SET @kiberone_fk_checks = @@SESSION.foreign_key_checks;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';
SET SESSION time_zone = '+00:00';

SQL);
    foreach ($tables as $definition) {
        exportWrite($stream, $definition['ddl']);
    }

    exportWrite($stream, "\nSTART TRANSACTION;\n");
    $counts = [];
    foreach ($tables as $table => $definition) {
        $rows = $converted[$table] ?? (isset($from[$table])
            ? exportCopiedRows($source, $table, $from[$table], $definition['columns'])
            : []);
        $counts[$table] = exportInsertRows($stream, $source, $table, $definition['columns'], $rows);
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

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php scripts/shared-hosting/export-database.php <new-database.sql>\n");
    exit(2);
}

$output = $argv[1];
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
        $counts = exportDatabase($source, $backend . '/console/schema/kiberone_baseline.sql', $stream);
    } finally {
        $source->exec('ROLLBACK');
    }
    if (!fflush($stream) || !fclose($stream)) {
        throw new RuntimeException('Could not finalize the database export.');
    }
    if (!rename($partial, $output)) {
        throw new RuntimeException('Could not move the completed export into place.');
    }

    printf("Database exported: %d students, %d group memberships, %d attendance rows, %d typing records.\n",
        $counts['users'], $counts['student_group_memberships'], $counts['attendance'], $counts['typing_records']);
    printf("Legacy source rows retained for reference: %d.\n", $counts['legacy_education_rows']);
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
