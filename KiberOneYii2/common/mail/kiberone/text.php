<?php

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

$lines = ['KiberOne'];

if (!empty($eyebrow)) {
    $lines[] = $eyebrow;
}

$lines[] = $title;
$lines[] = $intro;

if (!empty($code)) {
    $lines[] = ($codeLabel ?? 'Код') . ': ' . $code;
}

if (!empty($buttonUrl)) {
    $lines[] = ($buttonText ?? 'Открыть') . ': ' . $buttonUrl;
}

foreach ($details ?? [] as $detail) {
    $lines[] = ($detail['label'] ?? '') . ': ' . ($detail['value'] ?? '');
}

if (!empty($note)) {
    $lines[] = $note;
}

if (!empty($footerText)) {
    $lines[] = $footerText;
}

echo implode("\n\n", array_filter($lines, static fn (string $line): bool => trim((string) $line) !== ''));
