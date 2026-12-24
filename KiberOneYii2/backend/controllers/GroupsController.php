<?php

namespace backend\controllers;

use app\models\Admins;
use app\models\Groups;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\data\ActiveDataProvider;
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
        $query = Groups::find()->with(['admins']);

        $name = trim((string) Yii::$app->request->get('filter_name', ''));
        $day = trim((string) Yii::$app->request->get('filter_day', ''));
        $time = trim((string) Yii::$app->request->get('filter_time', ''));

        if ($name !== '') {
            $query->andWhere(['like', 'name', $name]);
        }
        if ($day !== '') {
            $query->andWhere(['day' => $day]);
        }
        if ($time !== '') {
            $query->andWhere(['time' => $time]);
        }

        return $query;
    }

    /**
     * {@inheritdoc}
     */
    protected function crudFilterDrawerParams(): ?array
    {
        return [
            'action' => ['index'],
            'fields' => [
                'filter_name' => [
                    'label' => 'Название группы',
                    'type' => 'text',
                    'placeholder' => 'Введите название...',
                ],
                'filter_day' => [
                    'label' => 'День недели',
                    'type' => 'select',
                    'options' => [
                        '' => 'Любой',
                        'ПН' => 'ПН',
                        'ВТ' => 'ВТ',
                        'СР' => 'СР',
                        'ЧТ' => 'ЧТ',
                        'ПТ' => 'ПТ',
                        'СБ' => 'СБ',
                        'ВС' => 'ВС',
                    ],
                ],
                'filter_time' => [
                    'label' => 'Время',
                    'type' => 'text',
                    'placeholder' => 'ЧЧ:ММ',
                ],
            ],
        ];
    }

    protected function crudSearchColumns(): array
    {
        return ['name'];
    }

    protected function crudHeaderParams(): array
    {
        return array_merge(parent::crudHeaderParams(), [
            'searchPlaceholder' => 'Поиск по названию группы',
            'showFilters' => true,
        ]);
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'name',
            'day',
            'time',
            [
                'attribute' => 'teacher',
                'label' => 'Преподаватель',
                'format' => 'raw',
                'value' => static function (Groups $model): string {
                    $admins = $model->admins ?? [];
                    if ($admins === []) {
                        return '<span class="not-set">—</span>';
                    }

                    $links = [];
                    foreach ($admins as $admin) {
                        $links[] = CrudGridConfig::refLink(
                            $admin->fullName,
                            (int)$admin->id,
                            ['admins/view', 'id' => (int)$admin->id]
                        );
                    }

                    return implode(', ', $links);
                },
            ],
        ], true, true, true, static function (string $action, Groups $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return ['id', 'name', 'day', 'time', 'teacher'];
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
    /**
     * Карточка группы: детальные поля + список участников группы с поиском.
     *
     * @param int|string $id
     * @return string
     * @throws \yii\web\NotFoundHttpException
     */
    public function actionView($id): string
    {
        $model = $this->findModel($id);
        $this->assertAdminPanelObjectAllowed($model);

        $searchTerm = trim((string)Yii::$app->request->get('member_q', ''));

        $query = StudentGroupMembership::find()
            ->where(['group_id' => (int)$model->id])
            ->with(['student'])
            ->orderBy(['joined_at' => SORT_DESC, 'id' => SORT_DESC]);

        if ($searchTerm !== '') {
            $query->joinWith(['student'])
                ->andWhere(['or',
                    ['like', 'users.first_name', $searchTerm],
                    ['like', 'users.last_name', $searchTerm],
                    ['like', 'users.email', $searchTerm],
                ]);
        }

        return $this->render('view', array_merge([
            'model' => $model,
            'attributes' => $this->crudViewAttributes($model),
            'title' => $this->crudViewTitle($model),
        ], $this->crudViewParams($model), [
            'extraContent' => $this->renderPartial('_members', [
                'group' => $model,
                'memberSearch' => $searchTerm,
                'membersDataProvider' => new ActiveDataProvider([
                    'query' => $query,
                    'pagination' => ['pageSize' => 20, 'defaultPageSize' => 20],
                ]),
            ]),
        ]));
    }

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
