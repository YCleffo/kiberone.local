<?php

namespace backend\controllers\api\v1\student;

use app\models\Users;
use backend\controllers\api\v1\BaseApiController;
use backend\services\typing\StudentTypingResultService;
use Yii;

class TypingResultsController extends BaseApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'save' => ['POST', 'OPTIONS'],
            'clear' => ['DELETE', 'OPTIONS'],
            'delete' => ['DELETE', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $student = $this->resolveStudent();
        if ($student === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $limit = (int)Yii::$app->request->get('limit', 60);

        return $this->success((new StudentTypingResultService())->history($student, $limit));
    }

    public function actionSave(): array
    {
        $student = $this->resolveStudent();
        if ($student === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $payload = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $result = (new StudentTypingResultService())->save($student, $payload);
        if (($result['success'] ?? false) !== true) {
            return $this->fail('validation_error', (string)($result['message'] ?? 'Не удалось сохранить результат.'), 422);
        }

        return $this->success($result);
    }

    public function actionClear(): array
    {
        $student = $this->resolveStudent();
        if ($student === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $result = (new StudentTypingResultService())->clear($student);

        return $this->success($result);
    }

    public function actionDelete(?int $id = null): array
    {
        $student = $this->resolveStudent();
        if ($student === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        $body = array_merge((array)Yii::$app->request->getBodyParams(), (array)Yii::$app->request->post());
        $resultId = $id !== null && $id > 0
            ? $id
            : (int)($body['id'] ?? Yii::$app->request->get('id', 0));
        if ($resultId <= 0) {
            return $this->fail('validation_error', 'Требуется ID результата.', 422);
        }

        $result = (new StudentTypingResultService())->deleteOne($student, $resultId);
        if (($result['success'] ?? false) !== true) {
            return $this->fail(
                (string)($result['code'] ?? 'not_found'),
                (string)($result['message'] ?? 'Результат не найден.'),
                (int)($result['status'] ?? 404)
            );
        }

        return $this->success([
            'id' => (int)($result['id'] ?? $resultId),
            'deleted' => (int)($result['deleted'] ?? 0),
        ]);
    }

    private function resolveStudent(): ?Users
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return null;
        }
        if ($context->actor instanceof Users) {
            return $context->actor;
        }
        $student = Users::findOne((int)$context->actorId);

        return $student instanceof Users ? $student : null;
    }
}
