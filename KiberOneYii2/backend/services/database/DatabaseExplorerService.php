<?php

namespace backend\services\database;

use Yii;
use yii\db\Connection;
use yii\db\Query;
use yii\web\NotFoundHttpException;

final class DatabaseExplorerService
{
    private const STRING_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext'];
    private const INTEGER_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'year'];
    private const DECIMAL_TYPES = ['decimal', 'numeric', 'float', 'double', 'real'];
    private const DATE_TYPES = ['date', 'datetime', 'timestamp', 'time'];
    private const JSON_TYPES = ['json'];
    private const ENUM_TYPES = ['enum', 'set'];
    private const BINARY_TYPES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit'];

    /** @var Connection */
    private $db;

    /** @var array<int, string>|null */
    private $tableNamesCache;

    /** @var array<string, array{count:int, primary_key:array<int,string>}>|null */
    private $columnSummariesCache;

    /** @var array<string, array<int, array<string, mixed>>> */
    private $columnsCache = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    private $fkCache = [];

    /** @var array<string, array<string, string>> */
    private $fkOptionsCache = [];

    public function __construct(?Connection $db = null)
    {
        $this->db = $db ?? Yii::$app->db;
    }

    /**
     * @return array<int, string>
     */
    public function tableNames(): array
    {
        if ($this->tableNamesCache !== null) {
            return $this->tableNamesCache;
        }

        $names = [];
        try {
            $rows = $this->db->createCommand("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->queryAll();
            foreach ($rows as $row) {
                $value = reset($row);
                if (is_string($value) && $value !== '') {
                    $names[] = $value;
                }
            }
        } catch (\Throwable $exception) {
            $names = array_values($this->db->getSchema()->getTableNames('', true));
        }

        sort($names);
        $this->tableNamesCache = array_values(array_unique($names));

        return $this->tableNamesCache;
    }

    public function hasTable(?string $table): bool
    {
        return is_string($table) && $table !== '' && in_array($table, $this->tableNames(), true);
    }

    public function requireTable(?string $table): string
    {
        if (!$this->hasTable($table)) {
            throw new NotFoundHttpException('Таблица не найдена.');
        }

        return (string)$table;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function tableList(?string $search = null): array
    {
        $statusByName = [];
        try {
            foreach ($this->db->createCommand('SHOW TABLE STATUS')->queryAll() as $status) {
                $name = (string)($status['Name'] ?? '');
                if ($name !== '') {
                    $statusByName[$name] = $status;
                }
            }
        } catch (\Throwable $exception) {
            $statusByName = [];
        }

        $searchLower = mb_strtolower(trim((string)$search), 'UTF-8');
        $summaries = $this->columnSummaries();
        $result = [];
        foreach ($this->tableNames() as $table) {
            $status = $statusByName[$table] ?? [];
            $comment = (string)($status['Comment'] ?? '');
            if ($searchLower !== ''
                && !str_contains(mb_strtolower($table, 'UTF-8'), $searchLower)
                && !str_contains(mb_strtolower($comment, 'UTF-8'), $searchLower)
            ) {
                continue;
            }

            if (array_key_exists('Rows', $status) && $status['Rows'] !== null) {
                $rowCount = (int)$status['Rows'];
            } else {
                $rowCount = null;
                try {
                    $rowCount = (int)(new Query())->from($table)->count('*', $this->db);
                } catch (\Throwable $exception) {
                    $rowCount = null;
                }
            }

            if (isset($summaries[$table])) {
                $columnsCount = (int)$summaries[$table]['count'];
                $pk = $summaries[$table]['primary_key'];
            } else {
                $columns = $this->columns($table);
                $pk = [];
                foreach ($columns as $column) {
                    if (!empty($column['primaryKey'])) {
                        $pk[] = (string)$column['name'];
                    }
                }
                $columnsCount = count($columns);
            }

            $result[] = [
                'name' => $table,
                'rows' => $rowCount,
                'columns_count' => $columnsCount,
                'size_bytes' => (int)($status['Data_length'] ?? 0) + (int)($status['Index_length'] ?? 0),
                'engine' => (string)($status['Engine'] ?? ''),
                'collation' => (string)($status['Collation'] ?? ''),
                'comment' => $comment,
                'primary_key' => $pk,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, array{count:int, primary_key:array<int,string>}>
     */
    private function columnSummaries(): array
    {
        if ($this->columnSummariesCache !== null) {
            return $this->columnSummariesCache;
        }

        $summaries = [];
        try {
            $rows = $this->db->createCommand(
                'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_KEY
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                 ORDER BY TABLE_NAME, ORDINAL_POSITION'
            )->queryAll();
            foreach ($rows as $row) {
                $table = (string)($row['TABLE_NAME'] ?? '');
                $column = (string)($row['COLUMN_NAME'] ?? '');
                if ($table === '' || $column === '') {
                    continue;
                }
                if (!isset($summaries[$table])) {
                    $summaries[$table] = ['count' => 0, 'primary_key' => []];
                }
                $summaries[$table]['count']++;
                if ((string)($row['COLUMN_KEY'] ?? '') === 'PRI') {
                    $summaries[$table]['primary_key'][] = $column;
                }
            }
        } catch (\Throwable $exception) {
            $summaries = [];
        }

        $this->columnSummariesCache = $summaries;

        return $this->columnSummariesCache;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function columns(string $table): array
    {
        if (isset($this->columnsCache[$table])) {
            return $this->columnsCache[$table];
        }

        $schema = $this->db->getSchema()->getTableSchema($table, false);
        if ($schema === null) {
            $schema = $this->db->getSchema()->getTableSchema($table, true);
        }
        if ($schema === null) {
            throw new NotFoundHttpException('Таблица не найдена.');
        }

        $fullColumns = [];
        try {
            foreach ($this->db->createCommand('SHOW FULL COLUMNS FROM ' . $this->db->quoteTableName($table))->queryAll() as $row) {
                $fullColumns[(string)$row['Field']] = $row;
            }
        } catch (\Throwable $exception) {
            $fullColumns = [];
        }

        $columns = [];
        foreach ($schema->columns as $name => $columnSchema) {
            $full = $fullColumns[$name] ?? [];
            $fullType = (string)($full['Type'] ?? $columnSchema->dbType);
            $baseType = strtolower((string)(preg_match('/^([a-z]+)/i', $fullType, $matches) ? $matches[1] : $columnSchema->dbType));
            $extra = (string)($full['Extra'] ?? '');
            $isGenerated = stripos($extra, 'VIRTUAL GENERATED') !== false
                || stripos($extra, 'STORED GENERATED') !== false
                || (stripos($extra, 'GENERATED') !== false && stripos($extra, 'DEFAULT_GENERATED') === false);
            $defaultGenerated = stripos($extra, 'DEFAULT_GENERATED') !== false;
            $autoIncrement = stripos($extra, 'auto_increment') !== false;
            $category = $this->categoryForType($baseType);
            $default = array_key_exists('Default', $full) ? $full['Default'] : $columnSchema->defaultValue;
            $default = $default === null ? null : (string)$default;

            $columns[] = [
                'name' => $name,
                'dbType' => $fullType !== '' ? $fullType : (string)$columnSchema->dbType,
                'baseType' => $baseType,
                'category' => $category,
                'allowNull' => (bool)$columnSchema->allowNull,
                'default' => $default,
                'autoIncrement' => $autoIncrement,
                'generated' => $isGenerated,
                'defaultGenerated' => $defaultGenerated,
                'onUpdate' => stripos($extra, 'on update') !== false,
                'unsigned' => (bool)$columnSchema->unsigned,
                'size' => $columnSchema->size,
                'precision' => $columnSchema->precision,
                'scale' => $columnSchema->scale,
                'enumValues' => is_array($columnSchema->enumValues) ? $columnSchema->enumValues : [],
                'comment' => (string)($full['Comment'] ?? $columnSchema->comment ?? ''),
                'extra' => $extra,
                'primaryKey' => in_array($name, $schema->primaryKey, true),
                'collation' => (string)($full['Collation'] ?? ''),
            ];
        }

        $this->columnsCache[$table] = $columns;

        return $columns;
    }

    /**
     * @return array<int, string>
     */
    public function primaryKeyColumns(string $table): array
    {
        $pk = [];
        foreach ($this->columns($table) as $column) {
            if (!empty($column['primaryKey'])) {
                $pk[] = (string)$column['name'];
            }
        }

        return $pk;
    }

    public function isEditable(array $column): bool
    {
        return empty($column['generated']) && empty($column['autoIncrement']);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function encodeRowId(string $table, array $row): string
    {
        $payload = [];
        foreach ($this->primaryKeyColumns($table) as $column) {
            if (!array_key_exists($column, $row)) {
                throw new \RuntimeException('В строке отсутствует первичный ключ.');
            }
            $payload[$column] = $row[$column];
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('Не удалось закодировать первичный ключ.');
        }

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeRowId(string $table, string $token): array
    {
        $token = trim($token);
        if ($token === '') {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        $padded = strtr($token, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $json = base64_decode($padded, true);
        if ($json === false) {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            throw new NotFoundHttpException('Запись не найдена.');
        }

        $primaryKey = $this->primaryKeyColumns($table);
        if ($primaryKey === []) {
            throw new NotFoundHttpException('Запись не найдена.');
        }

        $pk = [];
        foreach ($primaryKey as $column) {
            if (!array_key_exists($column, $payload) || !is_scalar($payload[$column]) || $payload[$column] === null) {
                throw new NotFoundHttpException('Запись не найдена.');
            }
            $pk[$column] = $payload[$column];
        }

        return $pk;
    }

    /**
     * @return array<string, mixed>
     */
    public function findRow(string $table, string $token): array
    {
        $condition = $this->decodeRowId($table, $token);
        /** @var array<string, mixed>|false $row */
        $row = (new Query())->from($table)->where($condition)->one($this->db);
        if (!is_array($row)) {
            throw new NotFoundHttpException('Запись не найдена.');
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $pkValues
     * @return array<string, mixed>|null
     */
    public function findRowByPk(string $table, array $pkValues): ?array
    {
        $condition = [];
        foreach ($this->primaryKeyColumns($table) as $column) {
            if (!array_key_exists($column, $pkValues)) {
                return null;
            }
            $condition[$column] = $pkValues[$column];
        }
        if ($condition === []) {
            return null;
        }
        /** @var array<string, mixed>|false $row */
        $row = (new Query())->from($table)->where($condition)->one($this->db);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, string>
     */
    public function defaultInputValues(string $table): array
    {
        $values = [];
        foreach ($this->columns($table) as $column) {
            if (!$this->isEditable($column) || $column['defaultGenerated']) {
                $values[$column['name']] = '';
                continue;
            }
            $values[$column['name']] = $column['default'] !== null ? (string)$column['default'] : '';
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existingRow
     * @return array{data: array<string, mixed>, errors: array<string, string>}
     */
    public function prepareRowData(string $table, array $input, bool $isUpdate, ?array $existingRow = null): array
    {
        $data = [];
        $errors = [];

        foreach ($this->columns($table) as $column) {
            $name = (string)$column['name'];
            if (!$this->isEditable($column)) {
                continue;
            }
            if (!array_key_exists($name, $input)) {
                continue;
            }
            $rawValue = $input[$name];
            if (is_array($rawValue)) {
                $errors[$name] = 'Некорректное значение.';
                continue;
            }
            $raw = $rawValue === null ? '' : (string)$rawValue;

            if ($raw === '') {
                if ($column['allowNull']) {
                    $data[$name] = null;
                    continue;
                }
                if (!$isUpdate && ($column['default'] !== null || $column['defaultGenerated'])) {
                    continue;
                }
                if ($column['defaultGenerated']) {
                    continue;
                }
                if (in_array($column['category'], ['string', 'binary'], true)) {
                    $data[$name] = '';
                    continue;
                }
                $errors[$name] = 'Поле обязательно для заполнения.';
                continue;
            }

            $value = $raw;
            $category = $column['category'];
            if (in_array($category, ['integer', 'decimal'], true)) {
                $value = trim($raw);
                if ($category === 'integer' && !preg_match('/^[+-]?\d+$/', $value)) {
                    $errors[$name] = 'Введите целое число.';
                    continue;
                }
                if ($category === 'decimal' && !preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $value)) {
                    $errors[$name] = 'Введите число.';
                    continue;
                }
                if (!empty($column['unsigned']) && str_starts_with($value, '-')) {
                    $errors[$name] = 'Значение не может быть отрицательным.';
                    continue;
                }
            } elseif (in_array($category, ['date', 'datetime', 'time'], true)) {
                $value = trim($raw);
                $baseType = $column['baseType'];
                if (in_array($baseType, ['datetime', 'timestamp'], true)) {
                    $value = str_replace('T', ' ', $value);
                    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?$/', $value)) {
                        $errors[$name] = 'Введите дату и время в формате ГГГГ-ММ-ДД ЧЧ:ММ:СС.';
                        continue;
                    }
                } elseif ($baseType === 'date') {
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                        $errors[$name] = 'Введите дату в формате ГГГГ-ММ-ДД.';
                        continue;
                    }
                } elseif (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value)) {
                    $errors[$name] = 'Введите время в формате ЧЧ:ММ:СС.';
                    continue;
                }
            } elseif ($category === 'enum') {
                if (!in_array($raw, $column['enumValues'], true)) {
                    $errors[$name] = 'Выберите значение из списка.';
                    continue;
                }
            } elseif ($category === 'json') {
                json_decode($raw);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errors[$name] = 'Некорректный JSON: ' . json_last_error_msg();
                    continue;
                }
            } elseif ($category === 'string') {
                $maxLength = (int)($column['size'] ?? 0);
                if ($maxLength > 0 && mb_strlen($raw, 'UTF-8') > $maxLength) {
                    $errors[$name] = 'Максимальная длина: ' . $maxLength . ' символов.';
                    continue;
                }
            }

            $data[$name] = $value;
        }

        if ($data === [] && $errors === []) {
            $errors['__row'] = 'Нет данных для сохранения.';
        }

        return ['data' => $data, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $originalRow
     * @return array<string, mixed>|null
     */
    public function findSavedRow(string $table, array $data, array $originalRow = []): ?array
    {
        $pkValues = [];
        foreach ($this->primaryKeyColumns($table) as $column) {
            if (array_key_exists($column, $data)) {
                $pkValues[$column] = $data[$column];
            } elseif (array_key_exists($column, $originalRow)) {
                $pkValues[$column] = $originalRow[$column];
            } elseif (count($this->primaryKeyColumns($table)) === 1) {
                $columnInfo = $this->columnByName($table, $column);
                if ($columnInfo !== null && !empty($columnInfo['autoIncrement'])) {
                    $pkValues[$column] = $this->db->getLastInsertID();
                }
            }
        }

        return $this->findRowByPk($table, $pkValues);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function foreignKeys(string $table): array
    {
        if (isset($this->fkCache[$table])) {
            return $this->fkCache[$table];
        }

        $map = [];
        try {
            $rows = $this->db->createCommand(
                'SELECT COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND REFERENCED_TABLE_NAME IS NOT NULL
                 ORDER BY ORDINAL_POSITION',
                [':table' => $table]
            )->queryAll();
            foreach ($rows as $row) {
                $column = (string)$row['COLUMN_NAME'];
                $map[$column] = [
                    'column' => $column,
                    'table' => (string)$row['REFERENCED_TABLE_NAME'],
                    'ref_column' => (string)$row['REFERENCED_COLUMN_NAME'],
                    'constraint' => (string)$row['CONSTRAINT_NAME'],
                ];
            }
        } catch (\Throwable $exception) {
            $map = [];
        }

        $this->fkCache[$table] = $map;

        return $map;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function foreignKeyOptions(array $foreignKey): array
    {
        $refTable = (string)$foreignKey['table'];
        $refColumn = (string)$foreignKey['ref_column'];
        $cacheKey = $refTable . '.' . $refColumn;
        if (isset($this->fkOptionsCache[$cacheKey])) {
            return $this->fkOptionsCache[$cacheKey];
        }

        if (!$this->hasTable($refTable)) {
            return [];
        }

        $refColumns = [];
        foreach ($this->columns($refTable) as $column) {
            $refColumns[(string)$column['name']] = $column;
        }
        if (!isset($refColumns[$refColumn])) {
            return [];
        }

        $labelColumn = null;
        foreach (['name', 'title', 'label', 'email', 'version', 'bucket_key', 'original_name', 'file_name'] as $candidate) {
            if (isset($refColumns[$candidate])) {
                $labelColumn = $candidate;
                break;
            }
        }
        $hasPersonName = isset($refColumns['first_name']) || isset($refColumns['last_name']);

        $select = [$refColumn];
        if ($labelColumn !== null && $labelColumn !== $refColumn) {
            $select[] = $labelColumn;
        }
        foreach (['first_name', 'last_name', 'email'] as $personColumn) {
            if ($hasPersonName && isset($refColumns[$personColumn]) && !in_array($personColumn, $select, true)) {
                $select[] = $personColumn;
            }
        }

        $options = [];
        try {
            $rows = (new Query())->select(array_values(array_unique($select)))->from($refTable)->limit(2000)->all($this->db);
            foreach ($rows as $row) {
                $id = (string)($row[$refColumn] ?? '');
                if ($id === '' && !array_key_exists($refColumn, $row)) {
                    continue;
                }
                $labelParts = [];
                if ($hasPersonName) {
                    $fullName = trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
                    if ($fullName !== '') {
                        $labelParts[] = $fullName;
                    }
                    if (!empty($row['email'])) {
                        $labelParts[] = (string)$row['email'];
                    }
                } elseif ($labelColumn !== null && isset($row[$labelColumn]) && (string)$row[$labelColumn] !== '') {
                    $labelParts[] = (string)$row[$labelColumn];
                }
                $label = implode(' · ', $labelParts);
                $options[$id] = '#' . $id . ($label !== '' ? ' — ' . $label : '');
            }
        } catch (\Throwable $exception) {
            $options = [];
        }

        $this->fkOptionsCache[$cacheKey] = $options;

        return $options;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function indexes(string $table): array
    {
        $indexes = [];
        try {
            foreach ($this->db->createCommand('SHOW INDEX FROM ' . $this->db->quoteTableName($table))->queryAll() as $row) {
                $name = (string)$row['Key_name'];
                if (!isset($indexes[$name])) {
                    $indexes[$name] = [
                        'name' => $name,
                        'unique' => empty($row['Non_unique']),
                        'primary' => $name === 'PRIMARY',
                        'columns' => [],
                    ];
                }
                $indexes[$name]['columns'][] = (string)$row['Column_name'];
            }
        } catch (\Throwable $exception) {
            $indexes = [];
        }

        return array_values($indexes);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function searchableColumns(string $table): array
    {
        $result = [];
        foreach ($this->columns($table) as $column) {
            if (in_array($column['category'], ['string', 'integer', 'decimal', 'date', 'datetime', 'enum', 'json'], true)) {
                $result[] = $column;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $params
     * @return array{query: Query, search: string, search_column: string, sort: string, dir: string, page: int, page_size: int}
     */
    public function buildListQuery(string $table, array $params): array
    {
        $columns = $this->columns($table);
        $columnNames = array_map(static fn(array $column): string => (string)$column['name'], $columns);
        $search = trim((string)($params['q'] ?? $params['search'] ?? ''));
        $searchColumn = (string)($params['column'] ?? '');
        if ($searchColumn !== '' && !in_array($searchColumn, $columnNames, true)) {
            $searchColumn = '';
        }

        $sort = (string)($params['sort'] ?? '');
        if ($sort !== '' && !in_array($sort, $columnNames, true)) {
            $sort = '';
        }
        $dir = strtolower((string)($params['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($sort === '') {
            $pk = $this->primaryKeyColumns($table);
            $sort = $pk[0] ?? ($columnNames[0] ?? 'id');
            $dir = 'asc';
        }

        $page = max(1, (int)($params['page'] ?? 1));
        $pageSize = (int)($params['pageSize'] ?? 50);
        if ($pageSize <= 0) {
            $pageSize = 50;
        }
        $pageSize = min($pageSize, 500);

        $query = (new Query())->from($table);
        if ($search !== '') {
            $likeColumns = [];
            if ($searchColumn !== '') {
                $likeColumns[] = $searchColumn;
            } else {
                foreach ($this->searchableColumns($table) as $column) {
                    $likeColumns[] = (string)$column['name'];
                }
            }
            if ($likeColumns !== []) {
                $condition = ['or'];
                foreach ($likeColumns as $likeColumn) {
                    $condition[] = ['like', $likeColumn, $search];
                }
                $query->andWhere($condition);
            }
        }

        $query->orderBy([$sort => $dir === 'desc' ? SORT_DESC : SORT_ASC]);
        if (count($this->primaryKeyColumns($table)) > 1) {
            foreach ($this->primaryKeyColumns($table) as $pkColumn) {
                if ($pkColumn !== $sort) {
                    $query->addOrderBy([$pkColumn => SORT_ASC]);
                }
            }
        }

        return [
            'query' => $query,
            'search' => $search,
            'search_column' => $searchColumn,
            'sort' => $sort,
            'dir' => $dir,
            'page' => $page,
            'page_size' => $pageSize,
        ];
    }

    /**
     * @param array<string, mixed> $column
     */
    public function formatCellValue(mixed $value, array $column): array
    {
        if ($value === null) {
            return ['text' => 'NULL', 'is_null' => true, 'truncated' => false];
        }
        $string = (string)$value;
        if ($string === '') {
            return ['text' => '—', 'is_null' => false, 'empty' => true, 'truncated' => false];
        }
        $truncated = false;
        if (mb_strlen($string, 'UTF-8') > 90) {
            $string = mb_substr($string, 0, 90, 'UTF-8') . '…';
            $truncated = true;
        }

        return ['text' => $string, 'is_null' => false, 'empty' => false, 'truncated' => $truncated];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function columnByName(string $table, string $name): ?array
    {
        foreach ($this->columns($table) as $column) {
            if ($column['name'] === $name) {
                return $column;
            }
        }

        return null;
    }

    private function categoryForType(string $baseType): string
    {
        if (in_array($baseType, self::STRING_TYPES, true)) {
            return 'string';
        }
        if (in_array($baseType, self::INTEGER_TYPES, true)) {
            return 'integer';
        }
        if (in_array($baseType, self::DECIMAL_TYPES, true)) {
            return 'decimal';
        }
        if (in_array($baseType, self::DATE_TYPES, true)) {
            return $baseType === 'time' ? 'time' : 'datetime';
        }
        if (in_array($baseType, self::JSON_TYPES, true)) {
            return 'json';
        }
        if (in_array($baseType, self::ENUM_TYPES, true)) {
            return 'enum';
        }
        if (in_array($baseType, self::BINARY_TYPES, true)) {
            return 'binary';
        }

        return 'string';
    }
}
