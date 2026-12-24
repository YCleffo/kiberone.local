<?php

namespace backend\policies;

use backend\components\auth\AuthContext;
use backend\services\chat\ChatParticipantService;
use yii\web\ForbiddenHttpException;

final class ChatAccessPolicy
{
    private ParentChildAccessPolicy $parentChildAccessPolicy;
    private ChatParticipantService $participants;

    public function __construct(?ParentChildAccessPolicy $parentChildAccessPolicy = null, ?ChatParticipantService $participants = null)
    {
        $this->parentChildAccessPolicy = $parentChildAccessPolicy ?: new ParentChildAccessPolicy();
        $this->participants = $participants ?: new ChatParticipantService();
    }

    public function assertCanAccessChat(AuthContext $context, int $chatId, ?int $actingStudentId = null): void
    {
        $participantUserId = null;
        if ($context->isStaff()) {
            $participantUserId = $this->participants->legacyChatUserIdForPrincipal('staff', $context->actorId);
        }
        if ($context->isStudent()) {
            $participantUserId = $context->actorId;
        }

        if ($context->isParent()) {
            if ($actingStudentId === null) {
                throw new ForbiddenHttpException('Требуется контекст ученика.');
            }
            $this->parentChildAccessPolicy->assertCanAccessStudent($context, $actingStudentId);
            $participantUserId = $actingStudentId;
        }

        if ($participantUserId === null) {
            throw new ForbiddenHttpException('Доступ запрещён.');
        }

        if (!$this->participants->hasActiveParticipant($chatId, $participantUserId)) {
            throw new ForbiddenHttpException('Нет доступа к чату.');
        }
    }
}
