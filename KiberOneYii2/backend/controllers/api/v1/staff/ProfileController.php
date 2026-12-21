<?php

namespace backend\controllers\api\v1\staff;

use backend\services\profile\ProfileService;
use Yii;
use yii\web\UploadedFile;

class ProfileController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'update' => ['POST', 'OPTIONS'],
            'avatar' => ['POST', 'OPTIONS'],
            'password' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionUpdate(): array
    {
        // Enforce update only for self via auth context
        $actorId = (int)$this->staffContext->actor->id;
        return $this->serviceResult((new ProfileService())->updateStaff($this->staffContext->actor, $actorId, Yii::$app->request->post(), UploadedFile::getInstanceByName('avatar')));
    }

    public function actionAvatar(): array
    {
        // Enforce avatar update only for self via auth context
        $actorId = (int)$this->staffContext->actor->id;
        return $this->serviceResult((new ProfileService())->updateStaffAvatar($this->staffContext->actor, $actorId, UploadedFile::getInstanceByName('avatar')));
    }

    public function actionPassword(): array
    {
        // Enforce password update only for self via auth context
        $data = Yii::$app->request->post();
        $data['id'] = (int)$this->staffContext->actor->id;
        return $this->serviceResult((new ProfileService())->changeStaffPassword($this->staffContext->actor, $data));
    }
}
