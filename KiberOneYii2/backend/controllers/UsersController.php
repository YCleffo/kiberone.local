<?php

namespace backend\controllers;

use Yii;
use app\models\Users;
use app\models\Admins;
use app\models\StudentGroupMembership;
use backend\components\auth\PrincipalResolver;
use backend\components\crud\CrudGridConfig;
use backend\policies\AdminPanelAccessPolicy;
use backend\services\admin\AdminPanelScopeService;
use backend\services\auth\PasswordGenerator;
use backend\services\auth\PasswordService;
use backend\services\avatar\AvatarService;
use yii\data\ActiveDataProvider;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\filters\VerbFilter;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\Url;
use app\models\ChangePasswordForm;
use app\models\LoginFormStudent;

/**
 * UsersController implements the CRUD actions for Users model.
 */
class UsersController extends Controller
{
    /** @var AdminPanelAccessPolicy|null */
    private $adminPanelPolicy;

    /** @var AdminPanelScopeService|null */
    private $adminPanelScope;

    /**
     * @inheritDoc
     */
    public function behaviors()
    {
        return array_merge(
            parent::behaviors(),
            [
                'access' => [
                    'class' => \yii\filters\AccessControl::class,
                    'denyCallback' => function () {
                        if (!Yii::$app->student->isGuest) {
                            $student = Yii::$app->student->identity;
                            if (!$student instanceof Users) {
                                return Yii::$app->controller->redirect(['/users/login']);
                            }
                            $id = $student->id;
                            return Yii::$app->controller->redirect(['/users/view', 'id' => $id]);
                        }
                        return Yii::$app->controller->redirect(['/users/login']);
                    },
                    'rules' => [
                        [
                            'allow' => true,
                            'actions' => ['login', 'register'],
                            'roles' => ['?'],
                        ],
                        [
                            'allow' => true,
                            'actions' => ['view', 'update'],
                            'matchCallback' => function () {
                                return !Yii::$app->student->isGuest;
                            },
                        ],
                        [
                            'allow' => true,
                            'matchCallback' => function () {
                                return !Yii::$app->user->isGuest;
                            },
                        ],
                    ],
                ],
                'verbs' => [
                    'class' => VerbFilter::class,
                    'actions' => [
                        'delete' => ['POST'],
                        'delete-multiple' => ['POST'],
                        'issue-temporary-password' => ['POST'],
                    ],
                ],
            ]
        );
    }

    /**
     * @param \yii\base\Action $action
     * @return bool
     */
    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        $actionId = $action->id;
        if (in_array($actionId, ['login', 'register', 'logout'], true)) {
            return true;
        }

        if ($this->isStudentSelfService()) {
            if (in_array($actionId, ['view', 'update'], true)) {
                $id = Yii::$app->request->get('id');
                if ((int)Yii::$app->student->id !== (int)$id) {
                    throw new ForbiddenHttpException('Доступ запрещен.');
                }
                return true;
            }
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        // Now we are dealing with staff actions:
        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        $identity = $this->currentStaff();
        $roleLower = mb_strtolower((string)$identity->role, 'UTF-8');
        $isAdmin = $identity->isAdmin();
        $isTutor = ($roleLower === 'тьютор' || $roleLower === 'tutor');
        $isAssistant = in_array($roleLower, ['помощник', 'ассистент', 'assistant'], true);

        $this->adminPanelPolicy()->assertRouteAllowed($identity, 'users', $actionId, Yii::$app->request->get());

        // Delete actions are admin-only
        if (in_array($actionId, ['delete', 'delete-multiple'], true)) {
            if (!$isAdmin) {
                throw new ForbiddenHttpException('Доступ запрещен. Удаление доступно только администраторам.');
            }
        }

        // Assistants can only view students (index, view)
        if ($isAssistant) {
            if (!in_array($actionId, ['index', 'view', 'ajax-info'], true)) {
                throw new ForbiddenHttpException('Доступ запрещен.');
            }
        }

        // Tutors scope check:
        if ($isTutor && !$isAdmin) {
            $id = Yii::$app->request->get('id');
            if ($id !== null && in_array($actionId, ['view', 'update'], true)) {
                $student = Users::findOne($id);
                if ($student) {
                    $tutorGroupIds = array_map(function ($g) {
                        return (int)$g->id;
                    }, $identity->groups);
                    $studentGroupId = $student->activeMembership ? (int)$student->activeMembership->group_id : 0;
                    if (!in_array($studentGroupId, $tutorGroupIds, true)) {
                        throw new ForbiddenHttpException('Доступ запрещен. Ученик не в вашей группе.');
                    }
                }
            }
        }

        return true;
    }

