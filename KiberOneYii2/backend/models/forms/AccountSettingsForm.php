<?php

namespace backend\models\forms;

use backend\services\settings\SettingsService;
use yii\base\Model;

class AccountSettingsForm extends Model
{
    /**
     * @var string
     */
    public $scope = SettingsService::SCOPE_WEBAPP;

    /**
     * @var array|string|null
     */
    public $settings;

    public function rules(): array
    {
        return [
            [['scope'], 'required'],
            [['scope'], 'string', 'max' => 64],
            [['settings'], 'validateSettings'],
        ];
    }

    /**
     * @param string $attribute
     */
    public function validateSettings($attribute): void
    {
        if ($this->{$attribute} === null || $this->{$attribute} === '') {
            $this->addError($attribute, 'Settings payload is required.');
            return;
        }

        if (is_array($this->{$attribute}) || is_string($this->{$attribute})) {
            return;
        }

        $this->addError($attribute, 'Настройки должны быть объектом.');
    }

    public function payload(SettingsService $service): ?array
    {
        if (!$this->validate()) {
            return null;
        }

        return $service->normalizePayload($this->settings);
    }
}
