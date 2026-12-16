<?php

namespace backend\components;

use app\models\Admins;
use Yii;
use yii\helpers\Html;

final class StudentLoginLinkButton
{
    public static function render(?Admins $actor, int $studentId, string $returnUrl): string
    {
        if (!$actor instanceof Admins || !$actor->isSuperAdmin() || $studentId <= 0) {
            return '';
        }

        return Html::beginForm(['/users/login-link'], 'post', ['class' => 'inline-login-link-form'])
            . Html::hiddenInput('student_id', $studentId)
            . Html::hiddenInput('return', $returnUrl)
            . Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken())
            . Html::submitButton('Ссылка входа', [
                'class' => 'btn btn__blue login-link-btn',
                'title' => 'Сгенерировать одноразовую ссылку для входа ученика',
            ])
            . Html::endForm();
    }
}