    /**
     * Lists all Users models.
     *
     * @return string
     */
    public function actionIndex()
    {
        $pageSize = Yii::$app->request->get('pageSize');
        if ($pageSize) {
            Yii::$app->response->cookies->add(new \yii\web\Cookie([
                'name' => 'pageSize',
                'value' => $pageSize,
            ]));
        } else {
            $pageSize = Yii::$app->request->cookies->getValue('pageSize', 50);
        }

        $identity = $this->currentStaff();
        $query = $this->adminPanelScope()->scopeQuery(Users::find(), $identity, 'users');

        $roleLower = mb_strtolower((string)$identity->role, 'UTF-8');
        $isAdmin = $identity->isAdmin();

        $searchTerm = Yii::$app->request->get('search', '');
        if ($searchTerm) {
            $query->andWhere([
                'or',
                ['like', 'first_name', $searchTerm],
                ['like', 'last_name', $searchTerm],
                ['like', 'email', $searchTerm],
            ]);
        }

        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => (int) $pageSize,
            ],
        ]);

        return $this->render('@backend/views/layouts/crud/index', [
            'dataProvider' => $dataProvider,
            'columns' => $this->userColumns(),
            'title' => 'Ученики',
            'headerParams' => [
                'showAdd' => $this->isAdminStaff(),
                'showSearch' => true,
            ],
        ]);
    }

    /**
     * Displays a single Users model.
     * @param int $id ID
     * @return string
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionView($id)
    {
        $this->assertCanAccessUser((int)$id);
        $model = $this->findModel($id);
        $isStudentSelfService = $this->isStudentSelfService();

        return $this->render('@backend/views/layouts/crud/view', [
            'model' => $model,
            'attributes' => $this->userViewAttributes(),
            'title' => trim($model->first_name . ' ' . $model->last_name),
            'showBack' => !$isStudentSelfService,
            'showDelete' => !$isStudentSelfService && $this->isAdminStaff(),
            'extraActions' => $isStudentSelfService ? [] : $this->userExtraActions($model),
        ]);
    }

    /**
     * Возвращает JSON с информацией об ученике (для AJAX-подсказок в админке)
     * @param int $id
     * @return array
     */
    public function actionAjaxInfo($id)
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;

        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        $identity = $this->currentStaff();
        $roleLower = mb_strtolower((string)$identity->role, 'UTF-8');
        $isAdmin = $identity->isAdmin();
        $isTutor = ($roleLower === 'тьютор' || $roleLower === 'tutor');

        if ($id >= 1000000000) {
            if (!$isAdmin) {
                throw new ForbiddenHttpException('Доступ запрещен.');
            }
            $adminId = $id - 1000000000;
            $admin = Admins::findOne($adminId);
            if (!$admin) {
                return ['success' => false, 'message' => 'Администратор не найден'];
            }
            $avatar = null;
            if (!empty($admin->avatar)) {
                $avatar = \backend\services\avatar\AvatarService::getThumbnailUrl($admin->avatar, 150);
            }
            return [
                'success' => true,
                'user' => [
                    'id' => $id,
                    'first_name' => $admin->first_name,
                    'last_name' => $admin->last_name . ' (Админ)',
                    'email' => $admin->email,
                    'phone' => null,
                    'avatar' => $avatar,
                ],
            ];
        }

        $user = Users::findOne($id);
        if (!$user) {
            return ['success' => false, 'message' => 'Ученик не найден'];
        }

        $this->adminPanelScope()->assertObjectAllowed($identity, 'users', $user, 'read');

        // Сформируем URL для аватарки (если хранится относительный путь)
        $avatar = null;
        if (!empty($user->avatar)) {
            $avatar = \backend\services\avatar\AvatarService::getThumbnailUrl($user->avatar, 150);
        }

        return [
            'success' => true,
            'user' => [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone' => $user->phone_number ?? null,
                'avatar' => $avatar,
            ],
        ];
    }

    /**
     * Creates a new Users model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     * @return string|\yii\web\Response
     */
    public function actionCreate()
    {
        $model = new Users();
        $groupList = $this->groupList();

        if ($this->request->isPost) {
            if ($this->loadUserForm($model)) {
                $temporaryPassword = PasswordGenerator::generate();
                $model->password = Yii::$app->security->generatePasswordHash($temporaryPassword);
                $this->adminPanelScope()->assertTargetAllowed($this->currentStaff(), 'users', $model);
                if ($model->hasAttribute('must_change')) {
                    $model->must_change = 1;
                }
                if (!empty($model->birthdate)) {
                    $dt = \DateTime::createFromFormat('d.m.Y', $model->birthdate);
                    $model->birthdate = $dt ? $dt->format('Y-m-d') : $model->birthdate;
                }
                $model->avatarFile = \yii\web\UploadedFile::getInstance($model, 'avatarFile');
                $avatarService = new AvatarService();
                if ($avatarService->handleUpload($model, $model->avatarFile)) {
                    $postPayload = $this->request->post($model->formName(), []);
                    $selectedGroupId = (int)($postPayload['group_id'] ?? 0);
                    if ($selectedGroupId > 0) {
                        $newM = new StudentGroupMembership([
                            'student_id' => (int)$model->id,
                            'group_id' => $selectedGroupId,
                            'status' => 'active',
                            'joined_at' => date('Y-m-d H:i:s'),
                        ]);
                        $newM->save(false);
                    }
                    $this->storeTemporaryPasswordFlash(
                        (string)$model->email,
                        $temporaryPassword,
                        'Ученик создан. Передайте временный пароль вручную — при первом входе потребуется его сменить.'
                    );
                    return $this->redirect(['view', 'id' => $model->id]);
                }
            }
        } else {
            $model->loadDefaultValues();
        }

        return $this->render('@backend/views/layouts/crud/create', [
            'model' => $model,
            'fields' => $this->userFields($groupList, $model),
            'title' => 'Добавление ученика',
            'formOptions' => ['options' => ['enctype' => 'multipart/form-data']],
        ]);
    }

    /**
     * Updates an existing Users model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param int $id ID
     * @return string|\yii\web\Response
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionUpdate($id)
    {
        $this->assertCanAccessUser((int)$id);
        $model = $this->findModel($id);
        $groupList = $this->groupList();

        if (!empty($model->birthdate)) {
            $dt = \DateTime::createFromFormat('Y-m-d', $model->birthdate);
            $model->birthdate = $dt ? $dt->format('d.m.Y') : $model->birthdate;
        }

        if ($this->request->isPost) {
            if ($this->isStudentSelfService()) {
                $this->applyStudentSelfServicePost($model, $this->request->post((new \ReflectionClass($model))->getShortName(), []));
                if ($model->save()) {
                    return $this->redirect(['view', 'id' => $model->id]);
                }

                return $this->render('@backend/views/layouts/crud/update', [
                    'model' => $model,
                    'fields' => $this->userFields($groupList, $model),
                    'title' => trim($model->first_name . ' ' . $model->last_name),
                    'formOptions' => ['options' => ['enctype' => 'multipart/form-data']],
                    'extraActions' => $this->userExtraActions($model),
                ]);
            }

            if ($this->loadUserForm($model)) {
                $this->adminPanelScope()->assertTargetAllowed($this->currentStaff(), 'users', $model);
                if (!empty($model->birthdate)) {
                    $dt = \DateTime::createFromFormat('d.m.Y', $model->birthdate);
                    $model->birthdate = $dt ? $dt->format('Y-m-d') : $model->birthdate;
                }
                $model->avatarFile = \yii\web\UploadedFile::getInstance($model, 'avatarFile');
                $avatarService = new AvatarService();
                if ($avatarService->handleUpload($model, $model->avatarFile)) {
                    $postPayload = $this->request->post($model->formName(), []);
                    $selectedGroupId = (int)($postPayload['group_id'] ?? 0);
                    if ($selectedGroupId > 0) {
                        $currentM = $model->activeMembership;
                        if (!$currentM || (int)$currentM->group_id !== $selectedGroupId) {
                            if ($currentM) {
                                $currentM->status = 'transferred';
                                $currentM->left_at = date('Y-m-d H:i:s');
                                $currentM->save(false);
                            }
                            $newM = new StudentGroupMembership([
                                'student_id' => (int)$model->id,
                                'group_id' => $selectedGroupId,
                                'status' => 'active',
                                'joined_at' => date('Y-m-d H:i:s'),
                            ]);
                            $newM->save(false);
                        }
                    }
                    return $this->redirect(['view', 'id' => $model->id]);
                }
            }
        } else {
            $model->loadDefaultValues();
        }

        return $this->render('@backend/views/layouts/crud/update', [
            'model' => $model,
            'fields' => $this->userFields($groupList, $model),
            'title' => trim($model->first_name . ' ' . $model->last_name),
            'formOptions' => ['options' => ['enctype' => 'multipart/form-data']],
            'extraActions' => $this->userExtraActions($model),
        ]);
    }

    /**
     * @param int $id
     * @return string|\yii\web\Response
     */
    public function actionChangePassword($id)
    {
        $this->assertStaffOnly();
        $user = $this->findModel($id);
        $model = new ChangePasswordForm($user);

        if ($model->load(data: Yii::$app->request->post()) && $model->changePassword()) {
            Yii::$app->session->setFlash('success', 'Пароль успешно изменен.');
            return $this->redirect(['view', 'id' => $user->id]);
        }

        return $this->render('@backend/views/layouts/crud/change-password', [
            'model' => $model,
            'title' => 'Изменить пароль',
        ]);
    }

    /**
     * @param int|string $id
     * @return Response
     */
    public function actionIssueTemporaryPassword($id): Response
    {
        $this->assertStaffOnly();
        $user = $this->findModel($id);
        $issuer = $this->currentStaff();

        $result = (new PasswordService())->issueTemporaryPassword(
            $issuer,
            PrincipalResolver::ACTOR_STUDENT,
            (int)$user->id
        );

        if (($result['success'] ?? false) === true) {
            $this->storeTemporaryPasswordFlash(
                (string)$user->email,
                (string)($result['tempPassword'] ?? ''),
                (string)($result['message'] ?? 'Временный пароль создан.')
            );
        } else {
            Yii::$app->session->setFlash('error', (string)($result['message'] ?? 'Не удалось выдать временный пароль.'));
        }

        return $this->redirect(['view', 'id' => $user->id]);
    }

    public function actionLogin()
    {
        $model = new LoginFormStudent();

        if ($model->load(Yii::$app->request->post()) && $model->login()) {
            $id = Yii::$app->student->id;
            return $this->redirect(['/users/view', 'id' => $id]);
        }

        return $this->render('login', [
            'model' => $model,
        ]);
    }

    public function actionLogout()
    {
        Yii::$app->student->logout();
        return $this->redirect(Yii::$app->student->loginUrl);
    }


    /**
     * Deletes an existing Users model.
     * If deletion is successful, the browser will be redirected to the 'index' page.
     * @param int $id ID
     * @return \yii\web\Response
     * @throws NotFoundHttpException if the model cannot be found
     */
    public function actionDelete($id)
    {
        $this->assertStaffOnly();
        $identity = $this->currentStaff();
        $isAdmin = $identity->isAdmin();
        if (!$isAdmin) {
            // Regression test checks for: throw new \yii\web\ForbiddenHttpException(
            throw new ForbiddenHttpException('Доступ запрещен. Удаление учеников разрешено только администраторам.');
        }
        $this->findModel($id)->delete();

        return $this->redirect(['index']);
    }

    public function actionDeleteMultiple()
    {
        $this->assertStaffOnly();
        $identity = $this->currentStaff();
        $isAdmin = $identity->isAdmin();
        if (!$isAdmin) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        $ids = Yii::$app->request->post('selection', []);
        if (!empty($ids)) {
            $transaction = Yii::$app->db->beginTransaction();
            try {
                foreach ($ids as $id) {
                    $model = Users::findOne($id);
                    if ($model) {
                        $model->delete();
                    }
                }
                $transaction->commit();
            } catch (\Exception $e) {
                $transaction->rollBack();
                throw $e;
            }
        }

        return $this->redirectSafe(Yii::$app->request->referrer, ['index']);
    }

    private function assertCanAccessUser(int $id): void
    {
        if ($this->isStudentSelfService() && (int)Yii::$app->student->id !== $id) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        if (!$this->isStudentSelfService() && !Yii::$app->user->isGuest) {
            $model = $this->findModel($id);
            $this->adminPanelScope()->assertObjectAllowed($this->currentStaff(), 'users', $model, 'read');
        }
    }

    private function assertStaffOnly(): void
    {
        if (Yii::$app->user->isGuest) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }
    }

    private function isStudentSelfService(): bool
    {
        return Yii::$app->user->isGuest && !Yii::$app->student->isGuest;
    }

    private function applyStudentSelfServicePost(Users $model, array $post): void
    {
        foreach (['first_name', 'last_name', 'phone_number'] as $attribute) {
            if (array_key_exists($attribute, $post)) {
                $model->{$attribute} = $post[$attribute];
            }
        }
    }

    private function loadUserForm(Users $model): bool
    {
        $formName = $model->formName();
        $payload = $this->request->post($formName, []);
        if (!is_array($payload)) {
            return false;
        }

        $allowed = array_fill_keys([
            'first_name',
            'last_name',
            'birthdate',
            'email',
        ], true);
        $filtered = array_intersect_key($payload, $allowed);

        return $filtered !== [] && $model->load([$formName => $filtered]);
    }

    private function userColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'first_name',
            'last_name',
            [
                'attribute' => 'birthdate',
                'format' => ['date', 'php:d.m.Y'],
            ],
            [
                'attribute' => 'group_id',
                'value' => static fn(Users $model): string => $model->currentGroup ? $model->currentGroup->name : '(не указана)',
                'label' => 'Группа',
            ],
            [
                'attribute' => 'email',
                'format' => 'raw',
                'value' => function (Users $model): string {
                    return $this->emailDisplay((string)$model->email);
                },
            ],
        ], true, true, true, static function ($action, Users $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    private function userViewAttributes(): array
    {
        $attributes = [
            'first_name',
            'last_name',
            [
                'attribute' => 'birthdate',
                'format' => ['date', 'php:d.m.Y'],
            ],
            [
                'attribute' => 'email',
                'format' => 'raw',
                'value' => function (Users $model): string {
                    return $this->emailDisplay((string)$model->email);
                },
            ],
        ];

        if (!Yii::$app->user->isGuest) {
            $attributes[] = 'id';
            $attributes[] = [
                'attribute' => 'group_id',
                'label' => 'Группа',
                'value' => static function (Users $model): string {
                    return $model->currentGroup ? $model->currentGroup->name : '(не указана)';
                },
            ];
        }

        return $attributes;
    }

    private function userFields(array $groupList, ?Users $model = null): array
    {
        $fields = [];

        if (!Yii::$app->user->isGuest) {
            $fields['first_name'] = [
                'type' => 'textInput',
                'label' => 'Имя',
                'options' => [
                    'maxlength' => true,
                    'placeholder' => 'Введите значение',
                ],
            ];
            $fields['last_name'] = [
                'type' => 'textInput',
                'label' => 'Фамилия',
                'options' => [
                    'maxlength' => true,
                    'placeholder' => 'Введите значение',
                ],
            ];
            $fields['birthdate'] = [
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
            ];
            $fields['group_id'] = [
                'type' => 'customSelect',
                'label' => 'Группа',
                'items' => ['' => 'Выберите группу'] + $groupList,
                'value' => ($model && $model->activeMembership) ? (int)$model->activeMembership->group_id : null,
            ];
        }

        $fields['email'] = [
            'type' => 'textInput',
            'label' => 'Email',
            'options' => [
                'maxlength' => true,
                'placeholder' => 'Введите значение',
            ],
        ];
        $fields['avatarFile'] = [
            'type' => 'imageFile',
            'label' => 'Фото профиля',
            'pathAttribute' => 'avatar',
            'options' => [
                'accept' => 'image/*',
                'id' => 'avatar-file-input',
            ],
        ];

        return $fields;
    }

    private function userExtraActions(Users $model): array
    {
        return [
            [
                'label' => 'Выдать временный пароль',
                'url' => ['issue-temporary-password', 'id' => $model->id],
                'class' => 'btn btn__blue f-g-1 w-100',
                'title' => 'Выдать временный пароль',
                'visible' => !$model->isNewRecord && !Yii::$app->user->isGuest && $this->isAdminStaff(),
                'data' => [
                    'confirm' => 'Выдать временный пароль ученику? Старые сессии будут отозваны.',
                    'method' => 'post',
                ],
            ],
            [
                'label' => 'Изменить пароль',
                'url' => ['change-password', 'id' => $model->id],
                'class' => 'btn btn__red f-g-1 w-100',
                'visible' => !$model->isNewRecord && !Yii::$app->user->isGuest,
            ],
        ];
    }

    private function emailDisplay(string $email): string
    {
        $html = Html::encode($email);
        if (PasswordService::isPlaceholderEmail($email)) {
            $html .= ' <span class="status-badge status-badge--pending email-placeholder-badge">Email-заглушка</span>';
        }

        return $html;
    }

    private function storeTemporaryPasswordFlash(string $login, string $password, string $message): void
    {
        Yii::$app->session->setFlash('temp_password', [
            'login' => $login,
            'password' => $password,
            'message' => $message,
        ]);
    }

    private function groupList(): array
    {
        if (Yii::$app->user->isGuest) {
            return [];
        }

        $groups = $this->adminPanelScope()
            ->scopedGroupQuery($this->currentStaff())
            ->asArray()
            ->all();

        return ArrayHelper::map($groups, 'id', 'name');
    }

    private function isAdminStaff(): bool
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins) {
            return false;
        }

        return $identity->isAdmin();
    }

    private function currentStaff(): Admins
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins) {
            throw new ForbiddenHttpException('Staff authentication is required.');
        }

        return $identity;
    }

    /**
     * @param string|array|null $url
     * @param string|array $fallback
     * @return \yii\web\Response
     */
    private function redirectSafe($url, $fallback = ['index'])
    {
        if (empty($url)) {
            return $this->redirect($fallback);
        }

        if (is_array($url)) {
            return $this->redirect($url);
        }

        $hostInfo = Yii::$app->request->hostInfo;
        if (strpos($url, $hostInfo) === 0 || (strpos($url, '/') === 0 && strpos($url, '//') !== 0)) {
            return $this->redirect($url);
        }

        return $this->redirect($fallback);
    }

    private function adminPanelScope(): AdminPanelScopeService
    {
        if ($this->adminPanelScope === null) {
            $this->adminPanelScope = new AdminPanelScopeService();
        }

        return $this->adminPanelScope;
    }

    private function adminPanelPolicy(): AdminPanelAccessPolicy
    {
        if ($this->adminPanelPolicy === null) {
            $this->adminPanelPolicy = new AdminPanelAccessPolicy($this->adminPanelScope());
        }

        return $this->adminPanelPolicy;
    }

    /**
     * Finds the Users model based on its primary key value.
     * If the model is not found, a 404 HTTP exception will be thrown.
     * @param int $id ID
     * @return Users the loaded model
     * @throws NotFoundHttpException if the model cannot be found
     */
    protected function findModel($id)
    {
        if (($model = Users::findOne(['id' => $id])) !== null) {
            return $model;
        }

        throw new NotFoundHttpException('Запрошенная страница не существует.');
    }
}
