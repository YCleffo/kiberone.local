<?php

/** @var yii\web\View $this */
/** @var string $title */
/** @var string $message */
/** @var string|null $student */
/** @var string|null $group */
/** @var string|null $deadline */
/** @var string|null $buttonUrl */

$details = [];

if (!empty($student)) {
    $details[] = ['label' => 'Ученик', 'value' => $student];
}
if (!empty($group)) {
    $details[] = ['label' => 'Группа', 'value' => $group];
}
if (!empty($deadline)) {
    $details[] = ['label' => 'Срок', 'value' => $deadline];
}

echo $this->renderFile(__DIR__ . '/kiberone/text.php', [
    'eyebrow' => 'Домашнее задание',
    'title' => $title,
    'intro' => $message,
    'buttonText' => $buttonUrl ? 'Открыть ДЗ' : null,
    'buttonUrl' => $buttonUrl ?? null,
    'details' => $details,
]);
