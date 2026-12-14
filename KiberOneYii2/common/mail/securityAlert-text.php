<?php

/** @var yii\web\View $this */
/** @var string $message */
/** @var string|null $ip */
/** @var string|null $time */
/** @var string|null $buttonUrl */

$details = [];

if (!empty($time)) {
    $details[] = ['label' => 'Время', 'value' => $time];
}
if (!empty($ip)) {
    $details[] = ['label' => 'IP', 'value' => $ip];
}

echo $this->renderFile(__DIR__ . '/kiberone/text.php', [
    'eyebrow' => 'Безопасность',
    'title' => 'Уведомление безопасности',
    'intro' => $message,
    'buttonText' => $buttonUrl ? 'Проверить аккаунт' : null,
    'buttonUrl' => $buttonUrl ?? null,
    'details' => $details,
    'note' => 'Если это были не вы, смените пароль и сообщите администратору.',
]);
