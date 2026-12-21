<?php

namespace backend\controllers\api\v1\parent;

use backend\services\homework\HomeworkService;
use backend\services\parent\ParentChildrenService;

class HomeworkController extends BaseParentApiController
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

        $student = (new ParentChildrenService())->resolveChild($context, $studentId ?: $this->requestStudentId());
        if ($student === null) {
            return $this->fail('not_found', 'Ребёнок не найден.', 404);
        }

        return $this->success([
            'student_id' => (int) $student->id,
            'homeworks' => (new HomeworkService())->listForStudent($student),
        ]);
    }
}
