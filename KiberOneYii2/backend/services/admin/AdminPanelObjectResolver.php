<?php

namespace backend\services\admin;

use app\models\AdminGroup;
use app\models\AdminNotifications;
use app\models\Admins;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Module;
use app\models\Parents;
use app\models\ParentStudent;
use app\models\StudentGroupMembership;
use app\models\Tasks;
use app\models\TrainerNotes;
use app\models\Trainers;
use app\models\Users;
use yii\db\ActiveRecord;

final class AdminPanelObjectResolver
{
    public function resolve(string $controllerId, array $params): ?ActiveRecord
    {
        $id = isset($params['id']) ? (int)$params['id'] : 0;

        switch ($controllerId) {
            case 'admins':
                return $id > 0 ? Admins::findOne($id) : null;
            case 'admin-group':
                $adminId = isset($params['admin_id']) ? (int)$params['admin_id'] : 0;
                $group_id = isset($params['group_id']) ? (int)$params['group_id'] : 0;
                return ($adminId > 0 && $group_id > 0)
                    ? AdminGroup::findOne(['admin_id' => $adminId, 'group_id' => $group_id])
                    : null;
            case 'admin-notifications':
                return $id > 0 ? AdminNotifications::findOne($id) : null;
            case 'attendance':
                return $id > 0 ? Attendance::findOne($id) : null;
            case 'groups':
                return $id > 0 ? Groups::findOne($id) : null;
            case 'homeworks':
                return $id > 0 ? Homework::findOne($id) : null;
            case 'homework-submissions':
                return $id > 0 ? HomeworkSubmission::findOne($id) : null;
            case 'homework-assignments':
                return $id > 0 ? HomeworkAssignment::findOne($id) : null;
            case 'modules':
                return $id > 0 ? Module::findOne($id) : null;
            case 'group-modules':
                return $id > 0 ? GroupModule::findOne($id) : null;
            case 'lessons':
                return $id > 0 ? Lesson::findOne($id) : null;
            case 'student-group-memberships':
                return $id > 0 ? StudentGroupMembership::findOne($id) : null;
            case 'parents':
                return $id > 0 ? Parents::findOne($id) : null;
            case 'parent-student':
                return $id > 0 ? ParentStudent::findOne($id) : null;
            case 'tasks':
                return $id > 0 ? Tasks::findOne($id) : null;
            case 'trainer-notes':
                return $id > 0 ? TrainerNotes::findOne($id) : null;
            case 'trainers':
                return $id > 0 ? Trainers::findOne($id) : null;
            case 'users':
                return $id > 0 ? Users::findOne($id) : null;
        }

        return null;
    }

    /**
     * @return int[]
     */
    public function group_ids_for_object(ActiveRecord $model): array
    {
        $ids = [];

        foreach (['group_id'] as $attribute) {
            if (!$model->hasAttribute($attribute)) {
                continue;
            }
            $value = $model->getAttribute($attribute);
            if ($value !== null && $value !== '') {
                $ids[] = (int)$value;
            }
        }

        if ($model instanceof Groups) {
            $ids[] = (int)$model->id;
        }

        if ($model instanceof Users) {
            if ($model->activeMembership) {
                $ids[] = (int)$model->activeMembership->group_id;
            }
        }

        if ($model instanceof Attendance) {
            if ($model->lesson) {
                $ids[] = (int)$model->lesson->groupId;
            }
        }

        if ($model instanceof Lesson) {
            $ids[] = (int)$model->groupId;
        }

        if ($model instanceof GroupModule) {
            $ids[] = (int)$model->group_id;
        }

        if ($model instanceof StudentGroupMembership) {
            $ids[] = (int)$model->group_id;
        }

        if ($model instanceof Homework) {
            if ($model->lesson) {
                $ids[] = (int)$model->lesson->groupId;
            } elseif ($model->groupModule) {
                $ids[] = (int)$model->groupModule->group_id;
            }
        }

        if ($model instanceof HomeworkAssignment) {
            if ($model->homework) {
                $ids = array_merge($ids, $this->group_ids_for_object($model->homework));
            }
            if ($model->student) {
                $ids = array_merge($ids, $this->group_ids_for_object($model->student));
            }
        }

        if ($model instanceof HomeworkSubmission) {
            if ($model->homework) {
                $ids = array_merge($ids, $this->group_ids_for_object($model->homework));
            }
            if ($model->student) {
                $ids = array_merge($ids, $this->group_ids_for_object($model->student));
            }
        }

        if ($model instanceof TrainerNotes && $model->student) {
            $ids = array_merge($ids, $this->group_ids_for_object($model->student));
        }

        if ($model instanceof ParentStudent && $model->student) {
            $ids = array_merge($ids, $this->group_ids_for_object($model->student));
        }

        if ($model instanceof Parents) {
            foreach ($model->students as $student) {
                $ids = array_merge($ids, $this->group_ids_for_object($student));
            }
        }

        return $this->normalizeIds($ids);
    }

    /**
     * @return int[]
     */
    public function staffIdsForObject(ActiveRecord $model): array
    {
        $ids = [];

        foreach (['admin_id', 'tutor_id', 'recipient_id', 'author_id'] as $attribute) {
            if (!$model->hasAttribute($attribute)) {
                continue;
            }
            $value = $model->getAttribute($attribute);
            if ($value !== null && $value !== '') {
                $ids[] = (int)$value;
            }
        }

        if ($model instanceof Admins) {
            $ids[] = (int)$model->id;
        }

        if ($model instanceof Lesson && $model->tutor_id) {
            $ids[] = (int)$model->tutor_id;
        }

        if ($model instanceof Homework && $model->author_id) {
            $ids[] = (int)$model->author_id;
        }

        if ($model instanceof HomeworkSubmission && $model->homework) {
            $ids = array_merge($ids, $this->staffIdsForObject($model->homework));
        }

        return $this->normalizeIds($ids);
    }

    /**
     * @return int[]
     */
    private function normalizeIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $result[$intId] = $intId;
            }
        }

        return array_values($result);
    }
}
