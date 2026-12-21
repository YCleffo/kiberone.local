<?php

namespace backend\controllers\api\v1\student;

use backend\controllers\api\v1\BaseApiController;
use backend\services\profile\ProfileService;
use Yii;
use yii\web\UploadedFile;

class ProfileController extends BaseApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'update' => ['POST', 'OPTIONS'],
            'avatar' => ['POST', 'OPTIONS'],
            'password' => ['POST', 'OPTIONS'],
            'attendance' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionUpdate(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }

        return $this->serviceResult((new ProfileService())->updateStudent($context->actor, Yii::$app->request->post(), UploadedFile::getInstanceByName('avatar')));
    }

    public function actionAvatar(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }
        // /me — id only from auth context
        return $this->serviceResult((new ProfileService())->updateStudentAvatar($context->actor, (int)$context->actor->id, UploadedFile::getInstanceByName('avatar')));
    }

    public function actionPassword(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }
        $data = Yii::$app->request->post();
        $data['id'] = (int)$context->actor->id; // force self
        return $this->serviceResult((new ProfileService())->changeStudentPassword($context->actor, $data));
    }

    public function actionAttendance(): array
    {
        $context = $this->requireStudent();
        if ($context === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика.', 403);
        }
        return $this->serviceResult((new ProfileService())->studentAttendance($context->actor, Yii::$app->request->post()));
    }
}
