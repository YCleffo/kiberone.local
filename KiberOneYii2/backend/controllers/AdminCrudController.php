<?php

namespace backend\controllers;

use backend\services\settings\AdminPanelPreferences;
use backend\components\crud\CrudGridConfig;
use backend\services\audit\AuditService;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;
use yii\web\Response;

abstract class AdminCrudController extends AdminWebController
{
    abstract protected function crudModelClass(): string;

    protected function crudSearchModelClass(): ?string
    {
        return null;
    }

    protected function crudTitle(): string
    {
        return 'Список';
    }

    protected function crudCreateTitle(): string
    {
        return 'Создать';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        return (string) ($model->name ?? $model->title ?? $model->id ?? 'Детали записи');
    }

    protected function crudSearchAttribute(): ?string
    {
        return null;
    }

    protected function crudSearchColumns(): array
    {
        return [];
    }

    /**
     * Реляции, таблицы которых подключаются join'ом для поиска по
     * префиксованным колонкам (users.*, admins.*): без join'а условия
     * к чужим колонкам дают SQL-ошибку.
     *
     * @return string[]
     */
    protected function crudSearchJoinRelations(): array
    {
        return [];
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        $modelClass = $this->crudModelClass();

        return $modelClass::find();
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns(['id']);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return array_keys($model->attributes);
    }

    protected function crudViewParams(ActiveRecord $model): array
    {
        return [];
    }

    protected function crudFields(): array
    {
        return [];
    }

    /**
     * Only attributes explicitly rendered by the CRUD form may be accepted.
     * Model scenarios remain a second validation boundary, not a POST whitelist.
     */
    protected function loadCrudModel(ActiveRecord $model): bool
    {
        $formName = $model->formName();
        $post = $this->request->post();
        $payload = $formName === '' ? $post : ($post[$formName] ?? null);
        if (!is_array($payload)) {
            return false;
        }

        $allowed = [];
        foreach ($this->crudFields() as $attribute => $config) {
            if (is_int($attribute) && is_string($config)) {
                $attribute = $config;
            }
            if (is_string($attribute) && $model->hasProperty($attribute)) {
                $allowed[$attribute] = true;
            }
        }

        $filtered = array_intersect_key($payload, $allowed);
        if ($filtered === []) {
            return false;
        }

        return $model->load($formName === '' ? $filtered : [$formName => $filtered], $formName);
    }

    protected function crudHeaderParams(): array
    {
        return [
            'showAdd' => true,
            'showSearch' => $this->crudSearchModelClass() !== null
                ? $this->crudSearchAttribute() !== null
                : $this->crudSearchColumns() !== [],
        ];
    }

    protected function crudGridOptions(): array
    {
        return [];
    }

    protected function crudDataProviderConfig(): array
    {
        return [];
    }

    protected function beforeCrudIndex(): void
    {
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
    }

    protected function beforeValidateCrudUpdate(ActiveRecord $model): void
    {
    }

    protected function prepareCrudCreateModel(ActiveRecord $model): void
    {
    }

    protected function prepareCrudUpdateModel(ActiveRecord $model): void
    {
    }

    protected function afterSaveCrudCreate(ActiveRecord $model): void
    {
    }

    protected function afterSaveCrudUpdate(ActiveRecord $model): void
    {
    }

