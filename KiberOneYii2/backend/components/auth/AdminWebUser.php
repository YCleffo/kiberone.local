<?php

namespace backend\components\auth;

use app\models\Admins;
use Yii;
use yii\web\User;

final class AdminWebUser extends User
{
    protected function renewAuthStatus()
    {
        parent::renewAuthStatus();
        $identity = $this->getIdentity(false);
        if ($identity instanceof Admins && !is_string(Yii::$app->session->get($this->authKeyParam))) {
            // Existing sessions created before authentication keys were introduced must log in again.
            $this->logout(false);
        }
    }
}
