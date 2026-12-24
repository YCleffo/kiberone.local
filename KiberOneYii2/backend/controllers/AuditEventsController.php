<?php

namespace backend\controllers;

use backend\services\settings\AdminPanelPreferences;
use app\models\Admins;
use app\models\AuditEvent;
use backend\components\audit\ActivityLabels;
use backend\components\crud\CrudGridConfig;
use backend\services\audit\AuditService;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * CRUD Controller for AuditEvent (Activity Log).
 * Extends AdminCrudController adhering to the project's custom CRUD ecosystem.
 */
class AuditEventsController extends AdminCrudController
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
        if ((Yii::$app->request->isAjax && !Yii::$app->request->isPjax) || stripos($accept, 'application/json') !== false || Yii::$app->request->get('format') === 'json') {
            Yii::$app->response->format = Response::FORMAT_JSON;
        }

        return true;
    }

    protected function crudModelClass(): string
    {
        return AuditEvent::class;
    }

    protected function crudTitle(): string
    {
        return 'Журнал действий';
    }

    protected function crudCreateTitle(): string
    {
        return 'Создать запись';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, AuditEvent::class);
        return 'Редактировать запись #' . $model->id;
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, AuditEvent::class);
        return 'Событие аудита #' . $model->id . ($model->summary ? (' — ' . $model->summary) : '');
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        if (Yii::$app->db->getTableSchema('{{%audit_event}}', true) === null) {
            throw new HttpException(503, 'Таблица аудита не обновлена миграциями.');
        }

        $query = AuditEvent::find()->orderBy(['occurred_at' => SORT_DESC, 'id' => SORT_DESC]);
        $request = Yii::$app->request;

        foreach (['actor_type', 'actor_id', 'action', 'subject_type', 'subject_id', 'request_id', 'result', 'channel'] as $field) {
            $value = $request->get($field);
            if ($value !== null && $value !== '') {
                $query->andWhere([$field => $value]);
            }
        }

        $from = $request->get('from');
        $to = $request->get('to');
        if ($from || $to) {
            $toTime = strtotime((string)($to ?: 'now')) ?: time();
            $fromTime = strtotime((string)($from ?: '-30 days'), $toTime) ?: ($toTime - 30 * 86400);
            $query->andWhere(['between', 'occurred_at', date('Y-m-d H:i:s', $fromTime), date('Y-m-d H:i:s', $toTime)]);
        }

        return $query;
    }

    protected function crudSearchColumns(): array
    {
        return ['action', 'summary', 'subject_type', 'subject_id', 'actor_type', 'route', 'request_id'];
    }

    protected function crudHeaderParams(): array
    {
        return [
            'showAdd' => false,
            'showSearch' => true,
        ];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            [
                'attribute' => 'id',
                'headerOptions' => ['class' => 'grid-col-id'],
            ],
            [
                'attribute' => 'occurred_at',
                'label' => 'Дата и время',
                'value' => static function (AuditEvent $model): string {
                    return date('d.m.Y H:i:s', strtotime($model->occurred_at));
                },
            ],
            [
                'attribute' => 'summary',
                'label' => 'Что сделано',
                'value' => static function (AuditEvent $model): string {
                    return Html::encode($model->summary ?: $model->action);
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'action',
                'label' => 'Действие',
                'value' => static function (AuditEvent $model): string {
                    return '<code>' . Html::encode($model->action) . '</code>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Инициатор',
                'value' => static function (AuditEvent $model): string {
                    if (empty($model->actor_type)) {
                        return '<span class="text-muted">Система</span>';
                    }

                    $name = '';
                    if ($model->actor_type === 'staff' && $model->actor_id) {
                        $admin = Admins::findOne($model->actor_id);
                        if ($admin) {
                            $name = ' (' . Html::encode($admin->fullName) . ')';
                        }
                    }

                    return Html::encode(ActivityLabels::actorType($model->actor_type) . ' #' . $model->actor_id) . $name;
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Объект',
                'value' => static function (AuditEvent $model): string {
                    if (empty($model->subject_type)) {
                        return '<span class="text-muted">—</span>';
                    }

                    return Html::encode($model->subject_type . ' #' . $model->subject_id);
                },
                'format' => 'raw',
            ],
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (AuditEvent $model): string {
                    if ($model->result === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode(ActivityLabels::result($model->result)) . '</span>';
                },
                'format' => 'raw',
            ],
        ], true, false, true, static function (string $action, AuditEvent $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        }, null, '<div class="f g24">{view}</div>');
    }

    public function actionIndex(): string
    {
        if (Yii::$app->response->format === Response::FORMAT_JSON) {
            $query = $this->crudIndexQuery();
            $this->applyCrudSearchTerm($query, trim((string) Yii::$app->request->get('search', '')));
            $total = (clone $query)->count('*', Yii::$app->db);
            $page = max(1, (int)Yii::$app->request->get('page', 1));
            $pageSize = min(100, max(1, (int)Yii::$app->request->get('pageSize', AdminPanelPreferences::current()['pageSize'])));

            $items = $query
                ->limit($pageSize)
                ->offset(($page - 1) * $pageSize)
                ->asArray()
                ->all();

            return json_encode([
                'success' => true,
                'total' => (int)$total,
                'page' => $page,
                'pageSize' => $pageSize,
                'items' => $items,
            ], JSON_UNESCAPED_UNICODE);
        }

        return parent::actionIndex();
    }

    /**
     * @param int|string $id
     * @return string
     */
    public function actionView($id): string
    {
        $model = $this->requireCrudModel($this->findModel($id), AuditEvent::class);
        $this->assertAdminPanelObjectAllowed($model);

        (new AuditService())->record('audit.view', 'success', [
            'subject_type' => 'audit_event',
            'subject_id' => (string)$id,
        ]);

        if (Yii::$app->response->format === Response::FORMAT_JSON) {
            Yii::$app->response->data = ['success' => true, 'item' => $model->attributes];
            return '';
        }

        return $this->render('view', [
            'model' => $model,
            'attributes' => $this->detailAttributes($model),
            'title' => $this->crudViewTitle($model),
            'showUpdate' => false,
            'showDelete' => false,
        ]);
    }

    public function actionExport(): array
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $query = $this->crudIndexQuery();
        $this->applyCrudSearchTerm($query, trim((string) Yii::$app->request->get('search', '')));
        $rows = $query->limit(1000)->asArray()->all();

        (new AuditService())->record('audit.export', 'success', [
            'subject_type' => 'audit_event',
            'metadata' => ['rows' => count($rows)],
        ]);

        return ['success' => true, 'items' => $rows];
    }

    /**
     * @return never
     */
    public function actionCreate()
    {
        throw new ForbiddenHttpException('Журнал действий доступен только для чтения.');
    }

    /**
     * @param int|string $id
     * @return never
     * @throws ForbiddenHttpException
     */
    public function actionUpdate($id)
    {
        throw new ForbiddenHttpException('Журнал действий доступен только для чтения.');
    }

    /**
     * @param int|string $id
     * @return Response
     * @throws ForbiddenHttpException
     */
    public function actionDelete($id): Response
    {
        throw new ForbiddenHttpException('Журнал действий доступен только для чтения.');
    }

    public function actionDeleteMultiple(): Response
    {
        throw new ForbiddenHttpException('Журнал действий доступен только для чтения.');
    }

    private function detailAttributes(AuditEvent $model): array
    {
        return [
            'id',
            'request_id',
            [
                'attribute' => 'occurred_at',
                'label' => 'Время события',
                'value' => static function (AuditEvent $m): string {
                    return date('d.m.Y H:i:s', strtotime($m->occurred_at));
                },
            ],
            'summary',
            'channel',
            [
                'label' => 'Инициатор (Actor)',
                'value' => static function (AuditEvent $m): string {
                    if (empty($m->actor_type)) {
                        return '<span class="text-muted">Система</span>';
                    }

                    $name = '';
                    if ($m->actor_type === 'staff' && $m->actor_id) {
                        $admin = Admins::findOne($m->actor_id);
                        if ($admin) {
                            $name = ' (' . Html::encode($admin->fullName) . ')';
                        }
                    }

                    return Html::encode(ActivityLabels::actorType($m->actor_type) . ' #' . $m->actor_id) . $name;
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Объект (Subject)',
                'value' => static function (AuditEvent $m): string {
                    if (empty($m->subject_type)) {
                        return '<span class="text-muted">—</span>';
                    }

                    return Html::encode($m->subject_type . ' #' . $m->subject_id);
                },
                'format' => 'raw',
            ],
            'action',
            [
                'attribute' => 'result',
                'label' => 'Результат',
                'value' => static function (AuditEvent $m): string {
                    if ($m->result === 'success') {
                        return '<span class="status-text status-text--success">успешно</span>';
                    }

                    return '<span class="status-text status-text--danger">' . Html::encode(ActivityLabels::result($m->result)) . '</span>';
                },
                'format' => 'raw',
            ],
            [
                'label' => 'Метод и маршрут',
                'value' => static function (AuditEvent $m): string {
                    if (empty($m->route)) {
                        return '<span class="text-muted">—</span>';
                    }

                    $method = !empty($m->http_method) ? '[' . Html::encode($m->http_method) . '] ' : '';
                    return $method . Html::encode($m->route);
                },
                'format' => 'raw',
            ],
            'session_id',
            'ip_hash',
            'user_agent_hash',
            [
                'attribute' => 'changes_json',
                'label' => 'Изменения (Changes)',
                'value' => fn(AuditEvent $m): string => $this->formatJsonBlock($m->changes_json),
                'format' => 'raw',
            ],
            [
                'attribute' => 'metadata_json',
                'label' => 'Метаданные (Metadata)',
                'value' => fn(AuditEvent $m): string => $this->formatJsonBlock($m->metadata_json),
                'format' => 'raw',
            ],
            [
                'attribute' => 'created_at',
                'label' => 'Создано в БД',
                'value' => static function (AuditEvent $m): string {
                    return date('d.m.Y H:i:s', strtotime($m->created_at));
                },
            ],
        ];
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
