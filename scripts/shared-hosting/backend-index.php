<?php

$backendRoot = dirname(__DIR__, 2) . '/KiberOneYii2';

require $backendRoot . '/common/config/env.php';
kiberone_env_bootstrap($backendRoot);

require $backendRoot . '/backend/web/index.php';
