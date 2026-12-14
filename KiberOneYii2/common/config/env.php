<?php

/**
 * Robust local .env loader for Yii2 entrypoints.
 *
 * Rules:
 * - reads KiberOneYii2/.env only;
 * - does not overwrite real OS environment values by default;
 * - supports UTF-8 BOM, comments, `export KEY=...`, quoted values and escaped newlines;
 * - fails fast on malformed non-empty lines so broken env is not silently ignored.
 */
function kiberone_env_bootstrap(?string $baseDir = null, bool $overwrite = false): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $yiiRoot = dirname(__DIR__, 2);
    $files = [$yiiRoot . DIRECTORY_SEPARATOR . '.env'];

    foreach ($files as $file) {
        if (is_file($file)) {
            kiberone_env_load_file($file, $overwrite);
        }
    }
}

function kiberone_env_load_file(string $file, bool $overwrite = false): void
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Не удалось прочитать env-файл: ' . $file);
    }

    foreach ($lines as $lineNumber => $line) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', (string)$line) ?? (string)$line;
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        if (!preg_match('/^([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/i', $line, $matches)) {
            throw new RuntimeException(sprintf('Некорректная строка env в %s:%d', $file, $lineNumber + 1));
        }

        $key = $matches[1];
        $value = kiberone_env_parse_value($matches[2]);
        if (!$overwrite && getenv($key) !== false) {
            continue;
        }

        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key . '=' . $value);
    }
}

function kiberone_env_parse_value(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }

    $quote = $raw[0];
    if ($quote === '"' || $quote === "'") {
        $length = strlen($raw);
        $escaped = false;
        for ($index = 1; $index < $length; $index++) {
            $char = $raw[$index];
            if ($quote === '"' && $char === '\\' && !$escaped) {
                $escaped = true;
                continue;
            }
            if ($char === $quote && !$escaped) {
                $tail = trim(substr($raw, $index + 1));
                if ($tail !== '' && !str_starts_with($tail, '#')) {
                    throw new RuntimeException('Некорректный хвост после quoted env value.');
                }
                $value = substr($raw, 1, $index - 1);
                return $quote === '"'
                    ? stripcslashes($value)
                    : $value;
            }
            $escaped = false;
        }
        throw new RuntimeException('Незакрытая кавычка в env value.');
    }

    $value = preg_replace('/\s+#.*$/', '', $raw);
    return trim((string)$value);
}
