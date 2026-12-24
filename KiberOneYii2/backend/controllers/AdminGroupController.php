<?php

namespace backend\controllers;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Groups;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * CRUD for AdminGroup model.
 *
 * @property-read \yii\web\Request $request
 */
class AdminGroupController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return AdminGroup::class;
    }

    protected function crudTitle(): string
    {
        return 'Доступ к группам';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить доступ';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать доступ';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, AdminGroup::class);
        return $model->group ? $model->group->name : '(не указана)';
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return AdminGroup::find()->joinWith(['admin', 'group']);
    }

    protected function crudSearchColumns(): array
    {
        return [
            'admins.first_name',
            'admins.last_name',
            'groups.name',
        ];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            [
                'attribute' => 'admin_id',
                'format' => 'raw',
                'value' => static function (AdminGroup $model): string {
                    if (!$model->admin) {
                        return '(не задан)';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->admin->first_name . ' ' . $model->admin->last_name),
                        (int)$model->admin->id,
                        ['admins/view', 'id' => (int)$model->admin->id]
                    );
                },
                'label' => 'Администратор',
            ],
            [
                'attribute' => 'group_id',
                'format' => 'raw',
                'value' => static function (AdminGroup $model): string {
                    if (!$model->group) {
                        return '(не задана)';
                    }

                    return CrudGridConfig::refLink(
                        $model->group->name,
                        (int)$model->group->id,
                        ['groups/view', 'id' => (int)$model->group->id]
                    );
                },
                'label' => 'Группа',
            ],
        ], true, true, true, static function (string $action, AdminGroup $model, mixed $key, int $index, \yii\grid\ActionColumn $column): string {
            return Url::toRoute([$action, 'admin_id' => $model->admin_id, 'group_id' => $model->group_id]);
        }, static function (AdminGroup $model): int {
            return (int) $model->admin_id;
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            [
                'attribute' => 'admin_id',
                'format' => 'raw',
                'value' => static function (AdminGroup $model): string {
                    if (!$model->admin) {
                        return '(не задан)';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->admin->first_name . ' ' . $model->admin->last_name),
                        (int)$model->admin->id,
                        ['admins/view', 'id' => (int)$model->admin->id]
                    );
                },
                'label' => 'Администратор',
            ],
            [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'format' => 'raw',
                'value' => static function (AdminGroup $model): string {
                    if (!$model->group) {
                        return '(не указана)';
                    }

                    return CrudGridConfig::refLink(
                        $model->group->name,
                        (int)$model->group->id,
                        ['groups/view', 'id' => (int)$model->group->id]
                    );
                },
            ],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'admin_id' => [
                'type' => 'customSelect',
                'items' => ['' => 'Выберите администратора'] + $this->adminOptions(),
            ],
            'group_id' => [
                'type' => 'customSelect',
                'items' => ['' => 'Выберите группу'] + $this->groupOptions(),
            ],
        ];
    }

    /**
     * @param int|string|null $admin_id
     * @param int|string|null $group_id
     * @return string
     * @throws NotFoundHttpException
     */
    public function actionView($admin_id = null, $group_id = null): string
    {
        $model = $this->findCompositeModel($admin_id, $group_id);

        return $this->render('view', [
            'model' => $model,
            'attributes' => $this->crudViewAttributes($model),
            'title' => $this->crudViewTitle($model),
        ]);
    }

    /**
     * @param int|string|null $admin_id
     * @param int|string|null $group_id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionUpdate($admin_id = null, $group_id = null)
    {
        $model = $this->findCompositeModel($admin_id, $group_id);
        $this->assertCanManageAdminGroup($model);

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $this->assertCanManageAdminGroup($model);
            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Связь сотрудника с группой обновлена.');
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
     * @param int|string|null $admin_id
     * @param int|string|null $group_id
     * @return Response
     * @throws NotFoundHttpException
     */
    public function actionDelete($admin_id = null, $group_id = null): Response
    {
        $model = $this->findCompositeModel($admin_id, $group_id);
        $this->assertCanManageAdminGroup($model);
        if ($model->delete() > 0) {
            Yii::$app->session->setFlash('success', 'Связь сотрудника с группой удалена.');
        } else {
            Yii::$app->session->setFlash('error', 'Не удалось удалить связь.');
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
                    foreach (AdminGroup::findAll(['admin_id' => $id]) as $model) {
                        $this->assertCanManageAdminGroup($model);
                        if ($model->delete() > 0) {
                            $deleted++;
                        }
                    }
                }
                $transaction->commit();
                if ($deleted > 0) {
                    Yii::$app->session->setFlash('success', 'Удалено связей: ' . $deleted . '.');
                }
            } catch (\Throwable $exception) {
                $transaction->rollBack();
                throw $exception;
            }
        }

        return $this->redirectSafe(Yii::$app->request->referrer, ['index']);
    }

    protected function redirectToCrudView(ActiveRecord $model): Response
    {
        $model = $this->requireCrudModel($model, AdminGroup::class);
        return $this->redirect(['view', 'admin_id' => $model->admin_id, 'group_id' => $model->group_id]);
    }

    /**
     * @param int|string|null $adminId
     * @param int|string|null $group_id
     * @return AdminGroup
     * @throws NotFoundHttpException
     */
    private function findCompositeModel($adminId, $group_id): AdminGroup
    {
        $model = AdminGroup::findOne(['admin_id' => $adminId, 'group_id' => $group_id]);
        if ($model instanceof AdminGroup) {
            return $model;
        }

        throw new NotFoundHttpException('Запрошенная страница не существует.');
    }

    private function adminOptions(): array
    {
        $admins = Admins::find()->all();
        if (!$this->currentAdminIsSuperAdmin()) {
            $admins = array_values(array_filter($admins, static fn(Admins $admin): bool => !$admin->isSuperAdmin()));
        }

        return ArrayHelper::map($admins, 'id', static function (Admins $admin): string {
            return $admin->first_name . ' ' . $admin->last_name;
        });
    }

    private function groupOptions(): array
    {
        return ArrayHelper::map(Groups::find()->select(['id', 'name'])->asArray()->all(), 'id', 'name');
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        if ($model instanceof AdminGroup) {
            $this->assertCanManageAdminGroup($model);
        }
    }

    private function assertCanManageAdminGroup(AdminGroup $model): void
    {
        $admin = Admins::findOne((int)$model->admin_id);
        if (!$admin instanceof Admins || !$admin->isSuperAdmin()) {
            return;
        }

        if ((int)$admin->id === (int)Yii::$app->user->id) {
            return;
        }

        throw new ForbiddenHttpException('Группы суперадмина нельзя изменять из другого аккаунта.');
    }

    private function currentAdminIsSuperAdmin(): bool
    {
        $identity = Yii::$app->user->identity;

        return $identity instanceof Admins && $identity->isSuperAdmin();
    }
}
