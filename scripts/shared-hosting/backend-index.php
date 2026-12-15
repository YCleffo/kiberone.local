<?php

$backendRoot = dirname(__DIR__, 2) . '/KiberOneYii2';

try {
    require $backendRoot . '/backend/web/index.php';
} catch (\Throwable $error) {
    $errorId = bin2hex(random_bytes(8));
    $details = sprintf(
        "[%s] %s: %s in %s:%d\n%s\n",
        $errorId,
        get_class($error),
        $error->getMessage(),
        $error->getFile(),
        $error->getLine(),
        $error->getTraceAsString()
    );

    $logFile = $backendRoot . '/backend/runtime/logs/bootstrap.log';
    if (!is_dir(dirname($logFile))) {
        @mkdir(dirname($logFile), 0775, true);
    }
    if (@file_put_contents($logFile, $details, FILE_APPEND | LOCK_EX) === false) {
        @error_log('KiberOne bootstrap error: ' . $details);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Kiberone-Error-Id: ' . $errorId);
    }

    $requestPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $debug = filter_var(getenv('YII_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN);
    $errorPayload = [
        'success' => false,
        'error' => [
            'code' => 'bootstrap_error',
            'message' => 'Сервис временно недоступен. Попробуйте позже.',
            'request_id' => $errorId,
        ],
    ];
    if ($debug) {
        $errorPayload['error']['detail'] = $details;
    }

    if (str_contains($requestPath, '/api/')) {
        echo json_encode($errorPayload, JSON_UNESCAPED_UNICODE);
    } else {
        $safeMessage = htmlspecialchars($errorPayload['error']['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Ошибка сервера</title></head>'
            . '<body><h1>500</h1><p>' . $safeMessage . '</p><p>ID: ' . htmlspecialchars($errorId, ENT_QUOTES, 'UTF-8') . '</p></body></html>';
    }
}
