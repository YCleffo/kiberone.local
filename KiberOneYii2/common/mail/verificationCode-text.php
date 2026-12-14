<?php

/** @var yii\web\View $this */
/** @var string $code */
/** @var string|null $purpose */
/** @var string|null $name */

$purpose = $purpose ?? 'для подтверждения действия';
$name = $name ?? 'получатель';

echo $this->renderFile(__DIR__ . '/kiberone/text.php', [
    'eyebrow' => 'Код доступа',
    'title' => 'Код подтверждения',
    'intro' => "Здравствуйте, {$name}.\nВаш код {$purpose}:",
    'code' => $code,
    'codeLabel' => 'Код',
    'note' => 'Никому не сообщайте этот код. Сотрудники KiberOne не запрашивают коды из писем.',
]);
