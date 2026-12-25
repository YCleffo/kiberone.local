<?php

namespace backend\components\auth;

use Yii;
use yii\filters\auth\AuthMethod;
use yii\web\Response;

class ApiBearerAuth extends AuthMethod
{
    public string $realm = 'api';

    /**
     * @param \yii\web\User $user
     * @param \yii\web\Request $request
     * @param \yii\web\Response $response
     * @return \app\models\Admins|\app\models\Parents|\app\models\Users|null
     */
    public function authenticate($user, $request, $response)
    {
        $context = (new ApiSessionResolver())->resolve($request);
        if ($context === null) {
            return null;
        }

        if (Yii::$app->has('apiAuthContext')) {
            Yii::$app->apiAuthContext->set($context);
        }

        return $context->actor;
    }

    /**
     * @param \yii\web\Response $response
     * @return void
     */
    public function challenge($response): void
    {
        $response->getHeaders()->set('WWW-Authenticate', 'Bearer realm="' . $this->realm . '"');
    }

    /**
     * @param \yii\web\Response $response
     * @return void
     */
    public function handleFailure($response): void
    {
        $response->format = Response::FORMAT_JSON;
        $response->statusCode = 401;
        $response->data = [
            'success' => false,
            'error' => [
                'code' => 'unauthorized',
                'message' => 'Требуется авторизация.',
                'fields' => [],
            ],
        ];
    }
}
