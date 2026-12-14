<?php

namespace backend\services\api;

use backend\components\auth\AuthContext;
use backend\policies\ParentStatusPolicy;
use yii\web\ForbiddenHttpException;

final class ApiActorContextService
{
    public function approvedParent(?AuthContext $context): array
    {
        if ($context === null || !$context->isParent()) {
            return [
                'success' => false,
                'code' => 'forbidden',
                'message' => 'Требуется родительский аккаунт.',
                'status' => 403,
            ];
        }

        try {
            (new ParentStatusPolicy())->assertApproved($context);
        } catch (ForbiddenHttpException $exception) {
            return [
                'success' => false,
                'code' => 'forbidden',
                'message' => $exception->getMessage(),
                'status' => 403,
            ];
        }

        return [
            'success' => true,
            'context' => $context,
        ];
    }

    public function isStaffAdmin(?AuthContext $context): bool
    {
        if ($context === null || !$context->isStaff()) {
            return false;
        }

        if (in_array('admin', $context->roles, true)) {
            return true;
        }

        $actor = $context->actor;
        return is_object($actor) && method_exists($actor, 'isAdmin') && $actor->isAdmin();
    }

    public function selectedStudentId(array $payload): int
    {
        return (int)($payload['student_id'] ?? $payload['studentId'] ?? 0);
    }
}
