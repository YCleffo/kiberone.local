<?php

namespace backend\controllers;

use app\models\StudentTypingResult;
use backend\components\crud\CrudGridConfig;
use Yii;
use yii\db\ActiveQuery;
use yii\web\NotFoundHttpException;

/**
 * Список рекордов печати учеников (таблица student_typing_results).
 *
 * Записи создаёт только студенческий тренажёр печати, поэтому создание и
 * редактирование в админке заблокированы; доступны просмотр, поиск по ученику,
 * drawer-фильтры и удаление.
 */
class StudentTypingResultsController extends AdminCrudController
{
    protected function crudModelClass(): string
    {
        return StudentTypingResult::class;
    }

    protected function crudTitle(): string
    {
        return 'Рекорды печати';
    }

    protected function crudIndexQuery(): ActiveQuery
    {
        return StudentTypingResult::find()->with(['student']);
    }

    protected function crudSearchColumns(): array
    {
        return ['users.first_name', 'users.last_name', 'users.phone_number'];
    }

    protected function crudSearchJoinRelations(): array
    {
        return ['student'];
    }

    protected function crudHeaderParams(): array
    {
        return array_merge(parent::crudHeaderParams(), [
            'showAdd' => false,
            'showFilters' => true,
            'searchPlaceholder' => 'Поиск: имя, телефон ученика',
        ]);
    }

    protected function crudColumns(): array
    {
        return CrudGridConfig::columns([
            'id',
            [
                'attribute' => 'student_id',
                'label' => 'Ученик',
                'format' => 'raw',
                'value' => static function (StudentTypingResult $model): string {
                    if (!$model->student) {
                        return '-';
                    }

                    return CrudGridConfig::refLink(
                        trim($model->student->first_name . ' ' . $model->student->last_name),
                        (int)$model->student->id,
                        ['users/view', 'id' => (int)$model->student->id]
                    );
                },
            ],
            'practice_date',
            ['attribute' => 'wpm', 'label' => 'Скорость, wpm'],
            ['attribute' => 'accuracy', 'label' => 'Точность, %'],
            [
                'attribute' => 'mode',
                'label' => 'Режим',
                'value' => static function (StudentTypingResult $model): string {
                    return self::modeLabel($model->mode);
                },
            ],
            [
                'attribute' => 'language',
                'label' => 'Язык',
                'value' => static function (StudentTypingResult $model): string {
                    return self::languageLabel($model->language);
                },
            ],
            ['attribute' => 'errors', 'label' => 'Ошибки'],
            ['attribute' => 'corrections', 'label' => 'Правки'],
            'created_at',
        ], true, false, true, null, null, '<div class="f g24">{view} {delete}</div>');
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
                'filter_language' => [
                    'label' => 'Язык',
                    'type' => 'select',
                    'options' => [
                        '' => 'Все',
                        'en' => 'Английский',
                        'ru' => 'Русский',
                    ],
                ],
                'filter_mode' => [
                    'label' => 'Режим',
                    'type' => 'select',
                    'options' => [
                        '' => 'Все',
                        'time' => 'По времени',
                        'words' => 'По словам',
                    ],
                ],
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function applyCrudDrawerFilters($dataProvider): void
    {
        $query = $dataProvider->query;
        $request = Yii::$app->request;

        $language = trim((string) $request->get('filter_language', ''));
        $mode = trim((string) $request->get('filter_mode', ''));
        $from = trim((string) $request->get('from', ''));
        $to = trim((string) $request->get('to', ''));

        if ($language !== '') {
            $query->andWhere(['language' => $language]);
        }
        if ($mode !== '') {
            $query->andWhere(['mode' => $mode]);
        }
        if ($from !== '') {
            $query->andWhere(['>=', 'practice_date', $from]);
        }
        if ($to !== '') {
            $query->andWhere(['<=', 'practice_date', $to]);
        }
    }

    public function actionCreate()
    {
        throw new NotFoundHttpException('Рекорды печати создаются тренажёром ученика, создание в админке недоступно.');
    }

    public function actionUpdate($id)
    {
        throw new NotFoundHttpException('Рекорды печати приходят из тренажёра, редактирование в админке недоступно.');
    }

    /**
     * Русские метки режимов тренировки (см. StudentTypingResultService::ALLOWED_MODES);
     * неизвестный режим показывается как есть.
     */
    private static function modeLabel(?string $mode): string
    {
        $labels = [
            'time' => 'По времени',
            'words' => 'По словам',
            'quote' => 'По цитате',
            'zen' => 'Дзен',
            'keys' => 'Отработка клавиш',
            'python' => 'Python',
            'js' => 'JavaScript',
            'custom' => 'Свой текст',
        ];

        return $labels[(string)$mode] ?? (string)$mode;
    }

    /**
     * Русское название языка текста; неизвестный язык показывается как есть.
     */
    private static function languageLabel(?string $language): string
    {
        $labels = [
            'ru' => 'Русский',
            'en' => 'Английский',
        ];

        return $labels[(string)$language] ?? (string)$language;
    }
}