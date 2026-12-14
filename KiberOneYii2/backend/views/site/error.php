<?php

/** @var yii\web\View $this */
/** @var string $name */
/** @var string $message */
/** @var Exception $exception*/

use yii\helpers\Html;
use yii\web\HttpException;

$statusCode = $exception instanceof HttpException ? $exception->statusCode : 500;
$safeMessage = trim((string)$message);
$errorTitle = $statusCode === 403 ? 'Доступ запрещён' : ($statusCode === 404 ? 'Страница не найдена' : $name);
$errorText = $safeMessage !== '' ? $safeMessage : 'Пожалуйста, свяжитесь с нами, если вы считаете, что это ошибка сервера.';
$redirectUrl = Yii::$app->urlManager->createUrl([Yii::$app->user->isGuest ? '/pages/login' : '/pages/index']);
$redirectDelaySeconds = 5;

$this->title = $errorTitle;
$this->registerMetaTag([
    'http-equiv' => 'refresh',
    'content' => $redirectDelaySeconds . ';url=' . $redirectUrl,
], 'backend-error-refresh');
$this->registerJs(
    'window.setTimeout(function(){ window.location.href = ' . \yii\helpers\Json::htmlEncode($redirectUrl) . '; }, ' . ($redirectDelaySeconds * 1000) . ');',
    \yii\web\View::POS_END,
    'backend-error-redirect'
);
?>
<div class="backend-error h-100 f fdc faic fjcc u__s">
    <div class="backend-error__code" aria-hidden="true"><?= Html::encode((string)$statusCode) ?></div>
    <h1><?= Html::encode($errorTitle) ?></h1>
    <p><?= nl2br(Html::encode($errorText)) ?></p>
    <span class="backend-error__redirect">
        Через <?= Html::encode((string)$redirectDelaySeconds) ?> секунд вернём на главную.
    </span>

    <div class="backend-error__actions f faic fjcc g12">
        <a href="<?= Html::encode($redirectUrl) ?>" class="btn btn__blue">
            На главную
        </a>
        <?php if (Yii::$app->request->referrer): ?>
            <a href="<?= Html::encode(Yii::$app->request->referrer) ?>" class="btn btn__white">
                Назад
            </a>
        <?php endif; ?>
    </div>
</div>
