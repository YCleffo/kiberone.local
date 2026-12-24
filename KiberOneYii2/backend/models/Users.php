<?php

namespace app\models;

use app\models\traits\IdentityLifecycleTrait;
use app\models\traits\AccountDeletionCleanupTrait;
use app\models\traits\NormalizedEmailTrait;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;
use yii\web\IdentityInterface;

/**
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string|null $email_normalized
 * @property string $password
 * @property string $contract
 * @property string $full_name_of_parents
 * @property string $phone_number
 * @property string $status
 * @property string $birthdate
 * @property string|null $last_visit
 * @property string|null $avatar
 * @property int|null $must_change
 * @property-read string $fullName
 * @property StudentGroupMembership[] $memberships
 * @property StudentGroupMembership|null $activeMembership
 * @property Groups|null $currentGroup
 * @property Groups[] $groups
 * @property Attendance[] $attendance
 * @property HomeworkAssignment[] $homeworkAssignments
 * @property HomeworkSubmission[] $homeworkSubmissions
 */
class Users extends ActiveRecord implements IdentityInterface
{
    use NormalizedEmailTrait;
    use IdentityLifecycleTrait;
    use AccountDeletionCleanupTrait;

    public const DEFAULT_CONTRACT = 'Нет';
    public const DEFAULT_STATUS = 'Неактивный';

    public function getFullName(): string
    {
        return trim($this->first_name . ' ' . $this->last_name) ?: (string)$this->email;
    }

    /**
     * {@inheritdoc}
     */
    public static function tableName(): string
    {
        return 'users';
    }

    /**
     * @var \yii\web\UploadedFile|null
     */
    public $avatarFile;

    /**
     * {@inheritdoc}
     */
    public function rules(): array
    {
        return [
            [['first_name', 'last_name'], 'trim'],
            [['first_name', 'last_name'], 'required'],
            [['birthdate', 'last_visit'], 'safe'],
            [['first_name', 'last_name'], 'string', 'max' => 50],
            [['email', 'password', 'contract', 'full_name_of_parents', 'phone_number', 'status'], 'string', 'max' => 255],
            [['email_normalized'], 'string', 'max' => 190],
            [['email'], 'filter', 'filter' => 'trim', 'skipOnEmpty' => true],
            [['email'], 'filter', 'filter' => 'mb_strtolower', 'skipOnEmpty' => true],
            [['avatarFile'], 'safe'],
            ['avatarFile', 'file', 'skipOnEmpty' => true, 'extensions' => 'png, jpg, jpeg, webp, jfif, pjpeg, pjp', 'maxSize' => 5 * 1024 * 1024],
        ];
    }

    /**
     * @return bool
     */
    public function beforeValidate()
    {
        $this->normalizeEmailAttributes(true);
        if (trim((string)$this->birthdate) === '') {
            $this->birthdate = null;
        }

        if ($this->isNewRecord) {
            if (trim((string)$this->contract) === '') {
                $this->contract = self::DEFAULT_CONTRACT;
            }
            if (trim((string)$this->status) === '') {
                $this->status = self::DEFAULT_STATUS;
            }
        }

        return parent::beforeValidate();
    }

    /** 
     * {@inheritdoc}
     */
    public function attributeLabels(): array
    {
        return [
            'id' => 'ИД',
            'first_name' => 'Имя',
            'last_name' => 'Фамилия',
            'birthdate' => 'День рождения',
            'last_visit' => 'Последний визит',
            'email' => 'Электронная почта',
            'password' => 'Пароль',
            'contract' => 'Договор',
            'full_name_of_parents' => 'ФИО родителей',
            'phone_number' => 'Телефон',
        ];
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        $this->normalizeEmailAttributes(true);

        return parent::beforeSave($insert);
    }

    public function getMemberships(): ActiveQuery
    {
        return $this->hasMany(StudentGroupMembership::class, ['student_id' => 'id'])
            ->orderBy(['joined_at' => SORT_DESC]);
    }

    public function getActiveMembership(): ActiveQuery
    {
        return $this->hasOne(StudentGroupMembership::class, ['student_id' => 'id'])
            ->andOnCondition(['student_group_memberships.status' => StudentGroupMembership::STATUS_ACTIVE, 'student_group_memberships.left_at' => null]);
    }

    public function getCurrentGroup(): ActiveQuery
    {
        return $this->hasOne(Groups::class, ['id' => 'group_id'])
            ->via('activeMembership');
    }

    public function getGroups(): ActiveQuery
    {
        return $this->hasMany(Groups::class, ['id' => 'group_id'])
            ->via('memberships');
    }

    public function getAttendance(): ActiveQuery
    {
        return $this->hasMany(Attendance::class, ['student_id' => 'id']);
    }

    public function getHomeworkAssignments(): ActiveQuery
    {
        return $this->hasMany(HomeworkAssignment::class, ['student_id' => 'id']);
    }

    public function getHomeworkSubmissions(): ActiveQuery
    {
        return $this->hasMany(HomeworkSubmission::class, ['homework_assignment_id' => 'id'])->via('homeworkAssignments');
    }

    protected static function securityEventReasonPrefix(): string
    {
        return 'student';
    }

    protected static function warningEventPrefix(): string
    {
        return 'student';
    }
}
