<?php

/** @var yii\web\View $this */
/** @var string $code */
/** @var string|null $purpose */
/** @var string|null $name */

$this->title = 'Код подтверждения';
$purpose = $purpose ?? 'для подтверждения действия';
$name = $name ?? 'получатель';
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Код доступа',
    'title' => 'Код подтверждения',
    'intro' => "Здравствуйте, {$name}.\nВаш код {$purpose}:",
    'code' => $code,
    'codeLabel' => 'Код',
    'note' => 'Никому не сообщайте этот код. Сотрудники KiberOne не запрашивают коды из писем.',
]) ?>
