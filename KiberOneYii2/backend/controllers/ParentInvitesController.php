<?php

namespace backend\controllers;

use app\models\ParentInvites;
use app\models\ParentInvitesSearch;
use backend\components\crud\CrudGridConfig;
use backend\services\audit\SecurityEventService;
use Yii;
use yii\db\ActiveRecord;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;
use yii\web\ServerErrorHttpException;

/**
 * CRUD for ParentInvites model.
 *
 * @property-read \yii\web\Request $request
 */
class ParentInvitesController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return ParentInvites::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return ParentInvitesSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'student_id';
    }

    protected function crudTitle(): string
    {
        return 'Инвайты';
    }

    protected function crudCreateTitle(): string
    {
        return 'Создать инвайт';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, ParentInvites::class);
        return 'Редактировать инвайт #' . $model->id;
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, ParentInvites::class);
        return 'Инвайт #' . $model->id;
    }

    protected function crudGridOptions(): array
    {
        return [
            'rowOptions' => static function (ParentInvites $model): array {
                if ($model->used_by) {
                    return ['class' => 'parent-invite-row-used'];
                }
                if ($model->isExpired()) {
                    return ['class' => 'parent-invite-row-expired'];
                }

                return [];
            },
        ];
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'value' => static function (ParentInvites $model): string {
                    return $model->student ? $model->student->first_name . ' ' . $model->student->last_name : '-';
                },
            ],
            [
                'attribute' => 'created_by',
                'label' => 'Создан',
                'value' => static function (ParentInvites $model): string {
                    return $model->createdBy ? $model->createdBy->first_name . ' ' . $model->createdBy->last_name : '-';
                },
            ],
            [
                'attribute' => 'used_by',
                'label' => 'Использован',
                'value' => static function (ParentInvites $model): string {
                    return $model->used_by ? 'Родитель #' . $model->used_by : '-';
                },
            ],
            [
                'label' => 'Статус',
                'value' => static function (ParentInvites $model): string {
                    if ($model->used_by) {
                        return 'Использован';
                    }
                    if ($model->isExpired()) {
                        return 'Истек';
                    }

                    return 'Активен';
                },
            ],
            [
                'attribute' => 'expires_at',
                'label' => 'Действует до',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ], true, true);
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'student_id',
            'created_by',
            'used_by',
            'used_at',
            'expires_at',
        ];
    }

    protected function crudFields(): array
    {
        return [
            'student_id' => ['type' => 'textInput'],
        ];
    }

    /**
     * @return string|Response
     */
    public function actionCreate()
    {
        $model = new ParentInvites();
        $model->created_by = (int) Yii::$app->user->id;
        $model->expires_at = date('Y-m-d H:i:s', strtotime('+7 days'));
        $model->loadDefaultValues();

        return $this->render('create', [
            'model' => $model,
            'fields' => $this->crudFields(),
            'formOptions' => ['action' => ['generate']],
            'title' => $this->crudCreateTitle(),
        ]);
    }

    /**
     * @return string|Response
     */
    public function actionGenerate()
    {
        if (!Yii::$app->request->isPost) {
            throw new MethodNotAllowedHttpException('Разрешен только метод POST.');
        }

        $identity = $this->currentAdmin();

        $roleLower = mb_strtolower((string) $identity->role, 'UTF-8');
        $isAdmin = $roleLower === 'администратор' || $roleLower === 'admin';
        if (!$isAdmin) {
            throw new ForbiddenHttpException('Доступ запрещен.');
        }

        $model = new ParentInvites();
        if ($model->load(Yii::$app->request->post())) {
            $model->created_by = (int) Yii::$app->user->id;
            $model->expires_at = date('Y-m-d H:i:s', strtotime('+7 days'));
            $model->setScenario(ParentInvites::SCENARIO_GENERATE);

            $plainCode = ParentInvites::generateCanonicalCode();
            $model->token_hash = ParentInvites::hashCode($plainCode);
            $model->code = null;

            if ($model->save()) {
                (new SecurityEventService())->record('invite.generate', 'success', [
                    'student_id' => $model->student_id,
                    'invite_id' => $model->id,
                ]);
                Yii::$app->session->setFlash('success', 'Приглашение создано.');

                return $this->render('show-code', [
                    'plainCode' => $plainCode,
                    'model' => $model,
                ]);
            }

            Yii::error('Failed to save parent invite: ' . json_encode($model->getErrors()), __METHOD__);
            throw new ServerErrorHttpException('Не удалось сохранить приглашение.');
        }

        throw new BadRequestHttpException('Неверный запрос.');
    }

    /**
     * @param int|string $id
     * @return string|Response
     */
    public function actionUpdate($id)
    {
        $model = $this->requireCrudModel($this->findModel($id), ParentInvites::class);
        $oldCode = $model->code;
        $oldHash = $model->token_hash;

        if (Yii::$app->request->isPost && $model->load(Yii::$app->request->post())) {
            $model->code = $oldCode;
            $model->token_hash = $oldHash;
            if ($model->save()) {
                Yii::$app->session->setFlash('success', 'Приглашение обновлено.');
                return $this->redirect(['view', 'id' => $model->id]);
            }
        }

        return $this->render('update', [
            'model' => $model,
            'fields' => $this->crudFields(),
            'title' => $this->crudUpdateTitle($model),
        ]);
    }
}
