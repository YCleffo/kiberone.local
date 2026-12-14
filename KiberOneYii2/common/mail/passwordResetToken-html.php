<?php

/** @var yii\web\View $this */
/** @var string|null $resetLink */
/** @var string|null $name */
/** @var string|null $accountType */

$resetLink = $resetLink ?? '#';
$username = $name ?: 'получатель';
$accountLabels = [
    'staff' => 'сотрудника',
    'student' => 'ученика',
    'parent' => 'родителя',
];
$accountLabel = $accountLabels[$accountType ?? ''] ?? 'аккаунта';
$this->title = 'Восстановление пароля';
?>
<?= $this->renderFile(__DIR__ . '/kiberone/template.php', [
    'eyebrow' => 'Безопасность',
    'title' => 'Восстановление пароля',
    'intro' => "Здравствуйте, {$username}.\nНажмите кнопку ниже, чтобы задать новый пароль для {$accountLabel} KiberOne.",
    'buttonText' => 'Сменить пароль',
    'buttonUrl' => $resetLink,
    'note' => 'Если вы не запрашивали восстановление пароля, просто проигнорируйте это письмо.',
    'footerText' => 'Ссылка действует ограниченное время.',
]) ?>
