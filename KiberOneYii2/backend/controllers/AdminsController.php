<?php

namespace backend\controllers;

use backend\components\auth\Role;

use app\models\Admins;
use app\models\Groups;
use backend\components\auth\PrincipalResolver;
use backend\components\crud\CrudGridConfig;
use backend\controllers\trait\CredentialActionsTrait;
use backend\services\auth\PasswordGenerator;
use backend\services\auth\PasswordService;
use backend\services\avatar\AvatarService;
use Yii;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UploadedFile;

class AdminsController extends AdminCrudController
{
    use CredentialActionsTrait;

    protected function crudModelClass(): string
    {
        return Admins::class;
    }

    protected function crudTitle(): string
    {
        return 'Сотрудники';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить сотрудника';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать сотрудника';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        return $model instanceof Admins ? $model->getFullName() : 'Администратор';
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return Admins::find()->with('groups');
    }

    protected function crudSearchColumns(): array
    {
        return ['first_name', 'last_name', 'email'];
    }

    protected function crudColumns(): array
    {
        $this->registerFancybox();

        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'email',
                'format' => 'raw',
                'value' => function (Admins $model): string {
                    return $this->emailDisplay((string)$model->email);
                },
            ],
            'first_name',
            'last_name',
            [
                'attribute' => 'birthdate',
                'format' => 'raw',
                'value' => static function (Admins $model): string {
                    return $model->birthdate
                        ? Yii::$app->formatter->asDate($model->birthdate, 'php:d.m.Y')
                        : '<span class="not-set">Нет</span>';
                },
            ],
            [
                'attribute' => 'role',
                'value' => fn(Admins $model): string => $this->roleLabel($model->role),
            ],
            [
                'label' => 'Группы',
                'format' => 'raw',
                'value' => static function (Admins $model): string {
                    $groupModels = $model->getGroups()->all();
                    if (!$groupModels) {
                        return '<span class="not-set">(не задано)</span>';
                    }

                    $chips = [];
                    foreach ($groupModels as $group) {
                        $chips[] = Html::a(
                            Html::encode($group->name),
                            ['groups/view', 'id' => (int)$group->id],
                            ['class' => 'group-chip', 'title' => Html::encode($group->name)]
                        );
                    }

                    return Html::tag('div', implode('', $chips), ['class' => 'group-chip-list']);
                },
            ],
            [
                'label' => 'Фото',
                'format' => 'raw',
                'value' => static function (Admins $model): string {
                    if (!$model->avatar || !file_exists(Yii::getAlias('@webroot/' . $model->avatar))) {
                        return '<span class="text-muted">(нет фото)</span>';
                    }

                    $imageUrl = Yii::getAlias('@web/' . $model->avatar);
                    $thumbUrl = AvatarService::getThumbnailUrl($model->avatar, 150);
                    $imgTag = Html::img($thumbUrl, [
                        'loading' => 'lazy',
                        'alt' => $model->first_name,
                        'class' => 'admin-avatar-thumb',
                    ]);

                    return Html::tag('div', Html::a($imgTag, $imageUrl, [
                        'data-fancybox' => 'admin-gallery-' . $model->id,
                        'data-caption' => Html::encode($model->first_name . ' ' . $model->last_name),
                    ]), ['class' => 'f faic fjcc']);
                },
            ],
        ], true, true, true, static function (string $action, Admins $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        $this->registerFancybox();

        return [
            'id',
            [
                'attribute' => 'email',
                'format' => 'raw',
                'value' => function (Admins $model): string {
                    return $this->emailDisplay((string)$model->email);
                },
            ],
            'first_name',
            'last_name',
            [
                'attribute' => 'birthdate',
                'format' => 'raw',
                'value' => static function (Admins $model): string {
                    return $model->birthdate
                        ? Yii::$app->formatter->asDate($model->birthdate, 'php:d.m.Y')
                        : '<span class="not-set">Нет</span>';
                },
            ],
            [
                'attribute' => 'role',
                'value' => fn(Admins $model): string => $this->roleLabel($model->role),
            ],
            [
                'label' => 'Группы',
                'format' => 'raw',
                'value' => static function (Admins $model): string {
                    $groupModels = $model->getGroups()->all();
                    if (!$groupModels) {
                        return '<span class="not-set">(не задано)</span>';
                    }

                    $chips = [];
                    foreach ($groupModels as $group) {
                        $chips[] = Html::a(
                            Html::encode($group->name),
                            ['groups/view', 'id' => (int)$group->id],
                            ['class' => 'group-chip', 'title' => Html::encode($group->name)]
                        );
                    }

                    return Html::tag('div', implode('', $chips), ['class' => 'group-chip-list']);
                },
            ],
        ];
    }

    public function actionMe(): string
    {
        return $this->actionView((int)$this->currentAdmin()->id);
    }

    protected function crudViewParams(ActiveRecord $model): array
    {
        if (!$model instanceof Admins) {
            return [];
        }

        $isSelf = (int)$model->id === (int)Yii::$app->user->id;
        $canEdit = !$model->isSuperAdmin() || $isSelf;
        return [
            'profile' => [
                'name' => $model->getFullName(),
                'role' => $this->roleLabel($model->role),
                'avatar' => $model->avatar && file_exists(Yii::getAlias('@webroot/' . $model->avatar))
                    ? AvatarService::getThumbnailUrl($model->avatar, 150)
                    : null,
            ],
            'showBack' => $this->action?->id !== 'me',
            'showDelete' => !$isSelf && $canEdit,
            'showUpdate' => $canEdit,
            'extraActions' => [
                $this->temporaryPasswordAction($model),
                [
                    'label' => 'Изменить пароль',
                    'url' => ['change-password', 'id' => $model->id],
                    'class' => 'btn btn__secondary',
                    'visible' => $canEdit,
                ],
            ],
        ];
    }

    /**
     * @return string|\yii\web\Response
     */
    public function actionCreate()
    {
        $model = new Admins();

        if ($this->request->isPost && $this->loadAdminForm($model)) {
            $this->assertCanSaveAdmin($model);
            $temporaryPassword = PasswordGenerator::generate();
            $model->password = Yii::$app->security->generatePasswordHash($temporaryPassword);
            if ($model->hasAttribute('must_change')) {
                $model->must_change = 1;
            }
            $this->prepareAdminForSave($model);

            if ($this->saveWithAvatar($model)) {
                $this->syncGroups($model);
                $this->storeTemporaryPasswordFlash(
                    (string)$model->email,
                    $temporaryPassword,
                    'Сотрудник создан. Передайте временный пароль вручную — при первом входе потребуется его сменить.'
                );
                Yii::$app->session->setFlash('success', 'Сотрудник добавлен.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        } else {
            $model->loadDefaultValues();
        }

        return $this->render('create', $this->formRenderParams($model, 'Добавить сотрудника'));
    }

    /**
     * @param int|string $id
     * @return string|Response
     * @throws NotFoundHttpException
     */
    public function actionUpdate($id)
    {
        $model = $this->findModel($id);

        if (!$model instanceof Admins) {
            throw new NotFoundHttpException('Запрошенная страница не существует.');
        }

        $this->assertCanManageSuperAdmin($model);

        if (!$this->request->isPost) {
            $model->groups_list = $this->currentGroupIds($model);
            $this->formatBirthdateForForm($model);
        }

        if ($this->request->isPost && $this->loadAdminForm($model)) {
            $this->assertCanSaveAdmin($model);
            $this->prepareAdminForSave($model);

            if ($this->saveWithAvatar($model)) {
                $this->syncGroups($model);
                Yii::$app->session->setFlash('success', 'Данные сотрудника сохранены.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render('update', array_merge(
            $this->formRenderParams($model, 'Редактировать сотрудника'),
            [
                'cancelRoute' => ['view', 'id' => $model->id],
                'extraActions' => [
                    $this->temporaryPasswordAction($model),
                    [
                        'label' => 'Изменить пароль',
                        'url' => ['change-password', 'id' => $model->id],
                        'class' => 'btn btn__secondary',
                    ],
                ],
            ]
        ));
    }

    // ------------------------------------------------------------------
    // CredentialActionsTrait hooks: выдача временного пароля, смена пароля
    // и массовое удаление сотрудников.
    // ------------------------------------------------------------------

    protected function credentialActorType(): string
    {
        return PrincipalResolver::ACTOR_STAFF;
    }

    protected function credentialModelClass(): string
    {
        return Admins::class;
    }

    protected function credentialGuardChangePasswordTarget(ActiveRecord $model): void
    {
        $this->assertCanManageSuperAdmin($this->requireCrudModel($model, Admins::class));
    }

    protected function credentialBlockedIssuerResponse(ActiveRecord $target, mixed $issuer): ?Response
    {
        if ($issuer instanceof Admins) {
            return null;
        }

        Yii::$app->session->setFlash('error', 'Требуется авторизация администратора.');

        return $this->redirect(['view', 'id' => $target->id]);
    }

    protected function credentialBulkFindModel($id): ?ActiveRecord
    {
        return Admins::findOne($id);
    }

    protected function credentialBulkItemGuard(ActiveRecord $model, array $bulkIds): void
    {
        $this->assertCanDeleteAdmin($this->requireCrudModel($model, Admins::class), $bulkIds);
    }

    protected function credentialBulkBeforeDelete(ActiveRecord $model): void
    {
        $this->deleteAvatarFile($this->requireCrudModel($model, Admins::class));
    }

    protected function credentialBulkDeletedMessage(int $deleted): string
    {
        return 'Удалено сотрудников: ' . $deleted . '.';
    }

    /**
     * @param int|string $id
     * @return Response
     * @throws NotFoundHttpException
     */
    public function actionDelete($id): Response
    {
        $model = $this->findModel($id);
        if (!$model instanceof Admins) {
            throw new NotFoundHttpException('Запрошенная страница не существует.');
        }

        $this->assertCanDeleteAdmin($model);
        $this->deleteAvatarFile($model);
        if ($model->delete() > 0) {
            Yii::$app->session->setFlash('success', 'Сотрудник удалён.');
        } else {
            Yii::$app->session->setFlash('error', 'Не удалось удалить сотрудника.');
        }

        return $this->redirect(['index']);
    }

    private function formRenderParams(Admins $model, string $title): array
    {
        return [
            'model' => $model,
            'title' => $title,
            'fields' => $this->adminFields(),
            'formOptions' => ['options' => ['enctype' => 'multipart/form-data']],
        ];
    }

    private function loadAdminForm(Admins $model): bool
    {
        $formName = $model->formName();
        $payload = $this->request->post($formName, []);
        if (!is_array($payload)) {
            return false;
        }

        $allowed = array_fill_keys([
            'email',
            'first_name',
            'last_name',
            'birthdate',
            'role',
            'groups_list',
        ], true);
        $filtered = array_intersect_key($payload, $allowed);

        return $filtered !== [] && $model->load([$formName => $filtered]);
    }

    private function adminFields(): array
    {
        return [
            'email' => [
                'type' => 'textInput',
                'label' => 'Электронная почта',
                'options' => ['maxlength' => true, 'placeholder' => 'Электронная почта'],
            ],
            'first_name' => [
                'type' => 'textInput',
                'label' => 'Имя',
                'options' => ['maxlength' => true, 'placeholder' => 'Имя'],
            ],
            'last_name' => [
                'type' => 'textInput',
                'label' => 'Фамилия',
                'options' => ['maxlength' => true, 'placeholder' => 'Фамилия'],
            ],
            'birthdate' => [
                'type' => 'datePicker',
                'label' => 'Дата рождения',
                'placeholder' => 'Выберите дату',
                'pluginOptions' => [
                    'autoclose' => true,
                    'format' => 'dd.mm.yyyy',
                    'todayHighlight' => true,
                    'orientation' => 'bottom auto',
                    'language' => 'ru',
                ],
            ],
            'role' => [
                'type' => 'customSelect',
                'label' => 'Выберите роль',
                'items' => [
                    '' => 'Выберите роль',
                    'Тьютор' => 'Тьютор',
                    'Помощник' => 'Помощник',
                    'Администратор' => 'Администратор',
                ],
            ],
            'avatarFile' => [
                'type' => 'imageFile',
                'label' => 'Фото профиля',
                'pathAttribute' => 'avatar',
                'buttonLabel' => 'Обновить фото',
                'options' => [
                    'accept' => 'image/*',
                    'id' => 'avatar-file-input',
                ],
            ],
            'groups_list' => [
                'type' => 'checkboxButtonList',
                'label' => 'Выберите группы',
                'items' => $this->groupItems(),
                'itemClass' => 'group-item',
                'listClass' => 'f fw-w g6 group-list',
            ],
        ];
    }

    private function prepareAdminForSave(Admins $model): void
    {
        $this->formatBirthdateForSave($model);
        $model->avatarFile = UploadedFile::getInstance($model, 'avatarFile');
    }

    private function saveWithAvatar(Admins $model): bool
    {
        return (new AvatarService())->handleUpload($model, $model->avatarFile);
    }

    private function syncGroups(Admins $model): void
    {
        Yii::$app->db->createCommand()
            ->delete('admin_group', ['admin_id' => $model->id])
            ->execute();

        foreach ((array)$model->groups_list as $group_id) {
            Yii::$app->db->createCommand()
                ->insert('admin_group', [
                    'admin_id' => $model->id,
                    'group_id' => $group_id,
                ])
                ->execute();
        }
    }

    private function currentGroupIds(Admins $model): array
    {
        return Yii::$app->db->createCommand('SELECT group_id FROM admin_group WHERE admin_id = :admin_id')
            ->bindValue(':admin_id', $model->id)
            ->queryColumn();
    }

    private function groupItems(): array
    {
        return ArrayHelper::map(Groups::find()->select(['id', 'name'])->asArray()->all(), 'id', 'name');
    }

    private function formatBirthdateForForm(Admins $model): void
    {
        if (!$model->birthdate) {
            return;
        }

        $dateTime = \DateTime::createFromFormat('Y-m-d', $model->birthdate);
        $model->birthdate = $dateTime ? $dateTime->format('d.m.Y') : $model->birthdate;
    }

    private function formatBirthdateForSave(Admins $model): void
    {
        if (!$model->birthdate) {
            return;
        }

        $dateTime = \DateTime::createFromFormat('d.m.Y', $model->birthdate);
        $model->birthdate = $dateTime ? $dateTime->format('Y-m-d') : $model->birthdate;
    }

    private function roleLabel(?string $role): string
    {
        $roles = [
            'tutor' => 'Тьютор',
            'assistant' => 'Помощник',
            'admin' => 'Администратор',
            'superadmin' => 'Суперадмин',
            'Тьютор' => 'Тьютор',
            'Помощник' => 'Помощник',
            'Администратор' => 'Администратор',
            'Суперадмин' => 'Суперадмин',
        ];

        return $roles[$role] ?? 'Неизвестно';
    }

    private function registerFancybox(): void
    {
        $this->view->registerCssFile('@web/assets/fancybox/fancybox.css', ['depends' => [\backend\assets\AppAsset::class]]);
        $this->view->registerJsFile('@web/assets/fancybox/fancybox.umd.js', ['depends' => [\backend\assets\AppAsset::class]]);
        $this->view->registerJs("
            Fancybox.bind('[data-fancybox]', {
                animated: true,
                showClass: 'fancybox-fadeIn',
                hideClass: 'fancybox-fadeOut',
            });
        ");
    }

    private function assertCanDeleteAdmin(Admins $model, array $bulkIds = []): void
    {
        if ((int)$model->id === (int)Yii::$app->user->id) {
            throw new ForbiddenHttpException('Вы не можете удалить самого себя.');
        }

        $this->assertCanManageSuperAdmin($model);

        if (!$this->isAdminRole($model->role)) {
            return;
        }

        $query = Admins::find()->where(['role' => ['admin', 'Admin', 'Администратор']]);
        if ($bulkIds) {
            $query->andWhere(['not in', 'id', $bulkIds]);
            if ((int)$query->count() === 0) {
                throw new ForbiddenHttpException('Нельзя удалить всех администраторов.');
            }

            return;
        }

        if ((int)$query->count() <= 1) {
            throw new ForbiddenHttpException('Нельзя удалить единственного администратора.');
        }
    }

    private function isAdminRole(?string $role): bool
    {
        return in_array($role, ['admin', 'Admin', 'Администратор', 'superadmin', 'Суперадмин'], true);
    }

    private function assertCanSaveAdmin(Admins $model): void
    {
        if ($this->isSuperAdminRole($model->role) && !$model->isSuperAdmin()) {
            throw new ForbiddenHttpException('Суперадмин задаётся только системной настройкой.');
        }

        $this->assertCanManageSuperAdmin($model);
    }

    private function assertCanManageSuperAdmin(Admins $model): void
    {
        if (!$model->isSuperAdmin() || (int)$model->id === (int)Yii::$app->user->id) {
            return;
        }

        throw new ForbiddenHttpException('Суперадмина нельзя изменять из другого аккаунта.');
    }

    private function isSuperAdminRole(?string $role): bool
    {
        return Role::normalize($role) === 'superadmin';
    }

    private function deleteAvatarFile(Admins $model): void
    {
        if (!$model->avatar) {
            return;
        }

        $avatarPath = Yii::getAlias('@webroot/' . $model->avatar);
        if (file_exists($avatarPath)) {
            @unlink($avatarPath);
        }
    }

    private function temporaryPasswordAction(Admins $model): array
    {
        return [
            'label' => 'Выдать временный пароль',
            'url' => ['issue-temporary-password', 'id' => $model->id],
            'title' => 'Выдать временный пароль',
            'class' => 'btn btn__blue f-g-1 w-100',
            'visible' => !$model->isNewRecord && !$model->isSuperAdmin(),
            'data' => [
                'confirm' => 'Выдать временный пароль сотруднику? Старые сессии будут отозваны.',
                'method' => 'post',
            ],
        ];
    }

    private function emailDisplay(string $email): string
    {
        $html = Html::encode($email);
        if (PasswordService::isPlaceholderEmail($email)) {
            $html .= ' <span class="email-placeholder-hint" title="Email-заглушка">'
                . '<svg width="16" height="16" aria-hidden="true"><use href="#icon-help"></use></svg></span>';
        }

        return $html;
    }
}
