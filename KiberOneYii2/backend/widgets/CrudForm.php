<?php

namespace backend\widgets;

use kartik\date\DatePicker;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Widget;
use yii\db\ActiveRecord;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\widgets\ActiveField;
use yii\widgets\ActiveForm;

class CrudForm extends Widget
{
    /** @var ActiveRecord */
    public $model;

    /** @var array<string,array|string> */
    public $fields = [];

    /** @var array */
    public $formOptions = [];

    /** @var string|array */
    public $cancelRoute = ['index'];

    /** @var string */
    public $submitLabel = 'Сохранить';

    /** @var array<int,array> */
    public $extraActions = [];

    public function run(): string
    {
        if (!$this->model instanceof ActiveRecord) {
            throw new InvalidConfigException('CrudForm::$model must be an ActiveRecord instance.');
        }

        $fields = $this->fields ?: $this->guessFields();
        ob_start();
        $form = ActiveForm::begin($this->formOptions);

        foreach ($fields as $attribute => $config) {
            echo $this->renderField($form, (string)$attribute, is_array($config) ? $config : ['type' => (string)$config]);
        }

        foreach ($this->extraActions as $action) {
            if (($action['visible'] ?? true) === false) {
                continue;
            }

            echo Html::tag(
                'div',
                Html::a($action['label'] ?? 'Действие', $action['url'] ?? ['index'], [
                    'class' => $action['class'] ?? 'btn btn__blue w-100',
                    'title' => $action['title'] ?? null,
                    'data' => $action['data'] ?? [],
                ]),
                ['class' => 'form-group w-100']
            );
        }

        echo Html::tag(
            'div',
            Html::tag(
                'div',
                Html::submitButton($this->submitLabel, ['class' => 'btn btn__blue f-g-1']),
                ['class' => 'form-group w-100']
            )
            . Html::tag(
                'div',
                Html::a('Отмена', $this->cancelRoute, ['class' => 'btn btn__blue w-100']),
                ['class' => 'form-group w-100']
            ),
            ['class' => 'crud-actions f g6 w-100']
        );

        ActiveForm::end();

        return Html::tag('div', ob_get_clean(), ['class' => 'crud-form']);
    }

    private function renderField(ActiveForm $form, string $attribute, array $config): string
    {
        $type = $config['type'] ?? 'textInput';
        $label = $config['label'] ?? $this->model->getAttributeLabel($attribute);
        $options = $config['options'] ?? [];

        if (($config['hidden'] ?? false) === true || $type === 'hiddenInput') {
            return $form->field($this->model, $attribute)->hiddenInput($options)->label(false);
        }

        $field = $form->field($this->model, $attribute)->label(false);

        switch ($type) {
            case 'textarea':
                $input = $field->textarea($options + ['rows' => 6]);
                break;
            case 'dropDownList':
                $input = $field->dropDownList($config['items'] ?? [], $options);
                break;
            case 'datePicker':
                $input = $field->widget(DatePicker::class, [
                    'options' => $options + [
                        'placeholder' => $config['placeholder'] ?? $label,
                        'autocomplete' => 'off',
                    ],
                    'pluginOptions' => $config['pluginOptions'] ?? [
                        'autoclose' => true,
                        'format' => 'yyyy-mm-dd',
                        'todayHighlight' => true,
                        'orientation' => 'bottom auto',
                        'language' => 'ru',
                    ],
                    'bsVersion' => $config['bsVersion'] ?? '5',
                ]);
                break;
            case 'customSelect':
                $input = $field->begin()
                    . Yii::$app->view->renderFile(Yii::getAlias('@backend/views/layouts/_custom_select.php'), [
                        'id' => Html::getInputId($this->model, $attribute),
                        'name' => Html::getInputName($this->model, $attribute),
                        'options' => $config['items'] ?? [],
                        'selectedValue' => $this->model->$attribute ?? '',
                        'title' => $label,
                        'containerClass' => $config['containerClass'] ?? 'custom-select-full',
                    ])
                    . $field->end();
                break;
            case 'checkbox':
                $input = $field->checkbox($options);
                break;
            case 'radioButtonList':
                $input = $this->renderRadioButtonList($field, $attribute, $config);
                break;
            case 'checkboxButtonList':
                $input = $this->renderCheckboxButtonList($form, $attribute, $config);
                break;
            case 'imageFile':
                $input = $this->renderImageFileField($field, $attribute, $label, $options, $config);
                break;
            case 'passwordInput':
                $input = $field->passwordInput($options);
                break;
            case 'fileInput':
                $input = $field->fileInput($options);
                break;
            case 'input':
                $input = $field->input($config['inputType'] ?? 'text', $options);
                break;
            case 'textInput':
            default:
                $input = $field->textInput($options);
                break;
        }

        return Html::tag(
            'div',
            Html::tag('h3', Html::encode($label), ['class' => 'crud-field-title']) . $input,
            ['class' => 'crud-field f fdc g6']
        );
    }

