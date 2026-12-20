<?php

namespace backend\services\admin;

use app\models\StudentGroupMembership;
use app\models\Users;
use backend\services\avatar\AvatarService;
use yii\web\UploadedFile;

final class StudentAdminService
{
    public function save(Users $model, ?UploadedFile $avatar, int $groupId): bool
    {
        if (!empty($model->birthdate)) {
            $date = \DateTime::createFromFormat('d.m.Y', $model->birthdate);
            $model->birthdate = $date ? $date->format('Y-m-d') : $model->birthdate;
        }

        return (new AvatarService())->handleUpload(
            $model,
            $avatar,
            'avatar',
            static function () use ($model, $groupId): void {
                if ($groupId > 0) {
                    StudentGroupMembership::transferStudent((int)$model->id, $groupId);
                }
            }
        );
    }
}
