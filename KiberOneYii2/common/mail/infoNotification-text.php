<?php

/** @var yii\web\View $this */
/** @var string $title */
/** @var string $message */
/** @var string|null $buttonUrl */
/** @var string|null $buttonText */
/** @var array<int, array{label:string,value:string}>|null $details */

echo $this->renderFile(__DIR__ . '/kiberone/text.php', [
    'eyebrow' => 'Уведомление',
    'title' => $title,
    'intro' => $message,
    'buttonText' => $buttonText ?? ($buttonUrl ? 'Открыть KiberOne' : null),
    'buttonUrl' => $buttonUrl ?? null,
    'details' => $details ?? [],
]);
