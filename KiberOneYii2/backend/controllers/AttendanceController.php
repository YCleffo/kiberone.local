<?php

namespace backend\controllers;

use app\models\Attendance;
use app\models\AttendanceSearch;
use app\models\Lesson;
use app\models\Users;
use backend\components\crud\CrudGridConfig;
use backend\components\crud\RecordAuthorshipConfig;
use backend\components\crud\StatusBadge;
use backend\components\StudentLoginLinkButton;
use backend\components\UserHint;
use Yii;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\Url;

class AttendanceController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return Attendance::class;
    }

    protected function crudSearchModelClass(): ?string
    {
        return AttendanceSearch::class;
    }

    protected function crudTitle(): string
    {
        return 'Посещаемость';
    }

    protected function crudCreateTitle(): string
    {
        return 'Добавить посещаемость';
    }

    protected function crudUpdateTitle(ActiveRecord $model): string
    {
        return $this->attendanceTitle($model);
    }

    protected function crudViewTitle(ActiveRecord $model): string
    {
        return $this->attendanceTitle($model);
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return Attendance::find()
            ->with(['student', 'lesson.group', 'createdByStaff', 'updatedByStaff']);
    }

    protected function crudSearchColumns(): array
    {
        return ['users.first_name', 'users.last_name'];
    }

    protected function crudSearchJoinRelations(): array
    {
        return ['student'];
    }

    protected function crudGridOptions(): array
    {
        return ['id' => 'gridview-id'];
    }

    protected function crudHeaderParams(): array
    {
        return array_merge(parent::crudHeaderParams(), [
            'showFilters' => true,
            // Поиск по имени ученика реализован в applyCrudDrawerFilters() через join,
            // а не через одиночный crudSearchAttribute(), поэтому включаем поле явно.
            'showSearch' => true,
            'searchPlaceholder' => 'Поиск по имени ученика',
        ]);
    }

    /**
     * {@inheritdoc}
     */
    protected function crudFilterDrawerParams(): ?array
    {
        return [
            'action' => ['index'],
            'dateRange' => true,
            'fields' => [
                'filter_status' => [
                    'label' => 'Статус',
                    'type' => 'select',
                    'options' => [
                        '' => 'Все',
                        Attendance::STATUS_PRESENT => 'Присутствовал',
                        Attendance::STATUS_ABSENT => 'Отсутствовал',
                        Attendance::STATUS_LATE => 'Опоздал',
                        Attendance::STATUS_EXCUSED => 'Уважительная',
                    ],
                ],
                'filter_comment' => [
                    'label' => 'Комментарий',
                    'type' => 'text',
                    'placeholder' => 'Введите комментарий...',
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function applyCrudDrawerFilters(ActiveDataProvider $dataProvider): void
    {
        $query = $dataProvider->query;
        $request = Yii::$app->request;

        $status = trim((string) $request->get('filter_status', ''));
        $comment = trim((string) $request->get('filter_comment', ''));
        $from = trim((string) $request->get('from', ''));
        $to = trim((string) $request->get('to', ''));

        if ($status !== '') {
            $query->andWhere(['status' => $status]);
        }
        if ($comment !== '') {
            $query->andWhere(['like', 'comment', $comment]);
        }
        if ($from !== '') {
            $query->andWhere(['>=', 'created_at', $from]);
        }
        if ($to !== '') {
            $query->andWhere(['<=', 'created_at', $to]);
        }
    }

    protected function crudColumns(): array
    {
        $columns = [
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'format' => 'raw',
                // Имя ученика ищется через общий поиск шапки (users.first_name/last_name),
                // фильтр по числовому student_id текстом вводить бессмысленно.
                'filter' => false,
                'value' => static function (Attendance $model): string {
                    return UserHint::widget([
                        'user' => $model->student,
                        'userId' => $model->student_id,
                    ]);
                },
            ],
            [
                'attribute' => 'group',
                'label' => 'Группа',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    $group = $model->lesson ? $model->lesson->group : null;
                    return $group
                        ? CrudGridConfig::refLink($group->name, (int)$group->id, ['groups/view', 'id' => (int)$group->id])
                        : '<span class="not-set">(не задан)</span>';
                },
            ],
            [
                'attribute' => 'lesson_id',
                'label' => 'Занятие',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    if (!$model->lesson) {
                        return '<span class="not-set">(не задано)</span>';
                    }

                    $title = 'Урок #' . $model->lesson->lesson_number . ' (' . Yii::$app->formatter->asDate($model->lesson->starts_at, 'php:d.m.Y') . ')';

                    return CrudGridConfig::refLink($title, (int)$model->lesson->id, ['lessons/view', 'id' => (int)$model->lesson->id]);
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            self::nullableColumn('additional_cyberon', 'Дополнительные', 'Нет'),
            self::nullableColumn('penalty', 'Штраф', 'Нет'),
            self::nullableColumn('cyberon', 'Кибероны', '0', true),
            self::yesNoColumn('restorative', 'Восстановительное', true),
            ...RecordAuthorshipConfig::gridColumns(),
        ];

        if ($this->currentAdmin()->isSuperAdmin()) {
            $columns[] = [
                'class' => \yii\grid\Column::class,
                'header' => 'Вход ученика',
                'content' => function (Attendance $model): string {
                    return StudentLoginLinkButton::render(
                        $this->currentAdmin(),
                        (int)$model->student_id,
                        Url::to(['/attendance'])
                    );
                },
                'headerOptions' => ['style' => 'width:1%;white-space:nowrap;'],
                'contentOptions' => ['style' => 'white-space:nowrap;'],
            ];
        }

        return CrudGridConfig::columns($columns, true, true, true, static function (string $action, Attendance $model): string {
            return Url::toRoute([$action, 'id' => $model->id]);
        });
    }

    protected function crudViewAttributes(ActiveRecord $model): array
    {
        return [
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    return UserHint::widget([
                        'user' => $model->student,
                        'userId' => $model->student_id,
                    ]);
                },
            ],
            [
                'attribute' => 'lesson_id',
                'label' => 'Занятие',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    if (!$model->lesson) {
                        return '<span class="not-set">(не задано)</span>';
                    }
                    return Html::encode('Урок #' . $model->lesson->lesson_number . ' (' . Yii::$app->formatter->asDate($model->lesson->starts_at, 'php:d.m.Y') . ')');
                },
            ],
            [
                'attribute' => 'status',
                'label' => 'Статус',
                'format' => 'raw',
                'value' => static function (Attendance $model): string {
                    return StatusBadge::render($model->status, self::statusBadgeMap());
                },
            ],
            self::nullableAttribute('additional_cyberon', 'Дополнительные', 'Нет'),
            self::nullableAttribute('penalty', 'Штраф', 'Нет'),
            self::nullableAttribute('penalty_count', 'Количество штрафов', '0'),
            self::nullableAttribute('cyberon', 'Кибероны', '0', true),
            self::yesNoAttribute('restorative', 'Восстановительное', true),
            'comment:ntext',
            ...RecordAuthorshipConfig::detailAttributes(),
        ];
    }

    protected function crudFields(): array
    {
        return [
            'lesson_id' => [
                'type' => 'textInput',
                'label' => 'ID Занятия',
            ],
            'student_id' => [
                'type' => 'customSelect',
                'label' => 'Ученик',
                'items' => ['' => 'Выберите ученика'] + $this->studentItems(),
            ],
            'status' => [
                'type' => 'customSelect',
                'label' => 'Статус',
                'items' => [
                    Attendance::STATUS_PRESENT => 'Присутствовал',
                    Attendance::STATUS_ABSENT => 'Отсутствовал',
                    Attendance::STATUS_LATE => 'Опоздал',
                    Attendance::STATUS_EXCUSED => 'Уважительная',
                ],
            ],
            'additional_cyberon' => [
                'type' => 'textInput',
                'label' => 'Дополнительные',
                'options' => ['placeholder' => '0'],
            ],
            'penalty' => [
                'type' => 'textInput',
                'label' => 'Штраф',
                'options' => ['placeholder' => '0'],
            ],
            'cyberon' => [
                'type' => 'textInput',
                'label' => 'Кибероны',
                'options' => ['placeholder' => '0'],
            ],
            'restorative' => [
                'type' => 'checkbox',
                'label' => 'Восстановительное',
            ],
            'comment' => [
                'type' => 'textarea',
                'label' => 'Комментарий',
            ],
        ];
    }

    private function studentItems(): array
    {
        return ArrayHelper::map(
            Users::find()->select(['id', 'first_name', 'last_name'])->orderBy(['last_name' => SORT_ASC, 'first_name' => SORT_ASC])->all(),
            'id',
            static fn (Users $u): string => trim($u->first_name . ' ' . $u->last_name)
        );
    }

    private function attendanceTitle(ActiveRecord $model): string
    {
        $model = $this->requireCrudModel($model, Attendance::class);
        $student = $model->student;
        $name = $student ? trim($student->first_name . ' ' . $student->last_name) : 'ID ' . $model->student_id;
        return 'Посещаемость: ' . $name;
    }

    /**
     * Карта статусов посещения для плашек: значение => [русская метка, вариант].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function statusBadgeMap(): array
    {
        return [
            Attendance::STATUS_PRESENT => ['Присутствовал', 'ok'],
            Attendance::STATUS_ABSENT => ['Отсутствовал', 'bad'],
            Attendance::STATUS_LATE => ['Опоздал', 'warn'],
            Attendance::STATUS_EXCUSED => ['Уважительная', 'info'],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function nullableColumn(string $attribute, string $label, string $emptyText = 'Нет', bool $asNumber = false): array
    {
        return [
            'attribute' => $attribute,
            'label' => $label,
            'value' => static function (Attendance $model) use ($attribute, $emptyText): string {
                $val = $model->{$attribute};
                return ($val !== null && $val !== '') ? (string)$val : $emptyText;
            },
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function yesNoColumn(string $attribute, string $label, bool $asBadge = false): array
    {
        return [
            'attribute' => $attribute,
            'label' => $label,
            'value' => static function (Attendance $model) use ($attribute): string {
                return !empty($model->{$attribute}) ? 'Да' : 'Нет';
            },
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function nullableAttribute(string $attribute, string $label, string $emptyText = 'Нет', bool $asNumber = false): array
    {
        return [
            'attribute' => $attribute,
            'label' => $label,
            'value' => static function (Attendance $model) use ($attribute, $emptyText): string {
                $val = $model->{$attribute};
                return ($val !== null && $val !== '') ? (string)$val : $emptyText;
            },
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private static function yesNoAttribute(string $attribute, string $label, bool $asBadge = false): array
    {
        return [
            'attribute' => $attribute,
            'label' => $label,
            'value' => static function (Attendance $model) use ($attribute): string {
                return !empty($model->{$attribute}) ? 'Да' : 'Нет';
            },
        ];
    }
}
