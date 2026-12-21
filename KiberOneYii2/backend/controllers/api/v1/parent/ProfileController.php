<?php

namespace backend\controllers\api\v1\parent;

use backend\services\profile\ProfileService;
use Yii;
use yii\web\UploadedFile;

class ProfileController extends BaseParentApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'update' => ['POST', 'OPTIONS'],
            'avatar' => ['POST', 'OPTIONS'],
            'password' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }
        return $this->serviceResult((new ProfileService())->parentProfile($context->actor));
    }

    public function actionAvatar(): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }
        // /me — id only from auth context
        return $this->serviceResult((new ProfileService())->updateParentAvatar($context->actor, (int)$context->actor->id, UploadedFile::getInstanceByName('avatar')));
    }

    public function actionUpdate(): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }
        return $this->serviceResult((new ProfileService())->updateParent($context->actor, Yii::$app->request->post(), UploadedFile::getInstanceByName('avatar')));
    }

    public function actionPassword(): array
    {
        $context = $this->approvedParent();
        if (is_array($context)) {
            return $context;
        }
        $data = Yii::$app->request->post();
        $data['id'] = (int)$context->actor->id; // force self
        return $this->serviceResult((new ProfileService())->changeParentPassword($context->actor, $data));
    }

}
