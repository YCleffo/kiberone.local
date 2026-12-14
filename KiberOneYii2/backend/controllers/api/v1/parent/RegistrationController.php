<?php

namespace backend\controllers\api\v1\parent;

use backend\controllers\api\v1\BaseApiController;
use backend\services\parent\ParentRegistrationService;
use Yii;

class RegistrationController extends BaseApiController
{
    public function verbs()
    {
        return [
            'register' => ['POST', 'OPTIONS'],
            'find-child' => ['POST', 'OPTIONS'],
            'options' => ['OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return array_merge(parent::publicActions(), ['register', 'find-child']);
    }

    public function actionFindChild(): array
    {
        $result = (new ParentRegistrationService())->findChild(
            (string) Yii::$app->request->post('query', '')
        );

        if (!$result['success']) {
            return $this->fail('validation_error', $result['message'], 422);
        }

        return $this->success(['results' => $result['results']]);
    }

    public function actionRegister(): array
    {
        $result = (new ParentRegistrationService())->register(Yii::$app->request->getBodyParams());

        if (!$result['success']) {
            return $this->fail('validation_error', $result['message'], 422);
        }

        return $this->success([
            'message' => $result['message'],
            'parent_id' => $result['parent_id'],
        ], 201);
    }
}
