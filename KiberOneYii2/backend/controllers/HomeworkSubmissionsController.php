<?php

namespace backend\controllers;

use app\models\HomeworkSubmission;
use app\models\HomeworkSubmissionSearch;
use backend\components\crud\CrudGridConfig;
use backend\components\crud\StatusBadge;
use yii\db\ActiveRecord;
use yii\helpers\Url;

class HomeworkSubmissionsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return HomeworkSubmission::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return HomeworkSubmissionSearch::class;
    }

    protected function crudSearchAttribute(): ?string
    {
        return 'content';
    }

    protected function crudTitle(): string
    {
        return 'Ответы на задания';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить ответ';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return 'Редактировать ответ';
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, HomeworkSubmission::class);
        return 'Ответ #' . $model->id;
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            'homework_assignment_id',
            [
                'label' => 'Домашнее задание',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $submission): string {
                    $homework = $submission->homework;
                    if (!$homework) {
                        return '<span class="not-set">-</span>';
                    }

                    return CrudGridConfig::refLink(
                        $homework->title,
                        (int)$homework->id,
                        ['homeworks/view', 'id' => (int)$homework->id]
                    );
                },
            ],
            [
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $submission): string {
                    $student = $submission->student;
                    if (!$student) {
                        return '<span class="not-set">-</span>';
                    }

                    return CrudGridConfig::refLink(
                        trim($student->first_name . ' ' . $student->last_name),
                        (int)$student->id,
                        ['users/view', 'id' => (int)$student->id]
                    );
                },
            ],
            'content:ntext',
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
        ], true, false, true, static function (string $action, HomeworkSubmission $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            'homework_assignment_id',
            [
                'label' => 'Домашнее задание',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $submission): string {
                    $homework = $submission->homework;
                    if (!$homework) {
                        return '<span class="not-set">-</span>';
                    }

                    return CrudGridConfig::refLink(
                        $homework->title,
                        (int)$homework->id,
                        ['homeworks/view', 'id' => (int)$homework->id]
                    );
                },
            ],
            [
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $submission): string {
                    $student = $submission->student;
                    if (!$student) {
                        return '<span class="not-set">-</span>';
                    }

                    return CrudGridConfig::refLink(
                        trim($student->first_name . ' ' . $student->last_name),
                        (int)$student->id,
                        ['users/view', 'id' => (int)$student->id]
                    );
                },
            ],
            'content:ntext',
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (HomeworkSubmission $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            'tutor_comment:ntext',
            [
                'attribute' => 'submitted_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
            [
                'attribute' => 'checked_at',
                'format' => ['datetime', 'php:d.m.Y H:i'],
            ],
        ];
    }

    protected function crudFields(): array
    {
        return [
            'homework_assignment_id' => [
                'type' => 'textInput',
                'label' => 'Назначение ДЗ (ID)',
            ],
            'content' => [
                'type' => 'textarea',
                'label' => 'Решение',
                'options' => ['rows' => 6],
            ],
            'status' => [
                'type' => 'customSelect',
                'label' => 'Статус',
                'items' => [
                    '' => 'Выберите статус',
                    HomeworkSubmission::STATUS_NOT_SUBMITTED => 'Не сдано',
                    HomeworkSubmission::STATUS_SUBMITTED => 'Сдано',
                    HomeworkSubmission::STATUS_IN_REVIEW => 'На проверке',
                    HomeworkSubmission::STATUS_ACCEPTED => 'Принято',
                    HomeworkSubmission::STATUS_REVISION_REQUIRED => 'На доработку',
                ],
            ],
            'tutor_comment' => [
                'type' => 'textarea',
                'label' => 'Комментарий тьютора',
                'options' => ['rows' => 6],
            ],
            'submitted_at' => [
                'type' => 'textInput',
                'label' => 'Дата сдачи',
            ],
            'checked_at' => [
                'type' => 'textInput',
                'label' => 'Дата проверки',
            ],
        ];
    }

    /**
     * Карта статусов сдачи ДЗ для плашек: значение => [русская метка, вариант].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function statusBadgeMap(): array
    {
        return [
            HomeworkSubmission::STATUS_NOT_SUBMITTED => ['Не сдано', 'info'],
            HomeworkSubmission::STATUS_SUBMITTED => ['Сдано', 'warn'],
            HomeworkSubmission::STATUS_IN_REVIEW => ['На проверке', 'warn'],
            HomeworkSubmission::STATUS_ACCEPTED => ['Принято', 'ok'],
            HomeworkSubmission::STATUS_REVISION_REQUIRED => ['На доработку', 'bad'],
        ];
    }

    protected function beforeValidateCrudCreate(ActiveRecord $model): void
    {
        if ($model instanceof HomeworkSubmission) {
            $model->submitted_at = $model->submitted_at ?: date('Y-m-d H:i:s');
        }
    }
}
