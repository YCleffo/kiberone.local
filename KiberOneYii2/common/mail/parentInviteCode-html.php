<?php

/** @var yii\web\View $this */
/** @var string $code */
/** @var string|null $student */
/** @var string|null $group */
/** @var string|null $buttonUrl */

$this->title = 'Код приглашения родителя';
$student = $student ?? null;
$group = $group ?? null;
$buttonUrl = $buttonUrl ?? null;

$details = [];

if (!empty($student)) {
    $details[] = ['label' => 'Ученик', 'value' => $student];
}
if (!empty($group)) {
    $details[] = ['label' => 'Группа', 'value' => $group];
}
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Приглашение',
    'title' => 'Код приглашения родителя',
    'intro' => 'Используйте этот код, чтобы привязать родительский аккаунт к ученику.',
    'code' => $code,
    'codeLabel' => 'Код приглашения',
    'buttonText' => $buttonUrl ? 'Открыть KiberOne' : null,
    'buttonUrl' => $buttonUrl ?? null,
    'details' => $details,
    'note' => 'Передавайте код только родителю или законному представителю ученика.',
]) ?>
