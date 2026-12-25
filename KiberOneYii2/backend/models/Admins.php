<?php

namespace app\models;

use backend\components\auth\Role;

use app\models\traits\IdentityLifecycleTrait;
use app\models\traits\AccountDeletionCleanupTrait;
use app\models\traits\NormalizedEmailTrait;
use Yii;
use yii\db\ActiveRecord;
use yii\web\IdentityInterface;

/**
 * @property int $id
 * @property string $email
 * @property string|null $email_normalized
 * @property string $password
 * @property string $first_name
 * @property string $last_name
 * @property string $role
 * @property string $birthdate
 * @property string $avatar
 * @property string $last_visit
 * @property int $online
 * @property string|null $totp_secret
 * @property int $totp_enabled
 * @property string|null $totp_recovery_codes
 * @property string|null $totp_enabled_at
 * @property-read string $fullName
 * @property bool $isNewRecord
 * 
 * @property Groups[] $groups
 * @property-read array $errors
 */
class Admins extends ActiveRecord implements IdentityInterface
{
    use NormalizedEmailTrait;
    use IdentityLifecycleTrait;
    use AccountDeletionCleanupTrait;

    public function getFullName(): string
    {
        return trim($this->first_name . ' ' . $this->last_name) ?: (string)$this->email;
    }

    public function getAuthKey(): string
    {
        return hash('sha256', implode('|', [
            (string)$this->password,
            (string)$this->role,
            (string)(int)$this->getAttribute('totp_enabled'),
            (string)$this->getAttribute('totp_secret'),
            (string)(int)$this->getAttribute('must_change'),
        ]));
    }

    public function validateAuthKey($authKey): bool
    {
        return is_string($authKey) && hash_equals($this->getAuthKey(), $authKey);
    }

    private const DEFAULT_SUPERADMIN_IDS = [1];

    public static function tableName(): string
    {
        return 'admins';
    }


    /**
     * @var array|null
     */
    public $groups_list;

    /**
     * @var \yii\web\UploadedFile|null
     */
    public $avatarFile;

    public function rules(): array
    {
        return [
            [['email', 'first_name', 'last_name'], 'required'],
            [['birthdate', 'last_visit'], 'safe'],
            [['online'], 'integer'],
            [['email'], 'string', 'max' => 100],
            [['email_normalized'], 'string', 'max' => 190],
            [['first_name', 'last_name', 'role'], 'string', 'max' => 50],
            [['password', 'avatar'], 'string', 'max' => 255],
            [['email'], 'unique'],
            [['email'], 'filter', 'filter' => 'trim', 'skipOnEmpty' => true],
            [['email'], 'filter', 'filter' => 'mb_strtolower', 'skipOnEmpty' => true],
            ['role', 'in', 'range' => ['Тьютор', 'Помощник', 'Администратор', 'Суперадмин', 'tutor', 'assistant', 'admin', 'superadmin']],
            [['groups_list'], 'safe'],
            ['avatarFile', 'file', 'skipOnEmpty' => true, 'extensions' => 'png, jpg, jpeg, webp, jfif, pjpeg, pjp', 'maxSize' => 5 * 1024 * 1024],
            // [['groups'], 'each', 'rule' => ['integer']],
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

    public function getGroups(): \yii\db\ActiveQuery
    {
        return $this->hasMany(Groups::class, ['id' => 'group_id'])
            ->viaTable('admin_group', ['admin_id' => 'id']);
    }

    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'email' => 'Электронная почта',
            'first_name' => 'Имя',
            'last_name' => 'Фамилия',
            'password' => 'Пароль',
            'birthdate' => 'День рождения',
            'role' => 'Роль',
            'groups' => 'Группы',
            'last_visit' => 'Последний визит',
            'online' => 'Онлайн',
            'avatar' => 'Аватар',
        ];
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        $this->normalizeEmailAttributes();

        if (parent::beforeSave($insert)) {
            if (!$insert && $this->isSuperAdmin() && $this->hasProtectedProfileChanges() && !$this->currentIdentityIsSuperAdmin()) {
                $this->addError('id', 'Профиль системного суперадмина может менять только он сам.');
                return false;
            }

            if (!$insert && $this->isAttributeChanged('role')) {
                if ($this->isSuperAdmin() && !$this->currentIdentityIsSuperAdmin()) {
                    $this->addError('role', 'Суперадмина может менять только суперадмин.');
                    return false;
                }

                if (Yii::$app->has('user') && !Yii::$app->user->isGuest && (int)Yii::$app->user->id === (int)$this->id) {
                    $this->addError('role', 'Вы не можете изменить свою собственную роль.');
                    return false;
                }
            }
            if ($this->isSuperAdminRoleValue($this->role) && !$this->isSuperAdmin()) {
                $this->addError('role', 'Суперадмин задаётся только системной настройкой.');
                return false;
            }
            return true;
        }
        return false;
    }

