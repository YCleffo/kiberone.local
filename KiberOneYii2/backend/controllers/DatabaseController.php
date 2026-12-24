<?php

namespace backend\controllers;

use backend\services\settings\AdminPanelPreferences;
use backend\services\audit\AuditService;
use backend\services\database\DatabaseExplorerService;
use backend\services\csv\CsvValueSanitizer;
use Yii;
use yii\data\ArrayDataProvider;
use yii\db\Exception as DbException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Универсальный CRUD-браузер по всем таблицам базы данных.
 */
final class DatabaseController extends AdminWebController
{
    /** @var DatabaseExplorerService */
    private $service;

    public function init(): void
    {
        parent::init();
        $this->service = new DatabaseExplorerService();
    }

    public function actionIndex(): string
    {
        $search = trim((string)Yii::$app->request->get('q', ''));
        $tables = $this->service->tableList($search);

        // Пагинация списка таблиц как в остальных гридах: pageSize из настроек.
        $pageSize = $this->resolvePageSize();
        $totalCount = count($tables);
        $totalPages = max(1, (int)ceil($totalCount / $pageSize));
        $page = min(max(1, (int)Yii::$app->request->get('page', 1)), $totalPages);
        $pagerProvider = new ArrayDataProvider([
            'allModels' => array_slice($tables, ($page - 1) * $pageSize, $pageSize),
            'pagination' => ['pageSize' => $pageSize],
        ]);
        $pagerProvider->pagination->totalCount = $totalCount;
        $pagerProvider->pagination->page = $page - 1;

        $database = ['name' => '', 'version' => '', 'size_bytes' => 0, 'tables_count' => 0];
        try {
            $row = Yii::$app->db->createCommand(
                'SELECT VERSION() AS version, DATABASE() AS db_name'
            )->queryOne();
            $sizeRow = Yii::$app->db->createCommand(
                "SELECT COUNT(*) AS tables_count,
                        COALESCE(SUM(data_length + index_length), 0) AS size_bytes
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
            )->queryOne();
            $database = [
                'name' => (string)($row['db_name'] ?? ''),
                'version' => (string)($row['version'] ?? ''),
                'size_bytes' => (int)($sizeRow['size_bytes'] ?? 0),
                'tables_count' => (int)($sizeRow['tables_count'] ?? 0),
            ];
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'database_index_stats_failed', 'error' => $exception->getMessage()], __METHOD__);
        }

        return $this->render('index', [
            'tables' => array_slice($tables, ($page - 1) * $pageSize, $pageSize),
            'search' => $search,
            'database' => $database,
            'pagerProvider' => $pagerProvider,
        ]);
    }

    /**
     * @param string|null $table
     */
    public function actionRows($table = null): string
    {
        $table = $this->service->requireTable($table);
        $columns = $this->service->columns($table);
        $pk = $this->service->primaryKeyColumns($table);
        $pageSize = $this->resolvePageSize();

        $queryParams = array_merge(Yii::$app->request->get(), ['pageSize' => $pageSize]);
        $list = $this->service->buildListQuery($table, $queryParams);
        $query = $list['query'];

        $total = (int)(clone $query)->count('*', Yii::$app->db);
        $totalPages = max(1, (int)ceil($total / $list['page_size']));
        $page = min($list['page'], $totalPages);
        $rows = $query->limit($list['page_size'])->offset(($page - 1) * $list['page_size'])->all(Yii::$app->db);

        $preparedRows = [];
        foreach ($rows as $row) {
            $token = $pk !== [] ? $this->service->encodeRowId($table, $row) : '';
            $cells = [];
            foreach ($columns as $column) {
                $cells[$column['name']] = [
                    'raw' => $row[$column['name']] ?? null,
                    'display' => $this->service->formatCellValue($row[$column['name']] ?? null, $column),
                ];
            }
            $preparedRows[] = [
                'token' => $token,
                'row' => $row,
                'cells' => $cells,
            ];
        }

        $pagerProvider = new ArrayDataProvider([
            'allModels' => $preparedRows,
            'pagination' => ['pageSize' => $list['page_size']],
        ]);
        $pagerProvider->pagination->totalCount = $total;
        $pagerProvider->pagination->page = $page - 1;

        return $this->render('rows', [
            'table' => $table,
            'columns' => $columns,
            'pk' => $pk,
            'rows' => $preparedRows,
            'total' => $total,
            'page' => $page,
            'pageSize' => $list['page_size'],
            'totalPages' => $totalPages,
            'pagerProvider' => $pagerProvider,
            'search' => $list['search'],
            'searchColumn' => $list['search_column'],
            'sort' => $list['sort'],
            'dir' => $list['dir'],
            'searchableColumns' => $this->service->searchableColumns($table),
        ]);
    }

    /**
     * @param string|null $table
     * @param string|int|null $id
     */
    public function actionView($table = null, $id = null): string
    {
        $table = $this->service->requireTable($table);
        $token = (string)$id;
        if ($token === '') {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        $row = $this->service->findRow($table, $token);
        $columns = $this->service->columns($table);

        $displayValues = [];
        foreach ($columns as $column) {
            $value = $row[$column['name']] ?? null;
            $displayValues[$column['name']] = [
                'column' => $column,
                'value' => $value,
                'display' => $this->service->formatCellValue($value, $column),
            ];
        }

        return $this->render('view', [
            'table' => $table,
            'token' => $token,
            'row' => $row,
            'columns' => $columns,
            'displayValues' => $displayValues,
        ]);
    }

    /**
     * @param string|null $table
     */
    public function actionStructure($table = null): string
    {
        $table = $this->service->requireTable($table);

        return $this->render('structure', [
            'table' => $table,
            'columns' => $this->service->columns($table),
            'indexes' => $this->service->indexes($table),
            'foreignKeys' => $this->service->foreignKeys($table),
        ]);
    }

    /**
     * @return string|Response
     * @param string|null $table
     */
    public function actionCreate($table = null)
    {
        $table = $this->service->requireTable($table);
        $columns = $this->service->columns($table);
        $fkMap = $this->service->foreignKeys($table);
        $fkOptions = $this->loadForeignKeyOptions($table, $fkMap);
        $errors = [];
        $values = $this->service->defaultInputValues($table);

        if (Yii::$app->request->isPost) {
            $input = Yii::$app->request->post('row', []);
            $input = is_array($input) ? $input : [];
            $values = array_merge($values, $input);
            $prepared = $this->service->prepareRowData($table, $input, false);
            $errors = $prepared['errors'];

            if ($errors === []) {
                try {
                    Yii::$app->db->createCommand()->insert($table, $prepared['data'])->execute();
                    $saved = $this->service->findSavedRow($table, $prepared['data']);
                    if ($saved !== null) {
                        $newToken = $this->service->encodeRowId($table, $saved);
                        $this->recordDatabaseAudit('create', $table, $newToken, $prepared['data']);
                        Yii::$app->session->setFlash('success', 'Запись добавлена в таблицу ' . $table . '.');
                        return $this->redirect(['view', 'table' => $table, 'id' => $newToken]);
                    }
                    $this->recordDatabaseAudit('create', $table, '', $prepared['data']);
                    Yii::$app->session->setFlash('success', 'Запись добавлена в таблицу ' . $table . '.');
                    return $this->redirect(['rows', 'table' => $table]);
                } catch (\Throwable $exception) {
                    $errors['__row'] = $this->databaseErrorMessage($exception);
                }
            }
        }

        return $this->render('form', [
            'table' => $table,
            'columns' => $columns,
            'values' => $values,
            'errors' => $errors,
            'fkMap' => $fkMap,
            'fkOptions' => $fkOptions,
            'mode' => 'create',
        ]);
    }

    /**
     * @return string|Response
     * @param string|null $table
     * @param string|int|null $id
     */
    public function actionUpdate($table = null, $id = null)
    {
        $table = $this->service->requireTable($table);
        $token = (string)$id;
        if ($token === '') {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        $originalRow = $this->service->findRow($table, $token);
        $columns = $this->service->columns($table);
        $fkMap = $this->service->foreignKeys($table);
        $fkOptions = $this->loadForeignKeyOptions($table, $fkMap);
        $errors = [];

        $values = [];
        foreach ($columns as $column) {
            $value = $originalRow[$column['name']] ?? null;
            $values[$column['name']] = $value === null ? '' : (string)$value;
        }

        if (Yii::$app->request->isPost) {
            $input = Yii::$app->request->post('row', []);
            $input = is_array($input) ? $input : [];
            $values = array_merge($values, $input);
            $prepared = $this->service->prepareRowData($table, $input, true, $originalRow);
            $errors = $prepared['errors'];

            if ($errors === []) {
                $condition = [];
                foreach ($this->service->primaryKeyColumns($table) as $pkColumn) {
                    $condition[$pkColumn] = $originalRow[$pkColumn] ?? null;
                }
                if ($condition === []) {
                    throw new NotFoundHttpException('Запись не найдена.');
                }
                try {
                    Yii::$app->db->createCommand()->update($table, $prepared['data'], $condition)->execute();
                    $saved = $this->service->findSavedRow($table, $prepared['data'], $originalRow) ?? $originalRow;
                    $newToken = $this->service->encodeRowId($table, $saved);
                    $changes = [];
                    foreach ($prepared['data'] as $columnName => $newValue) {
                        $oldValue = $originalRow[$columnName] ?? null;
                        if ((string)$oldValue !== (string)$newValue && $oldValue !== $newValue) {
                            $changes[$columnName] = ['before' => $oldValue, 'after' => $newValue];
                        }
                    }
                    $this->recordDatabaseAudit('update', $table, $newToken, ['changes' => $changes]);
                    Yii::$app->session->setFlash('success', 'Запись обновлена.');
                    return $this->redirect(['view', 'table' => $table, 'id' => $newToken]);
                } catch (\Throwable $exception) {
                    $errors['__row'] = $this->databaseErrorMessage($exception);
                }
            }
        }

        return $this->render('form', [
            'table' => $table,
            'columns' => $columns,
            'values' => $values,
            'errors' => $errors,
            'fkMap' => $fkMap,
            'fkOptions' => $fkOptions,
            'mode' => 'update',
            'rowToken' => $token,
            'originalRow' => $originalRow,
        ]);
    }

    /**
     * @param string|null $table
     * @param string|int|null $id
     */
    public function actionDelete($table = null, $id = null): Response
    {
        $table = $this->service->requireTable($table);
        $token = (string)$id;
        if ($token === '') {
            throw new NotFoundHttpException('Запись не найдена.');
        }
        $row = $this->service->findRow($table, $token);
        $condition = [];
        foreach ($this->service->primaryKeyColumns($table) as $pkColumn) {
            $condition[$pkColumn] = $row[$pkColumn] ?? null;
        }
        if ($condition === []) {
            throw new NotFoundHttpException('Запись не найдена.');
        }

        try {
            Yii::$app->db->createCommand()->delete($table, $condition)->execute();
            $this->recordDatabaseAudit('delete', $table, $token, ['deleted' => $row]);
            Yii::$app->session->setFlash('success', 'Запись удалена из таблицы ' . $table . '.');
        } catch (\Throwable $exception) {
            Yii::$app->session->setFlash('error', $this->databaseErrorMessage($exception));
        }

        return $this->redirect(['rows', 'table' => $table]);
    }

    /**
     * @param string|null $table
     */
    public function actionDeleteMultiple($table = null): Response
    {
        $table = $this->service->requireTable($table);
        $tokens = Yii::$app->request->post('selection', []);
        $tokens = is_array($tokens) ? $tokens : [];
        $deleted = 0;
        $errors = [];

        foreach ($tokens as $token) {
            try {
                $row = $this->service->findRow($table, (string)$token);
                $condition = [];
                foreach ($this->service->primaryKeyColumns($table) as $pkColumn) {
                    $condition[$pkColumn] = $row[$pkColumn] ?? null;
                }
                if ($condition === []) {
                    throw new NotFoundHttpException('Запись не найдена.');
                }
                Yii::$app->db->createCommand()->delete($table, $condition)->execute();
                $deleted++;
            } catch (\Throwable $exception) {
                $errors[] = $this->databaseErrorMessage($exception);
            }
        }

        if ($deleted > 0) {
            $this->recordDatabaseAudit('delete_multiple', $table, '', ['deleted_count' => $deleted]);
            Yii::$app->session->setFlash('success', 'Удалено записей: ' . $deleted . '.');
        }
        if ($errors !== []) {
            Yii::$app->session->setFlash('error', implode(' ', array_unique($errors)));
        }

        return $this->redirect(['rows', 'table' => $table]);
    }

    /**
     * @param string|null $table
     */
    public function actionExport($table = null): Response
    {
        $table = $this->service->requireTable($table);
        $columns = $this->service->columns($table);
        $columnNames = array_map(static fn(array $column): string => (string)$column['name'], $columns);
        $list = $this->service->buildListQuery($table, [
            'q' => Yii::$app->request->get('q', Yii::$app->request->get('search', '')),
            'column' => Yii::$app->request->get('column', ''),
            'sort' => Yii::$app->request->get('sort', ''),
            'dir' => Yii::$app->request->get('dir', 'asc'),
        ]);

        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            throw new \RuntimeException('Не удалось сформировать экспорт.');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_map([$this, 'sanitizeCsvValue'], $columnNames), ';', '"', '');
        foreach ($list['query']->each(200, Yii::$app->db) as $row) {
            $fields = [];
            foreach ($columnNames as $columnName) {
                $value = $row[$columnName] ?? null;
                $fields[] = $this->sanitizeCsvValue($value === null ? '' : (string)$value);
            }
            fputcsv($handle, $fields, ';', '"', '');
        }
        rewind($handle);

        $filename = $table . '_' . date('Ymd_His') . '.csv';

        return Yii::$app->response->sendStreamAsFile($handle, $filename, [
            'mimeType' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function sanitizeCsvValue(string $value): string
    {
        return CsvValueSanitizer::sanitize($value);
    }

    /**
     * @param array<int, array<string, mixed>> $columns
     */
    private function resolvePageSize(): int
    {
        return AdminPanelPreferences::current()['pageSize'];
    }

    /**
     * @param array<string, array<string, mixed>> $fkMap
     * @return array<string, array<string, string>>
     */
    private function loadForeignKeyOptions(string $table, array $fkMap): array
    {
        $result = [];
        foreach ($fkMap as $column => $fk) {
            $result[$column] = $this->service->foreignKeyOptions($fk);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function recordDatabaseAudit(string $operation, string $table, string $subjectId, array $meta = []): void
    {
        try {
            (new AuditService())->record('database.' . $table . '.' . $operation, 'success', [
                'subject_type' => 'database_table',
                'subject_id' => $subjectId !== '' ? $subjectId : $table,
                'summary' => sprintf('База данных: %s в таблице %s', $operation, $table),
                'metadata' => ['table' => $table] + $meta,
            ]);
        } catch (\Throwable $exception) {
            Yii::warning(['event' => 'database_audit_failed', 'error' => $exception->getMessage()], __METHOD__);
        }
    }

    private function databaseErrorMessage(\Throwable $exception): string
    {
        $raw = $exception->getMessage();
        if ($exception instanceof DbException && is_array($exception->errorInfo) && !empty($exception->errorInfo[2])) {
            $raw = (string)$exception->errorInfo[2];
            $sqlState = (string)($exception->errorInfo[0] ?? '');
            $driverCode = (int)($exception->errorInfo[1] ?? 0);
            if ($sqlState === '23000' && in_array($driverCode, [1451, 1452], true)) {
                return 'Нарушена целостность внешнего ключа: на запись ссылаются другие таблицы или указан несуществующий связанный ID. ' . $raw;
            }
            if ($sqlState === '23000' && $driverCode === 1062) {
                return 'Дубликат уникального значения: ' . $raw;
            }
        }

        return 'Ошибка базы данных: ' . mb_strimwidth($raw, 0, 500, '…');
    }
}
