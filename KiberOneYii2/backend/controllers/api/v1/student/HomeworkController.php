<?php

namespace backend\controllers\api\v1\student;

use backend\controllers\api\v1\BaseApiController;
use backend\services\homework\HomeworkService;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\UploadedFile;

class HomeworkController extends BaseApiController
{
    public function verbs()
    {
        return [
            'index' => ['GET', 'OPTIONS'],
            'submit' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    public function actionIndex(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        return $this->success([
            'homeworks' => (new HomeworkService())->listForStudent($context->actor),
        ]);
    }

    public function actionSubmit(?int $id = null): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $payload = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        if ($id > 0 && empty($payload['homework_assignment_id'])) {
            $payload['homework_assignment_id'] = $id;
        }

        try {
            $result = (new HomeworkService())->submitForStudent(
                $context->actor,
                $payload,
                UploadedFile::getInstanceByName('file')
            );
        } catch (ForbiddenHttpException $exception) {
            return $this->fail('forbidden', $exception->getMessage(), 403);
        }

        if (!$result['success']) {
            return $this->fail('validation_error', $result['message'], 422, $result['errors'] ?? []);
        }

        return $this->success(['submission' => $result['submission']]);
    }
}
