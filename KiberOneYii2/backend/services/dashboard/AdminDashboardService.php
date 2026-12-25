<?php

namespace backend\services\dashboard;

use backend\services\maintenance\DatabaseMigrationService;
use backend\services\maintenance\SchemaCheckService;
use Yii;
use yii\db\Connection;

final class AdminDashboardService
{
    private const CACHE_KEY = 'admin-dashboard:build';
    private const CACHE_TTL = 60;

    /** @var Connection */
    private $db;

    public function __construct(?Connection $db = null)
    {
        $this->db = $db ?? Yii::$app->db;
    }

    /**
     * Снимок дашборда. Тяжёлые проверки (миграции, схема БД) не выполняются
     * на горячем пути каждого рендера: результат кешится на CACHE_TTL секунд,
     * а $refresh=true принудительно пересобирает его (явный refresh).
     *
     * @return array<string, mixed>
     */
    public function build(bool $refresh = false): array
    {
        $cache = $this->cache();
        if (!$refresh && $cache !== null) {
            $cached = $cache->get(self::CACHE_KEY);
            if (is_array($cached) && isset($cached['generated_at'])) {
                return $cached;
            }
        }

        $payload = $this->buildPayload();
        if ($cache !== null) {
            $cache->set(self::CACHE_KEY, $payload, self::CACHE_TTL);
        }

        return $payload;
    }