    private function renderRadioButtonList(ActiveField $field, string $attribute, array $config): string
    {
        return $field->radioList($config['items'] ?? [], [
            'class' => $config['listClass'] ?? 'f g6',
            'item' => function (int $index, string|int $label, string $name, bool $checked, int|string $value) use ($attribute): string {
                $id = Html::getInputId($this->model, $attribute) . '_' . $index;

                return Html::radio($name, $checked, [
                    'value' => $value,
                    'id' => $id,
                    'class' => 'crud-choice-input',
                ])
                . Html::label($label, $id, [
                    'class' => 'btn btn__blue f-g-1',
                ]);
            },
        ])->label(false);
    }

    private function renderCheckboxButtonList(ActiveForm $form, string $attribute, array $config): string
    {
        $input = '';
        $searchId = $config['searchId'] ?? $attribute . '-search';
        $itemClass = $config['itemClass'] ?? 'crud-checkbox-list-item';

        if (!empty($config['search'])) {
            $input .= Html::input('search', null, '', [
                'id' => $searchId,
                'class' => $config['searchClass'] ?? 'input input__search',
                'placeholder' => $config['searchPlaceholder'] ?? 'Поиск...',
                'aria-label' => $config['searchPlaceholder'] ?? 'Поиск по списку',
            ]);
        }

        $input .= $form->field($this->model, $attribute)->checkboxList($config['items'] ?? [], [
            'class' => $config['listClass'] ?? 'f fw-w g6',
            'item' => function (int $index, string|int $label, string $name, bool $checked, int|string $value) use ($attribute, $itemClass): string {
                $id = Html::getInputId($this->model, $attribute) . '_' . $index;

                return Html::checkbox($name, $checked, [
                    'value' => $value,
                    'id' => $id,
                    'class' => 'crud-choice-input',
                ])
                . Html::label($label, $id, [
                    'class' => 'btn btn__blue f-g-1 ' . $itemClass,
                    'data-label' => mb_strtolower((string)$label, 'UTF-8'),
                ]);
            },
        ])->label(false);

        if (!empty($config['search'])) {
            $searchIdJson = Json::htmlEncode($searchId);
            $selectorJson = Json::htmlEncode('.' . $itemClass);
            $this->view->registerJs(<<<JS
                (() => {
                    const searchInput = document.getElementById($searchIdJson);
                    if (!searchInput) return;
                    const items = searchInput.closest('form').querySelectorAll($selectorJson);
                    searchInput.addEventListener('input', function () {
                        const value = this.value.toLowerCase().trim();
                        const keywords = value.split(/\\s+/).filter(Boolean);
                        items.forEach(label => {
                            const text = label.dataset.label || '';
                            const matches = keywords.every(word => text.includes(word));
                            label.classList.toggle('is-hidden', !matches);
                            const choice = document.getElementById(label.htmlFor);
                            if (choice) choice.tabIndex = matches ? 0 : -1;
                        });
                    });
                })();
            JS);
        }

        return $input;
    }

    private function renderImageFileField(ActiveField $field, string $attribute, string $label, array $options, array $config): string
    {
        $inputId = $options['id'] ?? Html::getInputId($this->model, $attribute);
        $pathAttribute = $config['pathAttribute'] ?? 'avatar';
        $currentPath = $this->model->$pathAttribute ?? null;
        $emptyText = $config['emptyText'] ?? 'Файл не выбран';
        $fileNameId = $config['fileNameId'] ?? $inputId . '-name';

        if ($currentPath) {
            $preview = Html::tag(
                'div',
                Html::img(Yii::getAlias('@web/') . $currentPath, [
                    'alt' => $label,
                    'class' => $config['imageClass'] ?? 'profile-avatar-img',
                ]),
                ['class' => $config['frameClass'] ?? 'profile-avatar-frame f faic fjcc']
            );
        } else {
            $preview = Html::tag(
                'div',
                '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>',
                ['class' => $config['emptyFrameClass'] ?? 'profile-avatar-frame profile-avatar-frame--empty f faic fjcc']
            );
        }

        $fileInput = $field->fileInput($options + [
            'id' => $inputId,
            'accept' => 'image/*',
            'class' => 'hidden-input',
        ]);

        $this->view->registerJs("
            $('#" . $inputId . "').on('change', function() {
                var fileName = $(this).val().split('\\\\').pop();
                $('#" . $fileNameId . "').text(fileName || '" . $emptyText . "');
            });
        ");

        return Html::tag(
            'div',
            $preview
            . Html::tag(
                'div',
                $fileInput . Html::label($config['buttonLabel'] ?? 'Обновить фото', $inputId, [
                    'class' => $config['buttonClass'] ?? 'btn btn__blue m-0 pointer profile-avatar-upload',
                ]),
                ['class' => 'profile-avatar-control']
            )
            . Html::tag('div', $emptyText, [
                'id' => $fileNameId,
                'class' => $config['fileNameClass'] ?? 'profile-avatar-file',
            ]),
            ['class' => $config['containerClass'] ?? 'f faic g12']
        ) . Html::error($this->model, $attribute, ['class' => 'help-block profile-avatar-error']);
    }

    private function guessFields(): array
    {
        $fields = [];
        foreach ($this->model->activeAttributes() as $attribute) {
            if (in_array($attribute, ['id', 'created_at', 'updated_at'], true)) {
                continue;
            }
            $fields[$attribute] = ['type' => 'textInput'];
        }

        return $fields;
    }
}
