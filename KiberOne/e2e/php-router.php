<?php
/**
 * Router for PHP built-in server used by local E2E runs.
 *
 * Start from project root:
 *   php -S 127.0.0.1:8081 -t KiberOneYii2/backend/web KiberOne/e2e/php-router.php
 *
 * Serves existing static files from backend/web and forwards everything else to Yii2 index.php.
 */
$webRoot = realpath(__DIR__ . '/../../KiberOneYii2/backend/web');
$indexFile = $webRoot . DIRECTORY_SEPARATOR . 'index.php';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($webRoot !== false && $path !== '/') {
    $candidate = realpath($webRoot . DIRECTORY_SEPARATOR . ltrim(rawurldecode($path), '/\\'));
    if (
        $candidate !== false
        && str_starts_with($candidate, $webRoot . DIRECTORY_SEPARATOR)
        && is_file($candidate)
    ) {
        return false;
    }
}

require $indexFile;
