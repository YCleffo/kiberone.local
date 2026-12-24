<?php

namespace backend\controllers;

use app\models\Admins;
use app\models\Tasks;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\web\Response;

/**
 * CRUD for Tasks model.
 *
 * @property \yii\web\View $view
 * @property \yii\web\Request $request
 */
class TasksController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Tasks::class;
    }

    protected function crudTitle(): string
    {
        return 'Календарь';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Tasks::class);
        return $this->directionLabel((string) $model->direction);
    }

    protected function crudSearchColumns(): array
    {
        return [
            'description',
            'direction',
        ];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'date',
                'value' => static function (Tasks $model): string {
                    return Yii::$app->formatter->asDate($model->date, 'php:d.m.Y');
                },
            ],
            [
                'attribute' => 'time',
                'value' => static function (Tasks $model): string {
                    return Yii::$app->formatter->asTime($model->time, 'php:H:i');
                },
            ],
            'description:ntext',
            [
                'attribute' => 'direction',
                'value' => function (Tasks $model): string {
                    return $this->directionLabel((string) $model->direction);
                },
                'label' => 'Тип',
            ],
            [
                'attribute' => 'admin_id',
                'format' => 'raw',
                'value' => static function (Tasks $model): string {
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
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'date',
                'value' => static function (Tasks $model): string {
                    return Yii::$app->formatter->asDate($model->date, 'php:d.m.Y');
                },
            ],
            [
                'attribute' => 'time',
                'value' => static function (Tasks $model): string {
                    return Yii::$app->formatter->asTime($model->time, 'php:H:i');
                },
            ],
            'description:ntext',
            [
                'attribute' => 'direction',
                'value' => function (Tasks $model): string {
                    return $this->directionLabel((string) $model->direction);
                },
                'label' => 'Тип',
            ],
            [
                'attribute' => 'admin_id',
                'format' => 'raw',
                'value' => static function (Tasks $model): string {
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
        ];
    }

    /**
     * @return string|Response
     */
    public function actionCreate()
    {
        $model = new Tasks();
        $model->date = date('d-m-Y');
        $admins = $this->adminOptions();

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $model->title = $model->direction;
            $this->assertAdminPanelTargetAllowed($model);
            $this->normalizeDateForSave($model);

            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Мероприятие добавлено.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        if (!Yii::$app->request->isPost) {
            $model->loadDefaultValues();
        }

        return $this->render('create', [
            'model' => $model,
            'fields' => $this->taskFields($admins),
            'title' => 'Добавление мероприятия',
        ]);
    }

    /**
     * @param int|string $id
     * @return string|Response
     */
    public function actionUpdate($id)
    {
        $model = $this->requireCrudModel($this->findModel($id), Tasks::class);
        $admins = $this->adminOptions();
        $this->normalizeDateForForm($model);

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $model->title = $model->direction;
            $this->assertAdminPanelTargetAllowed($model);
            $this->normalizeDateForSave($model);

            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Мероприятие обновлено.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render('update', [
            'model' => $model,
            'fields' => $this->taskFields($admins),
            'title' => $this->directionLabel((string) $model->direction),
        ]);
    }

    private function taskFields(array $admins): array
    {
        return [
            'date' => [
                'type' => 'datePicker',
                'label' => 'Дата',
                'placeholder' => 'Выберите дату',
                'pluginOptions' => [
                    'autoclose' => true,
                    'format' => 'dd.mm.yyyy',
                    'todayHighlight' => true,
                    'orientation' => 'bottom auto',
                    'language' => 'ru',
                ],
            ],
            'time' => [
                'type' => 'input',
                'inputType' => 'time',
                'label' => 'Время',
                'options' => [
                    'min' => '00:00',
                    'max' => '23:00',
                    'step' => '3600',
                ],
            ],
            'description' => [
                'type' => 'textarea',
                'label' => 'Описание',
                'options' => [
                    'rows' => 6,
                    'placeholder' => 'Введите значение',
                ],
            ],
            'direction' => [
                'type' => 'customSelect',
                'label' => 'Тип',
                'items' => [
                    '' => 'Выберите тип',
                    'note' => 'Заметка',
                    'task' => 'Задача',
                ],
            ],
            'admin_id' => [
                'type' => 'customSelect',
                'label' => 'Администратор',
                'items' => ['' => 'Выберите админа'] + $admins,
            ],
        ];
    }

    private function adminOptions(): array
    {
        $identity = Yii::$app->user->identity;
        $isAdmin = $identity instanceof Admins && $identity->isAdmin();
        $adminId = $identity instanceof Admins ? (int) $identity->id : (int) Yii::$app->user->id;
        $adminQuery = $isAdmin ? Admins::find() : Admins::find()->where(['id' => $adminId]);

        return ArrayHelper::map($adminQuery->all(), 'id', static function (Admins $admin): string {
            return $admin->first_name . ' ' . $admin->last_name;
        });
    }

    private function normalizeDateForSave(Tasks $model): void
    {
        if (empty($model->date)) {
            return;
        }

        $dt = \DateTime::createFromFormat('d.m.Y', $model->date);
        $model->date = $dt ? $dt->format('Y-m-d') : $model->date;
    }

    private function normalizeDateForForm(Tasks $model): void
    {
        if (empty($model->date)) {
            return;
        }

        $dt = \DateTime::createFromFormat('Y-m-d', $model->date);
        $model->date = $dt ? $dt->format('d.m.Y') : $model->date;
    }

    private function directionLabel(string $direction): string
    {
        $translations = [
            'task' => 'Задача',
            'note' => 'Заметка',
            'happy' => 'День рождения',
            'unknown' => 'Неизвестно',
        ];

        return $translations[$direction] ?? 'Неизвестно';
    }
}