    public function actionIndex(): string
    {
        $this->beforeCrudIndex();

        $pageSize = $this->resolvePageSize();
        $searchModel = null;
        $searchModelClass = $this->crudSearchModelClass();

        if ($searchModelClass !== null) {
            $searchModel = new $searchModelClass();
            $queryParams = $this->request->queryParams;
            $searchTerm = trim((string) Yii::$app->request->get('search', ''));
            $searchAttribute = $this->crudSearchAttribute();

            if ($searchTerm !== '' && $searchAttribute !== null) {
                $queryParams[$searchModel->formName()][$searchAttribute] = $searchTerm;
            }

            $dataProvider = $searchModel->search($queryParams);
        } else {
            $query = $this->crudIndexQuery();
            $this->applyCrudSearchTerm($query, trim((string) Yii::$app->request->get('search', '')));
            $dataProvider = new ActiveDataProvider(array_merge(['query' => $query], $this->crudDataProviderConfig()));
        }

        if ($dataProvider->query instanceof ActiveQuery) {
            $this->scopeAdminPanelQuery($dataProvider->query);
        }

        $dataProvider->pagination->pageSize = $pageSize;
        $dataProvider->pagination->defaultPageSize = $pageSize;
        $dataProvider->pagination->params = array_diff_key($this->request->queryParams, array_flip(['pageSize', 'per-page']));

        $this->applyCrudDrawerFilters($dataProvider);

        $modelClass = $this->crudModelClass();
        $exportParams = ['table' => $modelClass::tableName()];
        $searchTerm = trim((string) Yii::$app->request->get('search', ''));
        if ($searchTerm !== '') {
            $exportParams['q'] = $searchTerm;
        }

        return $this->render('index', [
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'columns' => $this->crudColumns(),
            'title' => $this->crudTitle(),
            'headerParams' => array_merge([
                'exportUrl' => $this->currentAdmin()->isSuperAdmin()
                    ? Url::to(array_merge(['/database/export'], $exportParams))
                    : null,
            ], $this->crudHeaderParams()),
            'gridOptions' => $this->crudGridOptions(),
            'filterDrawerParams' => $this->crudFilterDrawerParams(),
        ]);
    }

    /**
     * Параметры выдвижного drawer-фильтра для страницы списка; null — drawer не рисуется.
     *
     * @return array|null
     */
    protected function crudFilterDrawerParams(): ?array
    {
        return null;
    }

    /**
     * Дополнительные условия из drawer-фильтров накладываются на запрос списка.
     *
     * @param ActiveDataProvider $dataProvider
     */
    protected function applyCrudDrawerFilters(ActiveDataProvider $dataProvider): void
    {
    }

    /**
     * @param int|string $id
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionView($id): string
    {
        $model = $this->findModel($id);
        $this->assertAdminPanelObjectAllowed($model);

        return $this->render('view', array_merge([
            'model' => $model,
            'attributes' => $this->crudViewAttributes($model),
            'title' => $this->crudViewTitle($model),
        ], $this->crudViewParams($model)));
    }

    /**
     * @return string|Response
     */
    public function actionCreate()
    {
        $modelClass = $this->crudModelClass();
        $model = new $modelClass();
        $this->prepareCrudCreateModel($model);

        if ($this->request->isPost) {
            if ($this->loadCrudModel($model)) {
                $this->beforeValidateCrudCreate($model);
                $this->assertAdminPanelTargetAllowed($model);
                if ($model->save()) {
                    $this->recordCrudAudit('create', $model, [
                        'metadata' => ['attributes' => $model->attributes],
                    ]);
                    $this->afterSaveCrudCreate($model);
                    Yii::$app->session->setFlash('success', 'Запись добавлена.');
                    return $this->redirectToCrudView($model);
                }
            }
        } else {
            $model->loadDefaultValues();
        }

        return $this->render('create', [
            'model' => $model,
            'fields' => $this->crudFields(),
            'title' => $this->crudCreateTitle(),
        ]);
    }

    /**
     * @param int|string $id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id);
        $this->prepareCrudUpdateModel($model);
        $oldAttributes = $model->attributes;

        if ($this->request->isPost && $this->loadCrudModel($model)) {
            $this->beforeValidateCrudUpdate($model);
            $this->assertAdminPanelTargetAllowed($model);
            if ($model->save()) {
                $changes = [];
                foreach ($model->attributes as $attr => $val) {
                    if (array_key_exists($attr, $oldAttributes) && $oldAttributes[$attr] !== $val) {
                        $changes[$attr] = [
                            'before' => $oldAttributes[$attr],
                            'after' => $val,
                        ];
                    }
                }
                $this->recordCrudAudit('update', $model, [
                    'changes' => $changes,
                ]);
                $this->afterSaveCrudUpdate($model);
                Yii::$app->session->setFlash('success', 'Изменения сохранены.');
                return $this->redirectToCrudView($model);
            }
        }

        return $this->render('update', [
            'model' => $model,
            'fields' => $this->crudFields(),
            'title' => $this->crudUpdateTitle($model),
        ]);
    }

    /**
     * @param int|string $id
     * @return Response
     * @throws NotFoundHttpException
     */
    public function actionDelete($id): Response
    {
        $model = $this->findModel($id);
        $this->assertAdminPanelTargetAllowed($model);
        if ($model->delete() > 0) {
            $this->recordCrudAudit('delete', $model, [
                'metadata' => ['deleted_id' => $id, 'attributes' => $model->attributes],
            ]);
            Yii::$app->session->setFlash('success', 'Запись удалена.');
        } else {
            Yii::$app->session->setFlash('error', 'Не удалось удалить запись.');
        }

        return $this->redirect(['index']);
    }

