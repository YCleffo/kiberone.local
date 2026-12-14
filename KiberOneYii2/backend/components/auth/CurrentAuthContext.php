<?php

namespace backend\components\auth;

use yii\base\Component;
use yii\web\UnauthorizedHttpException;

class CurrentAuthContext extends Component
{
    private ?AuthContext $context = null;

    public function set(?AuthContext $context): void
    {
        $this->context = $context;
    }

    public function get(): ?AuthContext
    {
        return $this->context;
    }

    public function require(): AuthContext
    {
        if ($this->context === null) {
            throw new UnauthorizedHttpException('Требуется авторизация.');
        }

        return $this->context;
    }
}
