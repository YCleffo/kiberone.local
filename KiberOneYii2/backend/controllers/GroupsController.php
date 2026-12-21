<?php

namespace backend\controllers;

use app\models\Admins;
use app\models\Groups;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\Response;

class GroupsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Groups::class;
    }

    protected function crudTitle(): string
    {
        return 'Группы';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить группу';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать группу';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Groups::class);
        return (string)$model->name;
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return Groups::find();
    }

    protected function crudSearchColumns(): array
    {
        return ['name'];
    }

    protected function crudHeaderParams(): array
    {
        return array_merge(parent::crudHeaderParams(), ['searchPlaceholder' => 'Поиск по названию группы']);
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'name',
            'day',
            'time',
        ], true, true, true, static function (string $action, Groups $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return ['id', 'name', 'day', 'time'];
    }

    protected function crudFields(): array
    {
        return [
            'day' => [
                'type' => 'radioButtonList',
                'label' => 'День',
                'items' => [
                    'ПН' => 'ПН',
                    'ВТ' => 'ВТ',
                    'СР' => 'СР',
                    'ЧТ' => 'ЧТ',
                    'ПТ' => 'ПТ',
                    'СБ' => 'СБ',
                    'ВС' => 'ВС',
                ],
            ],
            'time' => [
                'type' => 'input',
                'inputType' => 'time',
                'label' => 'Время',
                'options' => [
                    'step' => '60',
                ],
            ],
            'users' => [
                'type' => 'checkboxButtonList',
                'label' => 'Ученики',
                'items' => $this->studentItems(),
                'search' => true,
                'searchId' => 'user-search',
                'searchPlaceholder' => 'Поиск ученика...',
                'itemClass' => 'user-item',
                'listClass' => 'f fw-w g6 user-list',
            ],
        ];
    }

    protected function prepareCrudCreateModel(ActiveRecord $model): void
    {
        if ($model instanceof Groups) {
            $model->users = [];
        }
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        $this->setSelectedUsers($model);
    }

    protected function beforeValidateCrudUpdate(ActiveRecord $model): void
    {
        $this->setSelectedUsers($model);
    }

    protected function afterSaveCrudCreate(ActiveRecord $model): void
    {
        $this->syncUsers($model);
    }

    protected function afterSaveCrudUpdate(ActiveRecord $model): void
    {
        $this->syncUsers($model);
    }

    protected function prepareCrudUpdateModel(ActiveRecord $model): void
    {
        if (!$this->request->isPost && $model instanceof Groups) {
            $model->users = ArrayHelper::getColumn($model->getUsers()->asArray()->all(), 'id');
        }
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionCreate()
    {
        return $this->request->isPost
            ? Groups::getDb()->transaction(fn (): string|\yii\web\Response => parent::actionCreate())
            : parent::actionCreate();
    }

    /**
     * @param int|string $id
     * @return string|\yii\web\Response
     */
    public function actionUpdate($id)
    {
        return $this->request->isPost
            ? Groups::getDb()->transaction(fn (): string|\yii\web\Response => parent::actionUpdate($id))
            : parent::actionUpdate($id);
    }

    /**
     * @param int|string $admin_id
     * @return Response
     * @throws ForbiddenHttpException
     */
    public function actionGetGroups($admin_id): Response
    {
        $identity = Yii::$app->user->identity;
        $isAdmin = $identity instanceof Admins && $identity->isAdmin();
        $identityId = $identity instanceof Admins ? (int)$identity->id : 0;

        if (!$isAdmin && $identityId !== (int)$admin_id) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        $groups = (new \yii\db\Query())
            ->select(['groups.id', 'groups.name'])
            ->from('admin_group')
            ->innerJoin('groups', 'admin_group.group_id = groups.id')
            ->where(['admin_group.admin_id' => $admin_id])
            ->all();

        return $this->asJson($groups);
    }

    private function studentItems(): array
    {
        $users = $this->adminPanelScope()
            ->scopedStudentQuery($this->currentAdmin())
            ->asArray()
            ->all();

        return ArrayHelper::map($users, 'id', 'fullName');
    }

    private function setSelectedUsers(ActiveRecord $model): void
    {
        if (!$model instanceof Groups) {
            return;
        }

        $post = $this->request->post('Groups', []);
        $model->users = $post['users'] ?? [];
    }

    private function syncUsers(ActiveRecord $model): void
    {
        if (!$model instanceof Groups) {
            return;
        }

        $selectedUserIds = array_map(static fn (mixed $value): int => is_object($value) ? (int)$value->id : (int)$value, (array)$model->users);
        $studentIds = Users::find()->select('id')->where(['id' => $selectedUserIds])->column();
        if ($model->lockForWrite()) {
            StudentGroupMembership::replaceGroupRoster((int)$model->id, array_map('intval', $studentIds));
        }
    }
}
