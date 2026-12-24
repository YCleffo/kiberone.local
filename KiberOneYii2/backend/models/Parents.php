<?php

namespace app\models;

use app\models\traits\NormalizedEmailTrait;
use app\models\traits\AccountDeletionCleanupTrait;
use Yii;
use yii\web\IdentityInterface;

/**
 * This is the model class for table "parents".
 *
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $email_normalized
 * @property string $password
 * @property string|null $phone
 * @property string|null $avatar
 * @property string|null $token
 * @property string|null $token_hash
 * @property string|null $token_revoked_at
 * @property string|null $status
 * @property string|null $child_name_hint
 * @property string|null $created_at
 * @property string|null $updated_at
 * @property-read string $fullName
 *
 * @property ParentStudent[] $parentStudents
 * @property Users[] $students
 */
class Parents extends \yii\db\ActiveRecord implements IdentityInterface
{
    use NormalizedEmailTrait;
    use AccountDeletionCleanupTrait;

    public function getFullName(): string
    {
        return trim($this->first_name . ' ' . $this->last_name) ?: (string)$this->email;
    }

    public const SCENARIO_CREATE = 'create';
    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'parents';
    }

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['first_name', 'last_name', 'email', 'password'], 'required'],
            [['created_at', 'updated_at', 'token_revoked_at'], 'safe'],
            [['status'], 'string'],
            [['status'], 'default', 'value' => 'pending'],
            [['status'], 'in', 'range' => ['pending', 'active', 'rejected', 'blocked']],
            [['first_name', 'last_name'], 'string', 'max' => 100],
            [['email'], 'string', 'max' => 150],
            [['email_normalized'], 'string', 'max' => 190],
            [['email'], 'email'],
            [['email'], 'filter', 'filter' => 'trim', 'skipOnEmpty' => true],
            [['email'], 'filter', 'filter' => 'mb_strtolower', 'skipOnEmpty' => true],
            [['password', 'avatar', 'token'], 'string', 'max' => 255],
            [['token_hash'], 'string', 'length' => 64],
            [['phone'], 'string', 'max' => 20],
            [['child_name_hint'], 'string', 'max' => 200],
            [['email'], 'unique'],
        ];
    }

    /**
     * @return bool
     */
    public function beforeValidate()
    {
        $this->normalizeEmailAttributes();

        return parent::beforeValidate();
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id'         => 'ИД',
            'first_name'       => 'Имя',
            'last_name'        => 'Фамилия',
            'email'           => 'Эл. почта',
            'password'        => 'Пароль',
            'phone'           => 'Телефон',
            'avatar'          => 'Аватар',
            'token'           => 'Токен',
            'status'          => 'Статус',
            'child_name_hint' => 'Подсказка по ФИО ребёнка',
            'created_at'      => 'Создан',
            'updated_at'      => 'Обновлён',
        ];
    }

    /**
     * Gets query for [[ParentStudents]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getParentStudents()
    {
        return $this->hasMany(ParentStudent::class, ['parent_id' => 'id']);
    }

    /**
     * Gets query for [[Students]].
     *
     * @return \yii\db\ActiveQuery
     */
    public function getStudents()
    {
        return $this->hasMany(Users::class, ['id' => 'student_id'])->viaTable('parent_student', ['parent_id' => 'id']);
    }

    // ─── IdentityInterface (нужно для parentUser компонента) ─────────────────

    /**
     * @param int|string $id
     * @return static|null
     */
    public static function findIdentity($id)
    {
        return static::findOne($id);
    }

    /**
     * @param string $token
     * @param mixed $type
     * @return static|null
     */
    public static function findIdentityByAccessToken($token, $type = null)
    {
        $token = (string)$token;
        if ($token === '') {
            return null;
        }

        $hash = self::hashToken($token);
        return static::find()
            ->where(['token_hash' => $hash])
            ->andWhere(['token_revoked_at' => null])
            ->one();
    }

    /**
     * @return int|string|null
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @return string|null
     */
    public function getAuthKey()
    {
        if ($this->token_revoked_at || !$this->token_hash) {
            return null;
        }

        return $this->token_hash;
    }

    /**
     * @param string $authKey
     * @return bool
     */
    public function validateAuthKey($authKey)
    {
        $authKey = (string)$authKey;
        if ($authKey === '') {
            return false;
        }

        if ($this->token_hash && !$this->token_revoked_at) {
            return hash_equals((string)$this->token_hash, self::hashToken($authKey));
        }

        return false;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    /**
     * @return bool
     */
    public function validatePassword(string $password)
    {
        return Yii::$app->security->validatePassword($password, $this->password);
    }

    /**
     * @return void
     */
    public function setPassword(string $password)
    {
        $this->password = Yii::$app->security->generatePasswordHash($password);
    }

    /**
     * @return string
     */
    public function generateToken()
    {
        $plainToken = Yii::$app->security->generateRandomString();
        $this->setPlainToken($plainToken);

        return $plainToken;
    }

    public function setPlainToken(string $plainToken, bool $keepLegacyCopy = false): void
    {
        $this->token_hash = self::hashToken($plainToken);
        $this->token_revoked_at = null;
        $this->token = $keepLegacyCopy ? $plainToken : null;
    }

    public function revokeToken(): void
    {
        $this->token = null;
        $this->token_revoked_at = date('Y-m-d H:i:s');
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['password'], $fields['token'], $fields['token_hash']);

        return $fields;
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        $this->normalizeEmailAttributes();

        if (parent::beforeSave($insert)) {
            if ($this->isAttributeChanged('password') && !empty($this->password)) {
                if (strpos($this->password, '$2y$') !== 0) {
                    $this->setPassword($this->password);
                }
            }
            return true;
        }
        return false;
    }

    public function scenarios(): array
    {
        $scenarios = parent::scenarios();
        $excludeDefault = ['password', 'avatar', 'token', 'token_hash', 'token_revoked_at', 'created_at', 'updated_at'];
        foreach ($excludeDefault as $attr) {
            if (isset($scenarios[self::SCENARIO_DEFAULT])) {
                $scenarios[self::SCENARIO_DEFAULT] = array_filter(
                    $scenarios[self::SCENARIO_DEFAULT],
                    fn(string $val): bool => $val !== $attr
                );
            }
        }
        $scenarios[self::SCENARIO_CREATE] = $scenarios[self::SCENARIO_DEFAULT];
        $scenarios[self::SCENARIO_CREATE][] = 'password';

        return $scenarios;
    }
}


