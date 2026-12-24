<?php

namespace backend\controllers;

use backend\services\settings\AdminPanelPreferences;
use app\models\Admins;
use app\models\Parents;
use app\models\SecurityEvent;
use app\models\Users;
use backend\components\audit\ActivityLabels;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\Query;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class SecurityEventsController extends AdminWebController
{
    /** @var array<int, array{actor_type: string, actor_id: int}>|null Кэш distinct-пар инициаторов на запрос. */
    private ?array $actorPairsCache = null;

    /**
     * @param \yii\base\Action $action
     * @return bool
     * @throws ForbiddenHttpException
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins || !$identity->isAdmin()) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        $accept = Yii::$app->request->headers->get('Accept', '');
        if ((Yii::$app->request->isAjax && !Yii::$app->request->isPjax) || stripos($accept, 'application/json') !== false || Yii::$app->request->get('format') === 'json') {
            Yii::$app->response->format = Response::FORMAT_JSON;
        }

        return true;
    }

    /**
     * @return array|string
     */
    public function actionIndex()
    {
        $query = $this->filteredQuery();

        if (Yii::$app->response->format === Response::FORMAT_JSON) {
            $total = (clone $query)->count('*', Yii::$app->db);
            $pagination = $this->pagination();

            return [
                'success' => true,
                'total' => (int)$total,
                'page' => $pagination['page'],
                'pageSize' => $pagination['pageSize'],
                'items' => $query
                    ->orderBy(['occurred_at' => SORT_DESC, 'id' => SORT_DESC])
                    ->limit($pagination['pageSize'])
                    ->offset(($pagination['page'] - 1) * $pagination['pageSize'])
                    ->all(),
            ];
        }

        $pageSize = $this->resolvePageSize();
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => $pageSize,
                'defaultPageSize' => $pageSize,
                'params' => array_diff_key(Yii::$app->request->queryParams, array_flip(['pageSize', 'per-page'])),
            ],
            'sort' => [
                'defaultOrder' => ['occurred_at' => SORT_DESC, 'id' => SORT_DESC],
                'attributes' => ['id', 'occurred_at', 'event_type', 'result', 'route'],
            ],
        ]);

        $actorNames = $this->actorNamesForModels($dataProvider->getModels());

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'title' => 'Безопасность',
            'columns' => $this->gridColumns($actorNames),
            'headerParams' => [
                'showAdd' => false,
                'showSearch' => true,
                'keepSearchOnEmpty' => true,
                'showFilters' => true,
                'extraLinks' => [['label' => 'Файлы журналов', 'url' => ['logs'], 'icon' => 'notes']],
            ],
            'filterDrawerParams' => [
                'action' => ['index'],
                'dateRange' => true,
                'fields' => $this->filterFields(),
            ],
        ]);
    }

    /**
     * @return array|string
     */
    public function actionView(int $id)
    {
        $row = (new Query())->from('{{%security_event}}')->where(['id' => $id])->one();
        if (!$row) {
            if (Yii::$app->response->format === Response::FORMAT_JSON) {
                Yii::$app->response->statusCode = 404;
                return ['success' => false, 'message' => 'Не найдено'];
            }
            throw new NotFoundHttpException('Событие не найдено.');
        }

        if (Yii::$app->response->format === Response::FORMAT_JSON) {
            return ['success' => true, 'item' => $row];
        }

        $actorNames = [];
        if (!empty($row['actor_type']) && !empty($row['actor_id'])) {
            $actorNames = $this->actorNames([
                ['actor_type' => (string)$row['actor_type'], 'actor_id' => (int)$row['actor_id']],
            ]);
        }

        return $this->render('view', [
            'model' => $row,
            'title' => 'Детали события безопасности #' . $row['id'],
            'attributes' => $this->detailAttributes($actorNames),
            'showUpdate' => false,
            'showDelete' => false,
        ]);
    }

    /**
     * @return never
     */
    public function actionCreate()
    {
        throw new ForbiddenHttpException('События безопасности доступны только для чтения.');
    }

    /**
     * @return never
     */
    public function actionUpdate(int $id)
    {
        throw new ForbiddenHttpException('События безопасности доступны только для чтения.');
    }

    /**
     * @return never
     */
    public function actionDelete(int $id)
    {
        throw new ForbiddenHttpException('События безопасности доступны только для чтения.');
    }

    protected function findModel(int $id): SecurityEvent
    {
        if (($model = SecurityEvent::findOne(['id' => $id])) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('Запрошенная страница не существует.');
    }

    public function actionLogs(): string
    {
        $directory = Yii::getAlias('@runtime/logs');
        $files = [];
        if (is_dir($directory)) {
            foreach (new \DirectoryIterator($directory) as $entry) {
                if ($entry->isFile() && !$entry->isLink()
                    && preg_match('/^[a-zA-Z0-9._-]+\.log(?:\.\d+)?$/D', $entry->getFilename())) {
                    $files[$entry->getFilename()] = $entry->getSize();
                }
            }
        }
        ksort($files, SORT_NATURAL);
        $requested = $this->request->get('file', array_key_first($files));
        if ($requested !== null && (!is_string($requested) || !array_key_exists($requested, $files))) {
            throw new NotFoundHttpException('Файл журнала не найден.');
        }

        $searchValue = $this->request->get('search', '');
        $search = is_string($searchValue) ? mb_substr(trim($searchValue), 0, 200) : '';
        $page = max(1, (int)$this->request->get('page', 1));
        $lines = [];
        $total = 0;
        $perPage = 300;
        if ($requested !== null) {
            $stream = @fopen($directory . DIRECTORY_SEPARATOR . $requested, 'rb');
            if ($stream === false) {
                throw new HttpException(503, 'Не удалось прочитать файл журнала.');
            }
            // Keep at most one page of matching lines in memory.
            try {
                while (($line = fgets($stream, 65536)) !== false) {
                    if ($search === '' || mb_stripos($line, $search) !== false) {
                        ++$total;
                    }
                }
                $page = min($page, max(1, (int)ceil($total / $perPage)));
                $first = max(0, $total - $page * $perPage);
                $last = $total - ($page - 1) * $perPage;
                rewind($stream);
                $matched = 0;
                $number = 0;
                while (($line = fgets($stream, 65536)) !== false && $matched < $last) {
                    ++$number;
                    if ($search !== '' && mb_stripos($line, $search) === false) {
                        continue;
                    }
                    if ($matched >= $first) {
                        $lines[] = ['number' => $number, 'text' => rtrim($line, "\r\n")];
                    }
                    ++$matched;
                }
            } finally {
                fclose($stream);
            }
        }

        return $this->render('logs', [
            'files' => $files,
            'selectedFile' => $requested,
            'search' => $search,
            'lines' => $lines,
            'total' => $total,
            'page' => $page,
            'pageCount' => max(1, (int)ceil($total / $perPage)),
        ]);
    }

    /**
     * @param array<string, array<int, string>> $actorNames Карта actor_type => actor_id => имя.
     */
    private function gridColumns(array $actorNames = []): array
    {
        return CrudGridConfig::columns([
            [
                'attribute' => 'id',
                'headerOptions' => ['class' => 'grid-col-id'],
            ],
            [
                'attribute' => 'occurred_at',
                'label' => 'Дата и время',
                'value' => static function (array $model): string {
                    return date('d.m.Y H:i:s', strtotime($model['occurred_at']));
                },
            ],
            [
                'attribute' => 'event_type',
                'label' => 'Тип события',
                'value' => static function (array $model): string {
                    return self::eventTypeLabel($model['event_type'] ?? null);
                },
            ],
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (array $model): string {
                    if ($model['result'] === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode(ActivityLabels::result($model['result'])) . '</span>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Инициатор',
                'value' => static function (array $model) use ($actorNames): string {
                    if (empty($model['actor_type'])) {
                        return '<span class="text-muted">Система</span>';
                    }

                    return self::actorCellLabel((string)$model['actor_type'], (int)($model['actor_id'] ?? 0), $actorNames);
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'route',
                'label' => 'Маршрут',
                'value' => static function (array $model): string {
                    return !empty($model['route']) ? Html::encode($model['route']) : '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
        ], true, false, true, static function (string $action, array $model): string {
            return Url::toRoute([$action, 'id' => $model['id']]);
        }, null, '<div class="f g24">{view}</div>');
    }

    /**
     * @param array<string, array<int, string>> $actorNames Карта actor_type => actor_id => имя.
     */
    private function detailAttributes(array $actorNames = []): array
    {
        return [
            'id',
            [
                'attribute' => 'occurred_at',
                'label' => 'Время события',
                'value' => static function (array $model): string {
                    return date('d.m.Y H:i:s', strtotime($model['occurred_at']));
                },
            ],
            [
                'attribute' => 'event_type',
                'label' => 'Тип события',
                'value' => static function (array $model): string {
                    return self::eventTypeLabel($model['event_type'] ?? null);
                },
            ],
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (array $model): string {
                    if ($model['result'] === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode(ActivityLabels::result($model['result'])) . '</span>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Инициатор (Actor)',
                'value' => static function (array $model) use ($actorNames): string {
                    if (empty($model['actor_type'])) {
                        return '<span class="text-muted">Система</span>';
                    }

                    return self::actorCellLabel((string)$model['actor_type'], (int)($model['actor_id'] ?? 0), $actorNames);
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'identifier_hash',
                'label' => 'Identifier Hash',
                'value' => static function (array $model): string {
                    return $model['identifier_hash'] ?: '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'ip_hash',
                'label' => 'IP Hash',
                'value' => static function (array $model): string {
                    return $model['ip_hash'] ?: '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'user_agent_hash',
                'label' => 'User Agent Hash',
                'value' => static function (array $model): string {
                    return $model['user_agent_hash'] ?: '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'route',
                'label' => 'Маршрут',
                'value' => static function (array $model): string {
                    return !empty($model['route']) ? Html::encode($model['route']) : '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'metadata_json',
                'label' => 'Метаданные (Metadata)',
                'value' => fn(array $model): string => $this->formatJsonBlock($model['metadata_json']),
                'format' => 'raw',
            ],
            [
                'attribute' => 'created_at',
                'label' => 'Создано в БД',
                'value' => static function (array $model): string {
                    return date('d.m.Y H:i:s', strtotime($model['created_at']));
                },
            ],
        ];
    }

    private function filterFields(): array
    {
        $names = $this->actorNames($this->actorPairs());

        $actorOptions = ['' => 'Все инициаторы'];
        foreach ($this->actorPairs() as $pair) {
            if (!isset($actorOptions[$pair['actor_id']])) {
                $actorOptions[$pair['actor_id']] = $this->actorOptionLabel($pair['actor_type'], $pair['actor_id'], $names);
            }
        }
        $currentActorId = (int)Yii::$app->request->get('actor_id', 0);
        if ($currentActorId > 0 && !isset($actorOptions[$currentActorId])) {
            $actorOptions[$currentActorId] = 'Выбранный инициатор #' . $currentActorId;
        }

        $eventTypeOptions = ['' => 'Все типы событий'];
        $since = date('Y-m-d H:i:s', time() - 90 * 86400);
        $eventTypes = (new Query())
            ->select(['event_type'])
            ->distinct()
            ->from('{{%security_event}}')
            ->where(['>=', 'occurred_at', $since])
            ->andWhere(['is not', 'event_type', null])
            ->andWhere(['!=', 'event_type', ''])
            ->orderBy(['event_type' => SORT_ASC])
            ->limit(200)
            ->column(Yii::$app->db);
        foreach ($eventTypes as $eventType) {
            $eventTypeOptions[(string)$eventType] = self::eventTypeLabel((string)$eventType);
        }
        $currentEventType = (string)Yii::$app->request->get('event_type', '');
        if ($currentEventType !== '' && !isset($eventTypeOptions[$currentEventType])) {
            $eventTypeOptions[$currentEventType] = self::eventTypeLabel($currentEventType);
        }

        return [
            'result' => [
                'type' => 'select',
                'label' => 'Результат выполнения',
                'options' => [
                    '' => 'Все результаты',
                    'success' => 'Успешно (success)',
                    'failed' => 'Ошибка (failed)',
                    'denied' => 'Доступ запрещён (denied)',
                ],
            ],
            'actor_type' => [
                'type' => 'select',
                'label' => 'Тип инициатора',
                'options' => [
                    '' => 'Все типы',
                    'staff' => 'Сотрудник (staff)',
                    'student' => 'Ученик (student)',
                    'parent' => 'Родитель (parent)',
                ],
            ],
            'actor_id' => [
                'type' => 'select',
                'label' => 'Инициатор',
                'options' => $actorOptions,
            ],
            'event_type' => [
                'type' => 'select',
                'label' => 'Тип события',
                'options' => $eventTypeOptions,
            ],
        ];
    }

    private function filteredQuery(): Query
    {
        if (Yii::$app->db->getTableSchema('{{%security_event}}', true) === null) {
            throw new HttpException(503, 'Security event table is not migrated.');
        }

        $request = Yii::$app->request;
        $query = (new Query())->from('{{%security_event}}');
        foreach (['event_type', 'result', 'actor_type'] as $field) {
            $value = $request->get($field);
            if ($value !== null && $value !== '') {
                $query->andWhere([$field => $value]);
            }
        }

        $actorId = $request->get('actor_id');
        if ($actorId !== null && $actorId !== '') {
            $actorId = (int)$actorId;
            $query->andWhere(['actor_id' => $actorId]);
            $actorType = $request->get('actor_type');
            if (($actorType === null || $actorType === '') && isset($this->actorTypeMap()[$actorId])) {
                $query->andWhere(['actor_type' => $this->actorTypeMap()[$actorId]]);
            }
        }

        $search = $request->get('search');
        if ($search !== null && $search !== '') {
            $query->andWhere([
                'or',
                ['like', 'event_type', $search],
                ['like', 'actor_type', $search],
                ['like', 'request_id', $search],
                ['like', 'route', $search],
            ]);
        }

        [$from, $to] = $this->dateRange();
        $query->andWhere(['between', 'occurred_at', $from, $to]);

        return $query;
    }

    /**
     * Distinct-пары (actor_type, actor_id) из security_event за последние 90 дней (до 300 записей).
     *
     * @return array<int, array{actor_type: string, actor_id: int}>
     */
    private function actorPairs(): array
    {
        if ($this->actorPairsCache !== null) {
            return $this->actorPairsCache;
        }

        $since = date('Y-m-d H:i:s', time() - 90 * 86400);
        $rows = (new Query())
            ->select(['actor_type', 'actor_id'])
            ->from('{{%security_event}}')
            ->where(['>=', 'occurred_at', $since])
            ->andWhere(['is not', 'actor_id', null])
            ->andWhere(['!=', 'actor_type', ''])
            ->groupBy(['actor_type', 'actor_id'])
            ->orderBy(['actor_type' => SORT_ASC, 'actor_id' => SORT_ASC])
            ->limit(300)
            ->all(Yii::$app->db);

        $pairs = [];
        foreach ($rows as $row) {
            $actorType = (string)($row['actor_type'] ?? '');
            $actorId = (int)($row['actor_id'] ?? 0);
            if ($actorType === '' || $actorId <= 0) {
                continue;
            }
            $pairs[] = ['actor_type' => $actorType, 'actor_id' => $actorId];
        }

        return $this->actorPairsCache = $pairs;
    }

    /**
     * Карта actor_id => actor_type для разрешения id инициатора без явного типа.
     *
     * @return array<int, string>
     */
    private function actorTypeMap(): array
    {
        $map = [];
        foreach ($this->actorPairs() as $pair) {
            if (!isset($map[$pair['actor_id']])) {
                $map[$pair['actor_id']] = $pair['actor_type'];
            }
        }

        return $map;
    }

    /**
     * Имена инициаторов для строк списка: один пакетный запрос на actor_type (без N+1).
     *
     * @param array<int, array{actor_type: string, actor_id: int}> $pairs
     * @return array<string, array<int, string>>
     */
    private function actorNames(array $pairs): array
    {
        $models = ['staff' => Admins::class, 'student' => Users::class, 'parent' => Parents::class];

        $idsByType = [];
        foreach ($pairs as $pair) {
            if (isset($models[$pair['actor_type']])) {
                $idsByType[$pair['actor_type']][] = $pair['actor_id'];
            }
        }

        $names = [];
        foreach ($idsByType as $actorType => $ids) {
            $class = $models[$actorType];
            $records = $class::find()
                ->select(['id', 'first_name', 'last_name', 'email'])
                ->where(['id' => array_values(array_unique($ids))])
                ->all();
            foreach ($records as $record) {
                $names[$actorType][(int)$record->id] = $record->getFullName();
            }
        }

        return $names;
    }

    /**
     * @param array<int, array<string, mixed>> $models
     * @return array<string, array<int, string>>
     */
    private function actorNamesForModels(array $models): array
    {
        $pairs = [];
        foreach ($models as $model) {
            if (!empty($model['actor_type']) && !empty($model['actor_id'])) {
                $pairs[] = ['actor_type' => (string)$model['actor_type'], 'actor_id' => (int)$model['actor_id']];
            }
        }

        return $this->actorNames($pairs);
    }

    /**
     * Подпись инициатора для выпадающего списка: «Имя (Тип) · #id», при отсутствии имени — «Тип · #id».
     *
     * @param array<string, array<int, string>> $names
     */
    private function actorOptionLabel(string $actorType, int $actorId, array $names): string
    {
        $typeLabel = ActivityLabels::actorType($actorType);
        $name = trim((string)($names[$actorType][$actorId] ?? ''));
        if ($name === '') {
            return $typeLabel . ' · #' . $actorId;
        }

        return $name . ' (' . $typeLabel . ') · #' . $actorId;
    }

    /**
     * Ячейка списка/деталей: «#id · Имя (Тип)», при отсутствии имени — «#id · Тип».
     *
     * @param array<string, array<int, string>> $names
     */
    private static function actorCellLabel(string $actorType, int $actorId, array $names): string
    {
        $typeLabel = Html::encode(ActivityLabels::actorType($actorType));
        if ($actorId <= 0) {
            return $typeLabel;
        }

        $name = trim((string)($names[$actorType][$actorId] ?? ''));
        if ($name === '') {
            return '#' . $actorId . ' · ' . $typeLabel;
        }

        return '#' . $actorId . ' · ' . Html::encode($name) . ' (' . $typeLabel . ')';
    }

    private function dateRange(): array
    {
        $to = strtotime((string)Yii::$app->request->get('to', 'now')) ?: time();
        $from = strtotime((string)Yii::$app->request->get('from', '-7 days'), $to) ?: ($to - 7 * 86400);
        if (($to - $from) > 31 * 86400) {
            $from = $to - 31 * 86400;
        }

        return [date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $to)];
    }

    private function pagination(): array
    {
        $page = max(1, (int)Yii::$app->request->get('page', 1));
        $pageSize = min(100, max(1, (int)Yii::$app->request->get('pageSize', AdminPanelPreferences::current()['pageSize'])));

        return ['page' => $page, 'pageSize' => $pageSize];
    }

    private function resolvePageSize(): int
    {
        return AdminPanelPreferences::current()['pageSize'];
    }

    private function formatJsonBlock(?string $json): string
    {
        if (empty($json)) {
            return '<span class="text-muted">(пусто)</span>';
        }

        $decoded = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return '<pre class="event-json">' . Html::encode($json) . '</pre>';
        }

        $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return '<pre class="event-json">' . Html::encode($pretty) . '</pre>';
    }

    /**
     * Русские метки типов событий безопасности; неизвестный тип
     * показывается как есть. Карта собрана по фактическим записям
     * SecurityEventService в сервисах аутентификации и приглашений.
     */
    private static function eventTypeLabel(?string $eventType): string
    {
        $labels = [
            'auth.login.failed' => 'Неудачный вход',
            'auth.login.rate_limited' => 'Вход: превышен лимит попыток',
            'auth.login.2fa_required' => 'Вход: требуется код 2FA',
            'auth.login.2fa_failed' => 'Вход: ошибка 2FA',
            'auth.login.2fa_success' => 'Вход: 2FA пройдена',
            'auth.login.2fa_challenge_invalid' => 'Вход: недействительный код 2FA',
            'auth.login.2fa_challenge_replayed' => 'Вход: повторное использование кода 2FA',
            'auth.login.success_after_failures' => 'Успешный вход после серии ошибок',
            'auth.login.new_device' => 'Вход с нового устройства',
            'auth.login.link_failed' => 'Вход по ссылке не удался',
            'auth.email_change.request' => 'Смена email: запрос',
            'auth.email_change.confirm' => 'Смена email: подтверждение',
            'auth.password_reset.request' => 'Сброс пароля: запрос',
            'auth.password_reset.confirm' => 'Сброс пароля: подтверждение',
            'auth.temporary_password.issue' => 'Выдан временный пароль',
            'auth.password.change' => 'Смена пароля',
            'auth.2fa.setup' => 'Настройка 2FA',
            'auth.2fa.confirm' => 'Подтверждение 2FA',
            'auth.2fa.disable' => 'Отключение 2FA',
            'access.denied' => 'Доступ запрещён',
            'invite.generate' => 'Создание приглашения',
            'parent.find_child.rate_limited' => 'Поиск ребёнка: лимит запросов',
            'parent.registration.rate_limited' => 'Регистрация родителя: лимит запросов',
        ];

        return $labels[(string)$eventType] ?? (string)$eventType;
    }
}
