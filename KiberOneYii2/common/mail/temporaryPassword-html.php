<?php

/** @var yii\web\View $this */
/** @var string $password */
/** @var string|null $login */
/** @var string|null $name */
/** @var string|null $panelUrl */

$this->title = 'Временный пароль';
$name = $name ?? 'получатель';
$panelUrl = $panelUrl ?? (Yii::$app->params['frontendUrl'] ?? 'https://journal-kiber-one.ru');
$details = [];

if (!empty($login)) {
    $details[] = ['label' => 'Логин', 'value' => $login];
}
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Доступ',
    'title' => 'Временный пароль',
    'intro' => "Здравствуйте, {$name}.\nАдминистратор создал для вас временный пароль. Войдите в KiberOne и смените его в личном кабинете.",
    'code' => $password,
    'codeLabel' => 'Временный пароль',
    'buttonText' => 'Открыть KiberOne',
    'buttonUrl' => $panelUrl,
    'details' => $details,
    'note' => 'Не пересылайте пароль другим людям. После входа задайте постоянный пароль.',
]) ?>
