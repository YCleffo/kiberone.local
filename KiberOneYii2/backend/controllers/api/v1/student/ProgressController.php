<?php

namespace backend\controllers\api\v1\student;

use app\models\Users;
use backend\controllers\api\v1\BaseApiController;
use backend\services\progress\StudentProgressService;
use Yii;

class ProgressController extends BaseApiController
{
    public function verbs(): array
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionIndex(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $student = $context->actor instanceof Users
            ? $context->actor
            : Users::findOne((int)$context->actorId);
        if (!$student instanceof Users) {
            return $this->fail('not_found', 'Ученик не найден.', 404);
        }

        return $this->success((new StudentProgressService())->build($student, (array)Yii::$app->request->get()));
    }
}
