<?php

namespace backend\controllers;

use app\models\Admins;
use app\models\SecurityEvent;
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
        if (Yii::$app->request->isAjax || stripos($accept, 'application/json') !== false || Yii::$app->request->get('format') === 'json') {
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

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => $this->resolvePageSize(),
            ],
            'sort' => [
                'defaultOrder' => ['occurred_at' => SORT_DESC, 'id' => SORT_DESC],
                'attributes' => ['id', 'occurred_at', 'event_type', 'result', 'route'],
            ],
        ]);

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'title' => 'События безопасности',
            'columns' => $this->gridColumns(),
            'headerParams' => [
                'showAdd' => false,
                'showSearch' => true,
                'showFilters' => true,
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

        return $this->render('view', [
            'model' => $row,
            'title' => 'Детали события безопасности #' . $row['id'],
            'attributes' => $this->detailAttributes(),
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

    private function gridColumns(): array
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
            ],
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (array $model): string {
                    if ($model['result'] === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode($model['result']) . '</span>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Инициатор',
                'value' => static function (array $model): string {
                    if (empty($model['actor_type'])) {
                        return '<span class="text-muted">Система</span>';
                    }

                    return Html::encode($model['actor_type'] . ' #' . $model['actor_id']);
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'route',
                'label' => 'Маршрут',
                'value' => static function (array $model): string {
                    return $model['route'] ?: '<span class="text-muted">—</span>';
                },
                'format' => 'raw',
            ],
        ], true, false, true, static function (string $action, array $model): string {
            return Url::toRoute([$action, 'id' => $model['id']]);
        }, null, '<div class="f g24">{view}</div>');
    }

    private function detailAttributes(): array
    {
        return [
            'id',
            'request_id',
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
            ],
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (array $model): string {
                    if ($model['result'] === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode($model['result']) . '</span>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Инициатор (Actor)',
                'value' => static function (array $model): string {
                    if (empty($model['actor_type'])) {
                        return '<span class="text-muted">Система</span>';
                    }

                    return Html::encode($model['actor_type'] . ' #' . $model['actor_id']);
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
                    return $model['route'] ?: '<span class="text-muted">—</span>';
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
                'type' => 'number',
                'label' => 'ID инициатора',
                'placeholder' => 'Например: 1',
            ],
            'event_type' => [
                'type' => 'text',
                'label' => 'Тип события',
                'placeholder' => 'Например: auth.login',
            ],
            'request_id' => [
                'type' => 'text',
                'label' => 'ID запроса (Request ID)',
                'placeholder' => 'Уникальный request_id',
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
        foreach (['event_type', 'result', 'actor_type', 'actor_id', 'request_id'] as $field) {
            $value = $request->get($field);
            if ($value !== null && $value !== '') {
                $query->andWhere([$field => $value]);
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
        $pageSize = min(100, max(1, (int)Yii::$app->request->get('pageSize', 50)));

        return ['page' => $page, 'pageSize' => $pageSize];
    }

    private function resolvePageSize(): int
    {
        $pageSize = Yii::$app->request->get('pageSize');
        if ($pageSize) {
            Yii::$app->response->cookies->add(new \yii\web\Cookie([
                'name' => 'pageSize',
                'value' => $pageSize,
            ]));

            return (int)$pageSize;
        }

        return (int)Yii::$app->request->cookies->getValue('pageSize', 50);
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
}
