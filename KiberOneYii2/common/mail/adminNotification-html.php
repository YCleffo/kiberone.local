<?php

/** @var yii\web\View $this */
/** @var string $title */
/** @var string $message */
/** @var string|null $author */
/** @var string|null $buttonUrl */
/** @var string|null $buttonText */
/** @var array<int, array{label:string,value:string}>|null $details */

$this->title = $title;
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Сообщение администратора',
    'title' => $title,
    'intro' => $message,
    'buttonText' => $buttonText ?? ($buttonUrl ? 'Открыть панель' : null),
    'buttonUrl' => $buttonUrl ?? null,
    'details' => array_filter(array_merge(
        $author ? [['label' => 'Отправитель', 'value' => $author]] : [],
        $details ?? []
    )),
]) ?>
