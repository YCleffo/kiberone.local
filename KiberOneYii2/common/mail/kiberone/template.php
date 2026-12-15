<?php

use yii\helpers\Html;

/** @var yii\web\View $this */
/** @var string|null $eyebrow */
/** @var string $title */
/** @var string $intro */
/** @var string|null $code */
/** @var string|null $codeLabel */
/** @var string|null $buttonText */
/** @var string|null $buttonUrl */
/** @var array<int, array{label:string,value:string}> $details */
/** @var string|null $note */
/** @var string|null $footerText */

$eyebrow = $eyebrow ?? null;
$code = $code ?? null;
$codeLabel = $codeLabel ?? 'Код';
$buttonText = $buttonText ?? null;
$buttonUrl = $buttonUrl ?? null;
$details = $details ?? [];
$note = $note ?? null;
$footerText = $footerText ?? null;
$fontFamily = "'Poppins', 'Segoe UI', Arial, Helvetica, sans-serif";
$isSixDigitCode = is_string($code) && preg_match('/^\d{6}$/', $code) === 1;
?>
<?php if ($eyebrow): ?>
    <div style="font-family: <?= $fontFamily ?>; font-size: 12px; line-height: 16px; text-transform: uppercase; letter-spacing: .08em; color: rgba(34, 96, 255, .68); font-weight: 700; margin-bottom: 10px;">
        <?= Html::encode($eyebrow) ?>
    </div>
<?php endif; ?>

<h1 style="margin: 0 0 14px; font-family: <?= $fontFamily ?>; color: #2260ff; font-size: 30px; line-height: 36px; font-weight: 700; letter-spacing: -.01em;">
    <?= Html::encode($title) ?>
</h1>

<div style="font-family: <?= $fontFamily ?>; color: #3355a6; font-size: 16px; line-height: 24px; margin-bottom: 22px; overflow-wrap: anywhere;">
    <?= nl2br(Html::encode($intro)) ?>
</div>

<?php if ($isSixDigitCode): ?>
    <div style="background: #f3f7ff; border: 1px solid #cfe0ff; border-radius: 24px; padding: 20px 18px; margin: 22px 0; text-align: center;">
        <div style="font-family: <?= $fontFamily ?>; color: rgba(34, 96, 255, .68); font-size: 13px; line-height: 18px; margin-bottom: 14px;">
            <?= Html::encode($codeLabel) ?>
        </div>
        <table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin: 0 auto; border-collapse: separate; border-spacing: 8px 0;">
            <tr>
                <?php foreach (str_split($code) as $digit): ?>
                    <td style="width: 44px; height: 54px; border: 1px solid #cfe0ff; border-radius: 14px; background: #ffffff; text-align: center; vertical-align: middle; font-family: <?= $fontFamily ?>; color: #2260ff; font-size: 26px; line-height: 54px; font-weight: 700;">
                        <?= Html::encode($digit) ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        </table>
    </div>
<?php elseif ($code): ?>
    <div style="background: #f3f7ff; border: 1px solid #cfe0ff; border-radius: 22px; padding: 18px 20px; margin: 22px 0;">
        <div style="font-family: <?= $fontFamily ?>; color: rgba(34, 96, 255, .68); font-size: 13px; line-height: 18px; margin-bottom: 8px;">
            <?= Html::encode($codeLabel) ?>
        </div>
        <div style="font-family: <?= $fontFamily ?>; color: #2260ff; font-size: 30px; line-height: 38px; font-weight: 700; letter-spacing: 3px; overflow-wrap: anywhere;">
            <?= Html::encode($code) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($buttonText && $buttonUrl): ?>
    <div style="margin: 24px 0;">
        <a href="<?= Html::encode($buttonUrl) ?>" style="display: inline-block; font-family: <?= $fontFamily ?>; background: #2260ff; color: #ffffff; text-decoration: none; border-radius: 16px; padding: 14px 24px; font-size: 15px; line-height: 18px; font-weight: 600;">
            <?= Html::encode($buttonText) ?>
        </a>
    </div>
    <div style="font-family: <?= $fontFamily ?>; color: rgba(34, 96, 255, .62); font-size: 12px; line-height: 18px; margin: -10px 0 20px; overflow-wrap: anywhere;">
        Если кнопка не работает, скопируйте ссылку: <?= Html::encode($buttonUrl) ?>
    </div>
<?php endif; ?>

<?php if ($details): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 22px 0; width: 100%; border: 1px solid #dbe7ff; border-radius: 18px; border-collapse: separate; border-spacing: 0; overflow: hidden; background: #ffffff;">
        <?php foreach ($details as $index => $detail): ?>
            <?php $isLast = $index === array_key_last($details); ?>
            <tr>
                <td style="padding: 12px 14px; font-family: <?= $fontFamily ?>; color: rgba(34, 96, 255, .64); font-size: 13px; line-height: 18px; <?= $isLast ? '' : 'border-bottom: 1px solid #edf3ff;' ?> width: 38%;">
                    <?= Html::encode($detail['label'] ?? '') ?>
                </td>
                <td style="padding: 12px 14px; font-family: <?= $fontFamily ?>; color: #2260ff; font-size: 14px; line-height: 18px; <?= $isLast ? '' : 'border-bottom: 1px solid #edf3ff;' ?> font-weight: 600; overflow-wrap: anywhere;">
                    <?= Html::encode($detail['value'] ?? '') ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<?php if ($note): ?>
    <div style="background: #fff7df; border: 1px solid #ffe4a3; color: #8a6100; border-radius: 16px; padding: 14px 16px; font-family: <?= $fontFamily ?>; font-size: 14px; line-height: 20px; margin-top: 22px;">
        <?= nl2br(Html::encode($note)) ?>
    </div>
<?php endif; ?>

<?php if ($footerText): ?>
    <div style="color: rgba(34, 96, 255, .68); font-family: <?= $fontFamily ?>; font-size: 13px; line-height: 20px; margin-top: 22px;">
        <?= nl2br(Html::encode($footerText)) ?>
    </div>
<?php endif; ?>