    /**
     * @return bool
     */
    public function beforeDelete()
    {
        if ($this->isSuperAdmin()) {
            $this->addError('id', 'Системный суперадмин не может быть удалён.');
            return false;
        }

        return parent::beforeDelete();
    }

    public function isAdmin(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array(Role::normalize($this->role), ['admin', 'superadmin'], true);
    }

    public function isSuperAdmin(): bool
    {
        $configuredIds = $this->csvIntEnv('KIBERONE_SUPERADMIN_IDS');
        $superAdminIds = $configuredIds !== [] ? $configuredIds : self::DEFAULT_SUPERADMIN_IDS;
        if (in_array((int)$this->id, $superAdminIds, true)) {
            return true;
        }

        $email = mb_strtolower(trim((string)$this->email), 'UTF-8');
        if ($email === '') {
            return false;
        }

        $emails = array_map(
            static fn(string $value): string => mb_strtolower(trim($value), 'UTF-8'),
            $this->csvStringEnv('KIBERONE_SUPERADMIN_EMAILS')
        );

        return in_array($email, array_filter($emails), true);
    }

    /**
     * @return int[]
     */
    private function csvIntEnv(string $name): array
    {
        return array_values(array_filter(array_map(
            static fn(string $value): int => (int)trim($value),
            explode(',', (string)getenv($name))
        ), static fn(int $value): bool => $value > 0));
    }

    /**
     * @return string[]
     */
    private function csvStringEnv(string $name): array
    {
        $value = (string)getenv($name);
        if ($value === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }

    private function currentIdentityIsSuperAdmin(): bool
    {
        if (Yii::$app->has('user') && !Yii::$app->user->isGuest) {
            $identity = Yii::$app->user->identity;
            if ($identity instanceof self && (int)$identity->id === (int)$this->id && $identity->isSuperAdmin()) {
                return true;
            }
        }

        if (Yii::$app->has('apiAuthContext')) {
            $component = Yii::$app->get('apiAuthContext');
            $context = method_exists($component, 'get') ? $component->get() : null;
            $actor = $context->actor ?? null;
            if ($actor instanceof self && (int)$actor->id === (int)$this->id && $actor->isSuperAdmin()) {
                return true;
            }
        }

        return false;
    }

    private function hasProtectedProfileChanges(): bool
    {
        return array_intersect(
            array_keys($this->getDirtyAttributes()),
            ['email', 'email_normalized', 'first_name', 'last_name', 'birthdate', 'avatar', 'role']
        ) !== [];
    }

    private function isSuperAdminRoleValue(?string $role): bool
    {
        return Role::normalize($role) === 'superadmin';
    }

    protected static function accessTokenTimestampAttribute(): string
    {
        return 'last_visit';
    }

    protected static function securityEventReasonPrefix(): string
    {
        return 'staff';
    }

    protected static function warningEventPrefix(): string
    {
        return 'staff';
    }

    protected function scenarioExcludedAttributes(): array
    {
        return [
            'password',
            'avatar',
            'totp_secret',
            'totp_enabled',
            'totp_recovery_codes',
            'totp_enabled_at',
        ];
    }
}
