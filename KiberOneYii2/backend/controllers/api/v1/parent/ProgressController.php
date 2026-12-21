<?php

namespace backend\controllers\api\v1\parent;

use backend\services\parent\ParentChildrenService;
use backend\services\progress\StudentProgressService;
use Yii;
use yii\web\ForbiddenHttpException;

class ProgressController extends BaseParentApiController
{
    public function verbs(): array
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionIndex(?int $studentId = null): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }

        $resolvedStudentId = $studentId !== null && $studentId > 0
            ? $studentId
            : ($this->requestStudentId() ?: null);

        try {
            $student = (new ParentChildrenService())->resolveChild($context, $resolvedStudentId);
        } catch (ForbiddenHttpException $exception) {
            return $this->fail('forbidden', $exception->getMessage(), 403);
        }

        if ($student === null) {
            return $this->fail('not_found', 'Ребёнок не найден.', 404);
        }

        return $this->success((new StudentProgressService())->build($student, (array)Yii::$app->request->get()));
    }
}
