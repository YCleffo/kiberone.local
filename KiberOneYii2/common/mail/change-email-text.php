<?php

/** @var yii\web\View $this */
/** @var string $code */

echo $this->renderFile(__DIR__ . '/kiberone/text.php', [
    'eyebrow' => 'Безопасность',
    'title' => 'Подтверждение смены email',
    'intro' => 'Введите этот код в KiberOne, чтобы подтвердить новый email.',
    'code' => $code,
    'codeLabel' => 'Код подтверждения',
    'note' => 'Если вы не запрашивали смену email, проигнорируйте это письмо.',
]);
