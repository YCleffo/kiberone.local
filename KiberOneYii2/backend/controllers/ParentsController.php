<?php

namespace backend\controllers;

use app\models\AdminNotifications;
use app\models\ChangePasswordForm;
use app\models\Parents;
use app\models\ParentsSearch;
use backend\components\auth\PrincipalResolver;
use backend\components\crud\CrudGridConfig;
use backend\services\auth\PasswordService;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\Response;

/**
 * CRUD for Parents model.
 */
class ParentsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Parents::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return ParentsSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'first_name';
    }

    protected function crudTitle(): string
    {
        return 'Родители';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Parents::class);
        return $model->first_name . ' ' . $model->last_name;
    }

    protected function crudColumns(): array
    {
        $parentsSearch = Yii::$app->request->get('ParentsSearch', []);
        $selectedStatus = is_array($parentsSearch) ? ($parentsSearch['status'] ?? '') : '';

        return [
            CrudGridConfig::serialColumn(),
            'id',
            'first_name',
            'last_name',
            'email:email',
            'phone',
            [
                'attribute' => 'child_name_hint',
                'label' => 'Ученик (подсказано)',
                'value' => static function (Parents $model): string {
                    return $model->child_name_hint ?: '-';
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Parents $model): string {
                    return self::statusBadge((string) $model->status);
                },
                'filter' => Yii::$app->view->renderFile(Yii::getAlias('@backend/views/layouts/_custom_select.php'), [
                    'id' => 'parents-status-filter',
                    'name' => 'ParentsSearch[status]',
                    'options' => [
                        '' => 'Все статусы',
                        'pending' => 'В обработке',
                        'active' => 'Активен',
                        'rejected' => 'Отклонен',
                    ],
                    'selectedValue' => $selectedStatus,
                    'title' => 'Фильтр по статусу',
                ]),
            ],
            CrudGridConfig::checkboxColumn(),
            [
                'class' => \yii\grid\ActionColumn::class,
                'template' => '<div class="f g12 faic">{link} {approve} {reject} {tempPassword} {view} {update} {delete}</div>',
                'buttons' => [
                    'approve' => static function (string $url, Parents $model): string {
                        if ($model->status === 'active') {
                            return '';
                        }

                        return Html::a('Одобрить', ['approve', 'id' => $model->id], [
                            'title' => 'Одобрить',
                            'data-confirm' => 'Вы уверены, что хотите одобрить этого родителя?',
                            'data-method' => 'post',
                            'class' => 'btn btn__blue btn-sm pointer',
                        ]);
                    },
                    'reject' => static function (string $url, Parents $model): string {
                        if ($model->status === 'rejected') {
                            return '';
                        }

                        return Html::a('Отклонить', ['reject', 'id' => $model->id], [
                            'title' => 'Отклонить',
                            'data-confirm' => 'Вы уверены, что хотите отклонить эту заявку?',
                            'data-method' => 'post',
                            'class' => 'btn btn__red btn-sm pointer',
                        ]);
                    },
                    'link' => static function (string $url, Parents $model): string {
                        return Html::a('Привязать', ['parent-student/create', 'ParentStudent[parent_id]' => $model->id], [
                            'title' => 'Привязать к ученику',
                            'class' => 'btn btn__blue btn-sm pointer',
                        ]);
                    },
                    'tempPassword' => function (string $url, Parents $model): string {
                        $action = $this->temporaryPasswordAction($model);

                        return Html::a($action['label'], $action['url'], [
                            'title' => $action['title'],
                            'data' => $action['data'],
                            'class' => 'btn btn__blue btn-sm pointer',
                        ]);
                    },
                ],
                'urlCreator' => static function (string $action, Parents $model, mixed $key, int $index, \yii\grid\ActionColumn $column): string {
                    return Url::toRoute([$action, 'id' => $model->id]);
                },
            ],
        ];
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        $model = $this->requireCrudModel($model, Parents::class);
        return [
            'id',
            'first_name',
            'last_name',
            'email:email',
            'phone',
            [
                'attribute' => 'child_name_hint',
                'label' => 'Ученик (подсказано)',
                'value' => $model->child_name_hint ?: '-',
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Parents $model): string {
                    return self::statusBadge((string) $model->status);
                },
            ],
            [
                'attribute' => 'created_at',
                'label' => 'Создан',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'updated_at',
                'label' => 'Обновлен',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    protected function crudViewParams(ActiveRecord $model): array
    {
        if (!$model instanceof Parents) {
            return [];
        }

        return [
            'extraActions' => [
                $this->temporaryPasswordAction($model),
            ],
        ];
    }

    /**
     * @return string|Response
     */
    public function actionCreate()
    {
        $model = new Parents();
        $model->setScenario(Parents::SCENARIO_CREATE);

        if ($this->request->isPost && $this->loadParentForm($model) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Родитель добавлен.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        if (!$this->request->isPost) {
            $model->loadDefaultValues();
        }

        return $this->render('create', [
            'model' => $model,
            'fields' => $this->parentFields($model),
            'title' => 'Добавить родителя',
        ]);
    }

    /**
     * @param int|string $id
     * @return string|Response
     */
    public function actionUpdate($id)
    {
        $model = $this->requireCrudModel($this->findModel($id), Parents::class);

        if ($this->request->isPost && $this->loadParentForm($model) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Данные родителя сохранены.');
            return $this->redirect(['view', 'id' => $model->id]);
        }

        return $this->render('update', [
            'model' => $model,
            'fields' => $this->parentFields($model),
            'title' => 'Редактировать родителя: ' . $model->first_name . ' ' . $model->last_name,
            'extraActions' => [
                $this->temporaryPasswordAction($model),
                [
                    'label' => 'Изменить пароль',
                    'url' => ['change-password', 'id' => $model->id],
                    'class' => 'btn btn__red f-g-1 w-100',
                ],
            ],
        ]);
    }

    /**
     * @param int|string $id
     * @return Response
     */
    public function actionApprove($id): Response
    {
        $model = $this->requireCrudModel($this->findModel($id), Parents::class);
        $model->status = 'active';
        if ($model->save(false)) {
            AdminNotifications::push(AdminNotifications::TYPE_PARENT_LINKED, [
                'parent_id' => $model->id,
                'name' => $model->first_name . ' ' . $model->last_name,
                'email' => $model->email,
            ]);
            Yii::$app->session->setFlash('success', 'Родитель успешно одобрен.');
        } else {
            Yii::$app->session->setFlash('error', 'Ошибка при одобрении родителя.');
        }

        return $this->redirect(['index']);
    }

    /**
     * @param int|string $id
     * @return Response
     */
    public function actionReject($id): Response
    {
        $model = $this->requireCrudModel($this->findModel($id), Parents::class);
        $model->status = 'rejected';
        if ($model->save(false)) {
            AdminNotifications::push(AdminNotifications::TYPE_PARENT_REJECTED, [
                'parent_id' => $model->id,
                'name' => $model->first_name . ' ' . $model->last_name,
                'email' => $model->email,
            ]);
            Yii::$app->session->setFlash('warning', 'Заявка родителя отклонена.');
        } else {
            Yii::$app->session->setFlash('error', 'Ошибка при отклонении заявки.');
        }

        return $this->redirect(['index']);
    }

    /**
     * @param int|string $id
     * @return string|Response
     */
    public function actionChangePassword($id)
    {
        $user = $this->requireCrudModel($this->findModel($id), Parents::class);
        $model = new ChangePasswordForm($user);

        if ($model->load(Yii::$app->request->post()) && $model->changePassword()) {
            Yii::$app->session->setFlash('success', 'Пароль успешно изменен.');
            return $this->redirect(['view', 'id' => $user->id]);
        }

        return $this->render('change-password', [
            'model' => $model,
            'title' => 'Изменение пароля',
        ]);
    }

    /**
     * @param int|string $id
     * @return Response
     */
    public function actionIssueTemporaryPassword($id): Response
    {
        $parent = $this->requireCrudModel($this->findModel($id), Parents::class);
        $issuer = Yii::$app->user->identity;

        if (!is_object($issuer)) {
            Yii::$app->session->setFlash('error', 'Требуется авторизация администратора.');
            return $this->redirectSafe(Yii::$app->request->referrer, ['view', 'id' => $parent->id]);
        }

        $result = (new PasswordService())->issueTemporaryPassword(
            $issuer,
            PrincipalResolver::ACTOR_PARENT,
            (int)$parent->id
        );

        if (($result['success'] ?? false) === true) {
            $message = (string)($result['message'] ?? 'Временный пароль создан.');
            if (($result['emailed'] ?? false) !== true) {
                $message .= ' Передайте его родителю вручную.';
            }
            if (!empty($result['tempPassword'])) {
                Yii::$app->session->setFlash('temp_password', [
                    'login' => (string)$parent->email,
                    'password' => (string)$result['tempPassword'],
                    'message' => $message,
                ]);
            }
            Yii::$app->session->setFlash('success', 'Временный пароль создан.');
        } else {
            Yii::$app->session->setFlash('error', (string)($result['message'] ?? 'Не удалось выдать временный пароль.'));
        }

        return $this->redirectSafe(Yii::$app->request->referrer, ['view', 'id' => $parent->id]);
    }

    private static function statusBadge(string $status): string
    {
        $statuses = [
            'pending' => '<span class="status-badge status-badge--pending">В обработке</span>',
            'active' => '<span class="status-badge status-badge--success">Активен</span>',
            'rejected' => '<span class="status-badge status-badge--danger">Отклонен</span>',
        ];

        return $statuses[$status] ?? Html::encode($status);
    }

    private function parentFields(Parents $model): array
    {
        $fields = [
            'first_name' => [
                'type' => 'textInput',
                'label' => 'Имя',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите имя'],
            ],
            'last_name' => [
                'type' => 'textInput',
                'label' => 'Фамилия',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите фамилию'],
            ],
            'email' => [
                'type' => 'textInput',
                'label' => 'Email',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите email'],
            ],
        ];

        if ($model->isNewRecord) {
            $fields['password'] = [
                'type' => 'passwordInput',
                'label' => 'Пароль',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите пароль'],
            ];
        }

        return $fields + [
            'phone' => [
                'type' => 'textInput',
                'label' => 'Телефон',
                'options' => ['maxlength' => true, 'placeholder' => 'Введите телефон'],
            ],
            'status' => [
                'type' => 'customSelect',
                'label' => 'Статус',
                'items' => [
                    'pending' => 'В обработке',
                    'active' => 'Активен',
                    'rejected' => 'Отклонён',
                ],
            ],
            'child_name_hint' => [
                'type' => 'textInput',
                'label' => 'Подсказка по ФИО ребёнка (при регистрации)',
                'options' => [
                    'maxlength' => true,
                    'placeholder' => 'Указано родителем при регистрации',
                ],
            ],
        ];
    }

    private function loadParentForm(Parents $model): bool
    {
        $formName = $model->formName();
        $payload = $this->request->post($formName, []);
        if (!is_array($payload)) {
            return false;
        }

        $attributes = ['first_name', 'last_name', 'email', 'phone', 'status', 'child_name_hint'];
        if ($model->isNewRecord) {
            $attributes[] = 'password';
        }
        $filtered = array_intersect_key($payload, array_fill_keys($attributes, true));

        return $filtered !== [] && $model->load([$formName => $filtered]);
    }

    private function temporaryPasswordAction(Parents $model): array
    {
        return [
            'label' => 'Временный пароль',
            'url' => ['issue-temporary-password', 'id' => $model->id],
            'title' => 'Выдать временный пароль',
            'class' => 'btn btn__blue f-g-1 w-100',
            'data' => [
                'confirm' => 'Выдать временный пароль родителю? Старые сессии будут отозваны.',
                'method' => 'post',
            ],
        ];
    }
}
