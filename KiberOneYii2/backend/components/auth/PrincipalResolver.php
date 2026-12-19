<?php

namespace backend\components\auth;

use app\models\Admins;
use app\models\Parents;
use app\models\Users;

final class PrincipalResolver
{
    public const ACTOR_STAFF = 'staff';
    public const ACTOR_STUDENT = 'student';
    public const ACTOR_PARENT = 'parent';

    /**
     * @return object|null
     */
    public function resolveActor(string $actorType, int $actorId)
    {
        switch ($actorType) {
            case self::ACTOR_STAFF:
                return Admins::findOne($actorId);
            case self::ACTOR_STUDENT:
                return Users::findOne($actorId);
            case self::ACTOR_PARENT:
                return Parents::findOne($actorId);
            default:
                return null;
        }
    }

    /**
     * @param string $actorType
     * @param object $actor
     * @return string[]
     */
    public function rolesFor(string $actorType, $actor): array
    {
        if ($actorType === self::ACTOR_STAFF) {
            $roles = ['staff'];
            $role = $actor instanceof Admins ? Role::forStaff($actor) : Role::normalize($actor->role ?? null);
            if ($role !== '') {
                $roles[] = $role;
            }
            if ($role === 'superadmin') {
                $roles[] = 'admin';
            }
            return array_values(array_unique($roles));
        }

        return [$actorType];
    }

    public function buildContext(string $actorType, int $actorId, ?int $subjectStudentId = null, ?int $sessionId = null): ?AuthContext
    {
        $actor = $this->resolveActor($actorType, $actorId);
        if ($actor === null) {
            return null;
        }

        return new AuthContext(
            $actorType,
            $actorId,
            $actor,
            $this->rolesFor($actorType, $actor),
            $subjectStudentId,
            $sessionId
        );
    }
}
