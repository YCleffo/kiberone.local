<?php

namespace backend\services\parent;

use app\models\Groups;
use app\models\Parents;
use app\models\ParentStudent;
use app\models\Users;
use backend\components\auth\AuthContext;
use backend\policies\ParentChildAccessPolicy;
use backend\serializers\StaffDomainSerializer;
use backend\services\attendance\AttendanceRecordsService;

final class ParentChildrenService
{
    private ParentChildAccessPolicy $accessPolicy;

    public function __construct(?ParentChildAccessPolicy $accessPolicy = null)
    {
        $this->accessPolicy = $accessPolicy ?: new ParentChildAccessPolicy();
    }

    public function childrenForParent(int $parentId): array
    {
        $links = ParentStudent::find()
            ->where(['parent_id' => $parentId])
            ->with('student.activeMembership.group')
            ->all();

        $metrics = AttendanceRecordsService::metricsForUsers(array_column($links, 'student_id'));
        $children = [];
        foreach ($links as $link) {
            if (!$link->student) {
                continue;
            }

            $child = $this->serializeChild($link->student, $link->relation);
            $child['balance'] = $metrics[$link->student_id]['cyberons'] ?? 0;
            $children[] = $child;
        }

        return $children;
    }

    public function resolveChild(AuthContext $context, ?int $studentId = null): ?Users
    {
        if (!$context->isParent()) {
            return null;
        }

        if ($studentId !== null && $studentId > 0) {
            $this->accessPolicy->assertCanAccessStudent($context, $studentId);
            return Users::findOne($studentId);
        }

        $link = ParentStudent::find()
            ->where(['parent_id' => $context->actorId])
            ->with('student')
            ->one();

        return $link && $link->student ? $link->student : null;
    }

    public function serializeParent(Parents $parent): array
    {
        return [
            'id' => (int) $parent->id,
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
            'email' => $parent->email,
            'phone' => $parent->phone,
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($parent->avatar, 150),
            'status' => $parent->status,
        ];
    }

    private function serializeChild(Users $student, ?string $relation = null): array
    {
        return [
            'relation' => $relation,
            'id' => (int) $student->id,
            'first_name' => $student->first_name,
            'last_name' => $student->last_name,
            'email' => $student->email,
            'avatar' => \backend\services\avatar\AvatarService::getThumbnailPath($student->getAttribute('avatar'), 150),
            'group_id' => $student->activeMembership ? (int) $student->activeMembership->group_id : null,
            'group' => $student->activeMembership && $student->activeMembership->group
                ? StaffDomainSerializer::group($student->activeMembership->group)
                : null,
        ];
    }
}