    private function cache(): ?\yii\caching\CacheInterface
    {
        try {
            return Yii::$app->has('cache') ? Yii::$app->get('cache') : null;
        } catch (\Throwable $exception) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(): array
    {
        $migrationService = new DatabaseMigrationService($this->db);
        $migrationStatus = $migrationService->status();
        $migrationSummary = $migrationService->summary($migrationStatus);

        return [
            'stats' => $this->collectStats(),
            'resources' => $this->collectResources(),
            'environment' => $this->collectEnvironment(),
            'database' => $this->collectDatabase(),
            'migrations' => $migrationSummary,
            'schema' => (new SchemaCheckService())->check(false),
            'generated_at' => time(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function collectStats(): array
    {
        $defaults = [
            'students_total' => 0,
            'students_active' => 0,
            'groups_total' => 0,
            'memberships_active' => 0,
            'parents_total' => 0,
            'parents_pending' => 0,
            'staff_total' => 0,
            'modules_total' => 0,
            'lessons_total' => 0,
            'lessons_scheduled' => 0,
            'lessons_completed' => 0,
            'attendance_total' => 0,
            'homeworks_total' => 0,
            'homework_submissions_total' => 0,
            'student_typing_results_total' => 0,
            'chats_total' => 0,
            'messages_total' => 0,
            'parent_invites_total' => 0,
            'admin_notifications_total' => 0,
            'audit_events_total' => 0,
            'security_events_total' => 0,
        ];

        try {
            $row = $this->db->createCommand(
                "SELECT
                    (SELECT COUNT(*) FROM {{%users}}) AS students_total,
                    (SELECT COUNT(*) FROM {{%users}} WHERE status = :student_active) AS students_active,
                    (SELECT COUNT(*) FROM {{%groups}}) AS groups_total,
                    (SELECT COUNT(*) FROM {{%student_group_memberships}} WHERE status = 'active') AS memberships_active,
                    (SELECT COUNT(*) FROM {{%parents}}) AS parents_total,
                    (SELECT COUNT(*) FROM {{%parents}} WHERE status = 'pending') AS parents_pending,
                    (SELECT COUNT(*) FROM {{%admins}}) AS staff_total,
                    (SELECT COUNT(*) FROM {{%modules}}) AS modules_total,
                    (SELECT COUNT(*) FROM {{%lessons}}) AS lessons_total,
                    (SELECT COUNT(*) FROM {{%lessons}} WHERE status = 'scheduled') AS lessons_scheduled,
                    (SELECT COUNT(*) FROM {{%lessons}} WHERE status = 'completed') AS lessons_completed,
                    (SELECT COUNT(*) FROM {{%attendance}}) AS attendance_total,
                    (SELECT COUNT(*) FROM {{%homeworks}}) AS homeworks_total,
                    (SELECT COUNT(*) FROM {{%homework_submissions}}) AS homework_submissions_total,
                    (SELECT COUNT(*) FROM {{%student_typing_results}}) AS student_typing_results_total,
                    (SELECT COUNT(*) FROM {{%chat}}) AS chats_total,
                    (SELECT COUNT(*) FROM {{%message}}) AS messages_total,
                    (SELECT COUNT(*) FROM {{%parent_invites}}) AS parent_invites_total,
                    (SELECT COUNT(*) FROM {{%admin_notifications}}) AS admin_notifications_total,
                    (SELECT COUNT(*) FROM {{%audit_event}}) AS audit_events_total,
                    (SELECT COUNT(*) FROM {{%security_event}}) AS security_events_total",
                [':student_active' => 'Активный']
            )->queryOne();
        } catch (\Throwable $exception) {
            return $defaults;
        }

        if (!is_array($row)) {
            return $defaults;
        }

        foreach ($defaults as $key => $value) {
            if (array_key_exists($key, $row)) {
                $defaults[$key] = (int)$row[$key];
            }
        }

        return $defaults;
    }

    /**
     * @return array<string, mixed>
     */
    private function collectResources(): array
    {
        $cores = $this->cpuCores();
        $load = null;
        if (function_exists('sys_getloadavg')) {
            $raw = @sys_getloadavg();
            if (is_array($raw) && count($raw) >= 3 && is_numeric($raw[0])) {
                $load = [(float)$raw[0], (float)$raw[1], (float)$raw[2]];
            }
        }

        $loadPercent = null;
        if ($load !== null && $cores !== null && $cores > 0) {
            $loadPercent = min(100.0, round(($load[0] / $cores) * 100, 1));
        }

        $memory = $this->systemMemory();
        $disk = $this->diskUsage();

        return [
            'cpu_cores' => $cores,
            'load' => $load,
            'load_percent' => $loadPercent,
            'memory_total' => $memory['total'],
            'memory_used' => $memory['used'],
            'memory_available' => $memory['available'],
            'memory_percent' => $memory['percent'],
            'disk_total' => $disk['total'],
            'disk_free' => $disk['free'],
            'disk_used' => $disk['used'],
            'disk_percent' => $disk['percent'],
            'disk_path' => $disk['path'],
            'uptime_seconds' => $this->uptimeSeconds(),
        ];
    }

    private function cpuCores(): ?int
    {
        if (is_readable('/proc/cpuinfo')) {
            $raw = @file_get_contents('/proc/cpuinfo');
            if (is_string($raw)) {
                $count = preg_match_all('/^processor\s*:/m', $raw);
                if (is_int($count) && $count > 0) {
                    return $count;
                }
            }
        }

        $env = getenv('NUMBER_OF_PROCESSORS');
        if ($env !== false && ctype_digit((string)$env) && (int)$env > 0) {
            return (int)$env;
        }

        return null;
    }

    /**
     * @return array{total:?int,used:?int,available:?int,percent:?float}
     */
    private function systemMemory(): array
    {
        $empty = ['total' => null, 'used' => null, 'available' => null, 'percent' => null];
        if (!is_readable('/proc/meminfo')) {
            return $empty;
        }

        $raw = @file_get_contents('/proc/meminfo');
        if (!is_string($raw)) {
            return $empty;
        }

        $values = [];
        foreach (explode("\n", $raw) as $line) {
            if (preg_match('/^([A-Za-z0-9_()]+):\s+(\d+)\s+kB/', $line, $matches)) {
                $values[$matches[1]] = (int)$matches[2] * 1024;
            }
        }

        $total = $values['MemTotal'] ?? null;
        if ($total === null || $total <= 0) {
            return $empty;
        }

        $available = $values['MemAvailable'] ?? null;
        if ($available === null) {
            $available = ($values['MemFree'] ?? 0) + ($values['Buffers'] ?? 0) + ($values['Cached'] ?? 0);
        }
        $available = max(0, min($total, (int)$available));
        $used = max(0, $total - $available);

        return [
            'total' => $total,
            'used' => $used,
            'available' => $available,
            'percent' => round(($used / $total) * 100, 1),
        ];
    }

    /**
     * @return array{total:?int,free:?int,used:?int,percent:?float,path:string}
     */
    private function diskUsage(): array
    {
        $path = Yii::getAlias('@webroot', false) ?: Yii::getAlias('@app', false) ?: getcwd();
        $empty = ['total' => null, 'free' => null, 'used' => null, 'percent' => null, 'path' => (string)$path];
        if (!is_string($path) || $path === '') {
            return $empty;
        }

        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if (!is_numeric($total) || (float)$total <= 0) {
            return $empty;
        }

        $total = (int)$total;
        $free = is_numeric($free) ? max(0, min($total, (int)$free)) : null;
        $used = $free === null ? null : $total - $free;

        return [
            'total' => $total,
            'free' => $free,
            'used' => $used,
            'percent' => $used === null ? null : round(($used / $total) * 100, 1),
            'path' => $path,
        ];
    }

    private function uptimeSeconds(): ?int
    {
        if (!is_readable('/proc/uptime')) {
            return null;
        }

        $raw = @file_get_contents('/proc/uptime');
        if (!is_string($raw)) {
            return null;
        }

        $parts = preg_split('/\s+/', trim($raw));
        if (!is_array($parts) || !isset($parts[0]) || !is_numeric($parts[0])) {
            return null;
        }

        return (int)round((float)$parts[0]);
    }

    /**
     * @return array<string, mixed>
     */
    private function collectEnvironment(): array
    {
        $extensions = [];
        foreach (['pdo_mysql', 'mysqli', 'mbstring', 'intl', 'gd', 'zip', 'curl', 'openssl', 'fileinfo', 'json'] as $extension) {
            $extensions[$extension] = extension_loaded($extension);
        }

        $memoryLimit = ini_get('memory_limit');
        $maxExecutionTime = ini_get('max_execution_time');

        return [
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'os' => trim(php_uname('s') . ' ' . php_uname('r')),
            'architecture' => php_uname('m'),
            'server_software' => trim((string)($_SERVER['SERVER_SOFTWARE'] ?? '')),
            'hostname' => gethostname() ?: php_uname('n'),
            'timezone' => date_default_timezone_get(),
            'server_time' => date('d.m.Y H:i:s'),
            'memory_limit' => $memoryLimit !== false ? (string)$memoryLimit : '—',
            'max_execution_time' => $maxExecutionTime !== false ? (int)$maxExecutionTime : 0,
            'upload_max_filesize' => (string)(ini_get('upload_max_filesize') ?: '—'),
            'post_max_size' => (string)(ini_get('post_max_size') ?: '—'),
            'php_memory_usage' => memory_get_usage(true),
            'php_memory_peak' => memory_get_peak_usage(true),
            'extensions' => $extensions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectDatabase(): array
    {
        try {
            $row = $this->db->createCommand(
                'SELECT VERSION() AS version, DATABASE() AS db_name, @@character_set_database AS charset'
            )->queryOne();
            $sizeRow = $this->db->createCommand(
                'SELECT COUNT(*) AS tables_count,
                        COALESCE(SUM(data_length + index_length), 0) AS size_bytes
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()'
            )->queryOne();

            return [
                'name' => (string)($row['db_name'] ?? ''),
                'version' => (string)($row['version'] ?? ''),
                'charset' => (string)($row['charset'] ?? ''),
                'tables_count' => (int)($sizeRow['tables_count'] ?? 0),
                'size_bytes' => (int)($sizeRow['size_bytes'] ?? 0),
                'error' => null,
            ];
        } catch (\Throwable $exception) {
            return [
                'name' => '',
                'version' => '',
                'charset' => '',
                'tables_count' => 0,
                'size_bytes' => 0,
                'error' => $exception->getMessage(),
            ];
        }
    }

    public static function formatBytes(mixed $bytes, int $precision = 1): string
    {
        if (!is_numeric($bytes) || (float)$bytes <= 0) {
            return '0 Б';
        }

        $units = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'];
        $value = (float)$bytes;
        $power = (int)floor(log($value, 1024));
        $power = max(0, min($power, count($units) - 1));
        $converted = $value / (1024 ** $power);

        return number_format($converted, $power === 0 ? 0 : $precision, ',', ' ') . ' ' . $units[$power];
    }

    public static function formatDuration(?int $seconds): string
    {
        if ($seconds === null || $seconds < 0) {
            return 'н/д';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days . ' д ' . $hours . ' ч';
        }
        if ($hours > 0) {
            return $hours . ' ч ' . $minutes . ' мин';
        }

        return $minutes . ' мин';
    }
}
