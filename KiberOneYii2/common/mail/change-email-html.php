<?php
/** @var yii\web\View $this */
/** @var string $code */

$this->title = 'Смена email';
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Безопасность',
    'title' => 'Подтверждение смены email',
    'intro' => 'Введите этот код в KiberOne, чтобы подтвердить новый email.',
    'code' => $code,
    'codeLabel' => 'Код подтверждения',
    'note' => 'Если вы не запрашивали смену email, проигнорируйте это письмо.',
]) ?>
