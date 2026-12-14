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
?>
<?php if ($eyebrow): ?>
    <div style="font-size: 12px; line-height: 16px; text-transform: uppercase; color: rgba(34, 96, 255, .72); font-weight: 700; margin-bottom: 10px;">
        <?= Html::encode($eyebrow) ?>
    </div>
<?php endif; ?>

<h1 style="margin: 0 0 14px; color: #2260ff; font-size: 30px; line-height: 36px; font-weight: 700;">
    <?= Html::encode($title) ?>
</h1>

<div style="color: #2260ff; font-size: 16px; line-height: 24px; margin-bottom: 22px;">
    <?= nl2br(Html::encode($intro)) ?>
</div>

<?php if ($code): ?>
    <div style="background: #eef4ff; border: 1px solid #cfe0ff; border-radius: 22px; padding: 18px 20px; margin: 22px 0;">
        <div style="color: rgba(34, 96, 255, .68); font-size: 13px; line-height: 18px; margin-bottom: 8px;">
            <?= Html::encode($codeLabel) ?>
        </div>
        <div style="color: #2260ff; font-size: 34px; line-height: 42px; font-weight: 700; letter-spacing: 6px;">
            <?= Html::encode($code) ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($buttonText && $buttonUrl): ?>
    <div style="margin: 24px 0;">
        <a href="<?= Html::encode($buttonUrl) ?>" style="display: inline-block; background: #2260ff; color: #ffffff; text-decoration: none; border-radius: 999px; padding: 14px 24px; font-size: 15px; line-height: 18px; font-weight: 700;">
            <?= Html::encode($buttonText) ?>
        </a>
    </div>
<?php endif; ?>

<?php if ($details): ?>
    <table role="presentation" width="100%" style="margin: 22px 0; border: 1px solid #dbe7ff; border-radius: 18px; overflow: hidden;">
        <?php foreach ($details as $detail): ?>
            <tr>
                <td style="padding: 12px 14px; color: rgba(34, 96, 255, .66); font-size: 13px; line-height: 18px; border-bottom: 1px solid #edf3ff; width: 38%;">
                    <?= Html::encode($detail['label'] ?? '') ?>
                </td>
                <td style="padding: 12px 14px; color: #2260ff; font-size: 14px; line-height: 18px; border-bottom: 1px solid #edf3ff; font-weight: 700;">
                    <?= Html::encode($detail['value'] ?? '') ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<?php if ($note): ?>
    <div style="background: #fff7df; border: 1px solid #ffe4a3; color: #8a6100; border-radius: 18px; padding: 14px 16px; font-size: 14px; line-height: 20px; margin-top: 22px;">
        <?= nl2br(Html::encode($note)) ?>
    </div>
<?php endif; ?>

<?php if ($footerText): ?>
    <div style="color: rgba(34, 96, 255, .68); font-size: 13px; line-height: 20px; margin-top: 22px;">
        <?= nl2br(Html::encode($footerText)) ?>
    </div>
<?php endif; ?>
