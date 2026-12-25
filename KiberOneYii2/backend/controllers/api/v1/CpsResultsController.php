<?php

namespace backend\controllers\api\v1;

use backend\services\cps\CpsResultService;
use Yii;

final class CpsResultsController extends BaseApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'save' => ['POST', 'OPTIONS'],
            'delete' => ['DELETE', 'OPTIONS'],
            'clear' => ['DELETE', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');

        return $this->serviceResult((new CpsResultService())->history($owner));
    }

    public function actionSave(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }

        return $this->serviceResult((new CpsResultService())->save($owner, $this->requestBody()));
    }

    public function actionDelete(int $id): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }

        return $this->serviceResult((new CpsResultService())->delete($owner, $id));
    }

    public function actionClear(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }

        return $this->serviceResult((new CpsResultService())->clear($owner));
    }

    private function owner(): ?array
    {
        $context = $this->authContext();

        return match ($context?->actorType) {
            'student' => ['student_id' => (int)$context->actorId],
            'staff' => ['admin_id' => (int)$context->actorId],
            default => null,
        };
    }
}