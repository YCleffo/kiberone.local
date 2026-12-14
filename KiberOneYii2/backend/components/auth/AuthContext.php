<?php

namespace backend\components\auth;

final class AuthContext
{
    public string $actorType;
    public int $actorId;
    /** @var object */
    public $actor;
    public array $roles;
    public ?int $subjectStudentId;
    public ?int $sessionId;

    /**
     * @param object $actor
     * @param string[] $roles
     */
    public function __construct(
        string $actorType,
        int $actorId,
        $actor,
        array $roles = [],
        ?int $subjectStudentId = null,
        ?int $sessionId = null
    ) {
        $this->actorType = $actorType;
        $this->actorId = $actorId;
        $this->actor = $actor;
        $this->roles = $roles;
        $this->subjectStudentId = $subjectStudentId;
        $this->sessionId = $sessionId;
    }

    public function isStaff(): bool
    {
        return $this->actorType === PrincipalResolver::ACTOR_STAFF;
    }

    public function isStudent(): bool
    {
        return $this->actorType === PrincipalResolver::ACTOR_STUDENT;
    }

    public function isParent(): bool
    {
        return $this->actorType === PrincipalResolver::ACTOR_PARENT;
    }
}
