<?php

use yii\helpers\Html;

/** @var \yii\web\View $this view component instance */
/** @var \yii\mail\MessageInterface $message the message being composed */
/** @var string $content main view render result */

?>
<?php $this->beginPage() ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=<?= Yii::$app->charset ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
    <style type="text/css">
        body { margin: 0; padding: 0; background: #eef4ff; color: #2260ff; font-family: Arial, Helvetica, sans-serif; -webkit-font-smoothing: antialiased; }
        table { border-collapse: collapse; }
        a { color: #2260ff; }
        .mail-page { width: 100%; background: #eef4ff; padding: 28px 12px; }
        .mail-shell { width: 100%; max-width: 640px; margin: 0 auto; }
        .mail-top { background: #2260ff; border-radius: 26px 26px 0 0; padding: 22px 26px; color: #ffffff; }
        .mail-logo { display: inline-block; width: 42px; height: 42px; border-radius: 12px; background: #ffffff; color: #2260ff; text-align: center; line-height: 42px; font-size: 24px; font-weight: 700; vertical-align: middle; }
        .mail-brand { display: inline-block; margin-left: 12px; vertical-align: middle; }
        .mail-brand strong { display: block; font-size: 22px; line-height: 24px; }
        .mail-brand span { display: block; font-size: 11px; line-height: 14px; text-transform: uppercase; opacity: .82; }
        .mail-body { background: #ffffff; border: 1px solid #dbe7ff; border-top: 0; border-radius: 0 0 26px 26px; padding: 30px 28px; box-shadow: 0 18px 45px rgba(34, 96, 255, .16); }
        .mail-footer { color: rgba(34, 96, 255, .7); font-size: 12px; line-height: 18px; padding: 18px 8px 0; text-align: center; }
        @media only screen and (max-width: 520px) {
            .mail-page { padding: 12px 8px; }
            .mail-top { border-radius: 20px 20px 0 0; padding: 18px; }
            .mail-body { border-radius: 0 0 20px 20px; padding: 22px 18px; }
        }
    </style>
</head>
<body>
    <?php $this->beginBody() ?>
    <div class="mail-page">
        <div class="mail-shell">
            <div class="mail-top">
                <span class="mail-logo">K</span>
                <span class="mail-brand">
                    <strong>KiberOne</strong>
                    <span>Панель управления</span>
                </span>
            </div>
            <div class="mail-body">
                <?= $content ?>
            </div>
            <div class="mail-footer">
                © <?= date('Y') ?> KiberOne. Вы получили письмо, потому что ваш email указан в системе KiberOne.
            </div>
        </div>
    </div>
    <?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage(); ?>