    public function actionDeleteMultiple(): Response
    {
        $ids = Yii::$app->request->post('selection', []);
        if (!empty($ids)) {
            $deleted = 0;
            $transaction = Yii::$app->db->beginTransaction();
            try {
                foreach ((array) $ids as $id) {
                    $model = $this->findModel($id);
                    $this->assertAdminPanelTargetAllowed($model);
                    if ($model->delete() > 0) {
                        $deleted++;
                        $this->recordCrudAudit('delete', $model, [
                            'metadata' => ['deleted_id' => $id, 'attributes' => $model->attributes],
                        ]);
                    }
                }
                $transaction->commit();
                if ($deleted > 0) {
                    Yii::$app->session->setFlash('success', 'Удалено записей: ' . $deleted . '.');
                }
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                throw $exception;
            }
        }

        return $this->redirectSafe(Yii::$app->request->referrer, ['index']);
    }

    protected function recordCrudAudit(string $operation, ActiveRecord $model, array $options = []): void
    {
        try {
            $formName = strtolower($model->formName());
            $action = $formName . '.' . $operation;
            $title = $this->crudTitle();
            $modelName = (string)(
                $model->name ??
                $model->title ??
                (isset($model->note) ? mb_substr((string)$model->note, 0, 40) . '...' : null) ??
                ('#' . (is_array($model->primaryKey) ? implode('-', $model->primaryKey) : $model->primaryKey))
            );

            $opLabels = [
                'create' => 'Создание',
                'update' => 'Изменение',
                'delete' => 'Удаление',
            ];
            $opLabel = $opLabels[$operation] ?? $operation;
            $summary = sprintf('%s в разделе «%s»: %s', $opLabel, $title, $modelName);

            $primaryKey = is_array($model->primaryKey) ? implode('-', $model->primaryKey) : (string)$model->primaryKey;

            (new AuditService())->record($action, 'success', array_merge([
                'subject_type' => $formName,
                'subject_id' => $primaryKey,
                'summary' => $summary,
            ], $options));
        } catch (\Throwable $e) {
            Yii::warning(['event' => 'crud_audit_failed', 'error' => $e->getMessage()], __METHOD__);
        }
    }

    /**
     * @param int|string|array $id
     * @return ActiveRecord
     * @throws NotFoundHttpException
     */
    protected function findModel($id): ActiveRecord
    {
        $modelClass = $this->crudModelClass();
        $primaryKey = $modelClass::primaryKey();
        $condition = count($primaryKey) === 1 ? [$primaryKey[0] => $id] : $id;
        $model = $modelClass::findOne($condition);

        if ($model instanceof ActiveRecord) {
            return $model;
        }

        throw new NotFoundHttpException('Запрошенная страница не существует.');
    }

    /**
     * @template TModel of ActiveRecord
     * @param class-string<TModel> $modelClass
     * @return TModel
     */
    protected function requireCrudModel(ActiveRecord $model, string $modelClass): ActiveRecord
    {
        if ($model instanceof $modelClass) {
            return $model;
        }

        throw new \LogicException(sprintf(
            'Expected CRUD model %s, got %s.',
            $modelClass,
            get_class($model)
        ));
    }

    protected function applyCrudSearchTerm(ActiveQuery $query, string $searchTerm): void
    {
        if ($searchTerm === '') {
            return;
        }

        foreach ($this->crudSearchJoinRelations() as $relation) {
            $query->joinWith([$relation]);
        }

        $conditions = ['or'];
        foreach ($this->crudSearchColumns() as $column) {
            $conditions[] = is_int($column) ? [$column => $searchTerm] : ['like', $column, $searchTerm];
        }

        if (count($conditions) > 1) {
            $query->andWhere($conditions);
        }
    }

    protected function resolvePageSize(): int
    {
        return AdminPanelPreferences::current()['pageSize'];
    }

    protected function redirectToCrudView(ActiveRecord $model): Response
    {
        return $this->redirect(['view', 'id' => $model->primaryKey]);
    }
}
