<?php

namespace app\models\traits;

use backend\services\audit\SecurityEventService;
use Yii;

/**
 * Trait IdentityLifecycleTrait
 *
 * @mixin \yii\db\ActiveRecord
 *
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $password
 *
 * @method static static|null findOne($condition)
 */
trait IdentityLifecycleTrait
{
    /**
     * @param int|string $id
     * @return static|null
     */
    public static function findIdentity($id)
    {
        return static::findOne($id);
    }

    /**
     * @return int|string|null
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @return null
     */
    public function getAuthKey()
    {
        return null;
    }

    /**
     * @param string|null $authKey
     * @return bool
     */
    public function validateAuthKey($authKey)
    {
        return false;
    }

    /**
     * @param string $token
     * @param mixed $type
     * @return null
     */
    public static function findIdentityByAccessToken($token, $type = null)
    {
        return null;
    }

    public static function findByEmail(string $email): ?self
    {
        return static::findOne(['email' => $email]);
    }

    /**
     * @return string
     */
    public function getFullName()
    {
        return trim((string)$this->first_name . ' ' . (string)$this->last_name);
    }

    /**
     * @param string $attribute
     * @param mixed $params
     * @return void
     */
    public function validatePassword($attribute, $params)
    {
        if ($this->hasErrors()) {
            return;
        }

        $identity = static::findOne(['email' => $this->email]);
        $prefix = static::securityEventReasonPrefix();
        $warningPrefix = static::warningEventPrefix();

        if (!$identity) {
            (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => $prefix . '_not_found'], $this->email);
            Yii::warning(['event' => $warningPrefix . '_login_failed', 'reason' => 'not_found'], __METHOD__);
            $this->addError($attribute, 'Неверный email или пароль.');
            return;
        }

        if (!Yii::$app->security->validatePassword($this->password, $identity->password)) {
            (new SecurityEventService())->record('auth.login.failed', 'failure', ['reason' => $prefix . '_bad_password'], $this->email);
            Yii::warning(['event' => $warningPrefix . '_login_failed', 'reason' => 'bad_password'], __METHOD__);
            $this->addError($attribute, 'Неверный email или пароль.');
        }
    }

    public function setPassword(string $password): void
    {
        $this->password = Yii::$app->security->generatePasswordHash($password);
    }



    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['password']);
        return $fields;
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();

        foreach ($this->scenarioExcludedAttributes() as $attribute) {
            if (isset($scenarios[\yii\base\Model::SCENARIO_DEFAULT])) {
                $scenarios[\yii\base\Model::SCENARIO_DEFAULT] = array_filter(
                    $scenarios[\yii\base\Model::SCENARIO_DEFAULT],
                    static fn(string $value): bool => $value !== $attribute
                );
            }
        }

        return $scenarios;
    }

    protected static function accessTokenTimestampAttribute(): string
    {
        return 'last_visit';
    }

    protected static function securityEventReasonPrefix(): string
    {
        return 'identity';
    }

    protected static function warningEventPrefix(): string
    {
        return 'identity';
    }

    protected function scenarioExcludedAttributes(): array
    {
        return ['password', 'avatar', 'settings'];
    }
}
