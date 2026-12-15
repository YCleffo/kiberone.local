<?php

/** @var yii\web\View $this */
/** @var string $title */
/** @var string $message */
/** @var string|null $tutor */
/** @var string|null $student */
/** @var string|null $group */
/** @var string|null $buttonUrl */
/** @var string|null $buttonText */

$this->title = $title;
$tutor = $tutor ?? null;
$student = $student ?? null;
$group = $group ?? null;
$buttonUrl = $buttonUrl ?? null;
$buttonText = $buttonText ?? null;

$details = [];

if (!empty($tutor)) {
    $details[] = ['label' => 'Тьютор', 'value' => $tutor];
}
if (!empty($student)) {
    $details[] = ['label' => 'Ученик', 'value' => $student];
}
if (!empty($group)) {
    $details[] = ['label' => 'Группа', 'value' => $group];
}
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Сообщение тьютора',
    'title' => $title,
    'intro' => $message,
    'buttonText' => $buttonText ?? ($buttonUrl ? 'Открыть KiberOne' : null),
    'buttonUrl' => $buttonUrl ?? null,
    'details' => $details,
]) ?>
