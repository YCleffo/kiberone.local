<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Exercises the real HTTP router, filters, authentication and response envelope. */
final class ApiHttpBoundaryTest extends TestCase
{
    private const PUBLIC_ACTIONS = [
        'api/v1/health/index', 'api/v1/open-api/index',
        'api/v1/auth/login', 'api/v1/auth/link-login', 'api/v1/auth/restore-password',
        'api/v1/auth/confirm-password-reset', 'api/v1/parent/registration/captcha',
        'api/v1/parent/registration/register', 'api/v1/parent/registration/find-child',
        'api/v1/media/download',
    ];

    private static array $servers = [];
    private static array $ports = [];
    private static ?\backend\tests\IsolatedDatabase $httpDatabase = null;
    private static array $tokens = [];
    private static array $environment = [];

    public static function setUpBeforeClass(): void
    {
        global $testDatabase;
        self::assertNotNull($testDatabase, 'An isolated database is required.');
        $config = (require dirname(__DIR__, 3) . '/common/config/main-local.php')['components']['db'];
        self::$httpDatabase = new \backend\tests\IsolatedDatabase($config);
        self::$httpDatabase->activate();
        register_shutdown_function([self::class, 'tearDownAfterClass']);
        foreach (['YII_ENV', 'YII_DEBUG'] as $name) self::$environment[$name] = getenv($name);
        $web = dirname(__DIR__, 2) . '/web';
        putenv('YII_ENV=dev');
        // Отладка включена, чтобы тела 5xx несли трассировку исключения: без неё CI-логи
        // показывают лишь общий envelope и первопричину internal error не видно.
        putenv('YII_DEBUG=1');
        for ($i = 0; $i < 4; $i++) {
            do {
                $port = random_int(20000, 47000);
            } while (in_array($port, self::$ports, true));
            $log = tempnam(sys_get_temp_dir(), 'kiberone-http-test-');
            $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $web, $web . '/index.php'],
                [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $web, null, ['bypass_shell' => true]);
            if (!is_resource($process)) throw new RuntimeException('Unable to start test HTTP server.');
            fclose($pipes[0]);
            self::$servers[] = [$process, $log];
            self::$ports[] = $port;
            $ready = false;
            for ($attempt = 0; $attempt < 20; $attempt++) {
                $request = curl_init("http://127.0.0.1:$port/api/v1/health");
                curl_setopt_array($request, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2]);
                curl_exec($request);
                $ready = curl_getinfo($request, CURLINFO_RESPONSE_CODE) === 200;
                curl_close($request);
                if ($ready) break;
                usleep(100000);
            }
            self::assertTrue($ready, 'HTTP test server did not start.');
        }
    }

    public static function tearDownAfterClass(): void
    {
        foreach (self::$servers as [$process, $log]) {
            proc_terminate($process);
            proc_close($process);
            @unlink($log);
        }
        self::$servers = self::$ports = [];
        self::$tokens = [];
        foreach (self::$environment as $name => $value) putenv($value === false ? $name : $name . '=' . $value);
        self::$environment = [];
        if (self::$httpDatabase !== null) {
            self::$httpDatabase->close();
            self::$httpDatabase = null;
            global $testDatabase;
            $testDatabase?->activate();
        }
    }

    private function routes(): array
    {
        $config = file_get_contents(dirname(__DIR__, 2) . '/config/main.php');
        preg_match_all("/'((?:GET|POST|PUT|PATCH|DELETE)\\s+api\\/v1\\/[^']*)'\\s*=>\\s*'([^']+)'/", $config, $matches, PREG_SET_ORDER);
        $routes = [];
        foreach ($matches as $match) {
            [$method, $pattern] = explode(' ', $match[1], 2);
            $path = '/' . preg_replace('/<[^>]+>/', '2147483000', $pattern);
            $specPath = preg_replace('/<([a-zA-Z_][a-zA-Z0-9_]*)(?::[^>]+)?>/', '{$1}', substr($pattern, strlen('api/v1')));
            $routes[$method . ' ' . $path] = ['method' => $method, 'path' => $path, 'target' => $match[2], 'spec_path' => $specPath];
        }
        return array_values($routes);
    }

    public function testEveryProtectedApiRouteRejectsGuestsAndInvalidTokens(): void
    {
        $requests = [];
        foreach ($this->routes() as $route) {
            if (in_array($route['target'], self::PUBLIC_ACTIONS, true)) continue;
            $requests[] = $route + ['label' => 'guest', 'token' => null];
            $requests[] = $route + ['label' => 'invalid token', 'token' => str_repeat('f', 64)];
        }
        self::assertGreaterThan(400, count($requests));
        $failures = [];
        foreach ($this->send($requests) as $result) {
            if ($result['status'] !== 401 || ($result['body']['success'] ?? null) !== false) {
                $failures[] = $result['label'] . ' ' . $result['method'] . ' ' . $result['path'] . ' -> ' . $result['status'];
            }
        }
        self::assertSame([], $failures, implode("\n", $failures));
    }

    public function testPublicApiRoutesHandleEmptyOrMissingResourcesWithoutInternalError(): void
    {
        $routes = array_values(array_filter($this->routes(), fn($route) => in_array($route['target'], self::PUBLIC_ACTIONS, true)));
        self::assertCount(count(self::PUBLIC_ACTIONS), $routes);
        foreach ($this->send($routes) as $result) {
            $diagnostic = $result['path'] . ' body=' . (is_array($result['body'])
                ? json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)
                : substr((string)($result['raw'] ?? ''), 0, 2000));
            if ($result['status'] >= 500) {
                // Тело debug-страницы утоплено в CSS; полная трассировка есть в журнале сервера.
                $runtime = getenv('KIBERONE_TEST_RUNTIME_PATH');
                $logFile = $runtime ? $runtime . '/logs/app.log' : '';
                if ($logFile !== '' && is_file($logFile)) {
                    $handle = fopen($logFile, 'rb');
                    $size = (int)filesize($logFile);
                    fseek($handle, max(0, $size - 6000));
                    $diagnostic .= "\nserver-log=" . stream_get_contents($handle);
                    fclose($handle);
                }
            }
            self::assertGreaterThanOrEqual(200, $result['status'], $diagnostic);
            self::assertLessThan(500, $result['status'], $diagnostic);
            if ($result['target'] === 'api/v1/media/download') self::assertSame(404, $result['status']);
        }
    }

    public function testAnonymousAdminRoutesCannotExposeData(): void
    {
        $paths = ['database', 'database/rows?table=admins', 'database/export?table=api_session',
            'migrations', 'audit-events', 'security-events', 'admins', 'users', 'groups',
            'parent-student', 'message-status', 'homework-submissions', 'tasks', 'student-typing-results'];
        $requests = array_map(fn($path) => ['method' => 'GET', 'path' => '/' . $path], $paths);
        foreach ($this->send($requests) as $result) {
            self::assertContains($result['status'], [302, 303, 401, 403], $result['path']);
        }
    }

    private function loadOpenApiSpec(): array
    {
        if (!function_exists('yaml_parse_file')) {
            self::markTestSkipped('ext-yaml is not available');
        }
        $spec = yaml_parse_file(dirname(__DIR__, 2) . '/web/openapi.yaml');
        self::assertIsArray($spec);
        return $spec;
    }

    public function testForbiddenActorTypesAreRejectedAcrossTheDocumentedApi(): void
    {
        $spec = $this->loadOpenApiSpec();
        $tokens = $this->roleTokens();
        $requests = [];
        foreach ($this->routes() as $route) {
            if (in_array($route['target'], self::PUBLIC_ACTIONS, true)) continue;
            $allowed = $spec['paths'][$route['spec_path']][strtolower($route['method'])]['x-required-roles'] ?? [];
            foreach ($tokens as $role => $token) {
                if (!in_array($role, $allowed, true)) $requests[] = $route + ['label' => $role, 'token' => $token];
            }
        }
        self::assertGreaterThan(300, count($requests));
        $failures = [];
        foreach ($this->send($requests) as $result) {
            $status = $result['status'];
            $code = $result['body']['error']['code'] ?? '';
            if ($status !== 403 && !($status === 422 && $code === 'chat_context_required')) {
                $failures[] = $result['label'] . ' ' . $result['method'] . ' ' . $result['path'] . ' -> ' . $status . ' ' . $code;
            }
        }
        self::assertSame([], $failures, implode("\n", $failures));
    }

    public function testEveryProtectedRouteHandlesAnAuthorizedRequestWithMissingOrInvalidResources(): void
    {
        $spec = $this->loadOpenApiSpec();
        $tokens = $this->roleTokens();
        $requests = [];
        foreach ($this->routes() as $route) {
            if (in_array($route['target'], self::PUBLIC_ACTIONS, true)) continue;
            // Actual session revocation is exercised in FunctionalAuthAndSecurityTest.
            if (in_array($route['target'], ['api/v1/auth/logout', 'api/v1/auth/logout-all', 'api/v1/auth/revoke-session', 'api/v1/auth/revoke-other-sessions'], true)) continue;
            $roles = $spec['paths'][$route['spec_path']][strtolower($route['method'])]['x-required-roles'] ?? [];
            foreach (['staff:admin', 'student', 'parent:approved', 'staff:tutor', 'staff:assistant'] as $role) {
                if (in_array($role, $roles, true)) {
                    $requests[] = $route + ['label' => $role, 'token' => $tokens[$role]];
                    break;
                }
            }
        }
        self::assertGreaterThan(220, count($requests));
        $failures = [];
        foreach ($this->send($requests) as $result) {
            if ($result['status'] < 200 || $result['status'] >= 500) {
                $failures[] = $result['method'] . ' ' . $result['path'] . ' -> ' . $result['status'] . ' ' . ($result['body']['error']['code'] ?? '');
                continue;
            }
            if (is_array($result['body'])) {
                $this->assertNoInternalSecrets($result['body'], $result['path']);
            }
        }
        self::assertSame([], $failures, implode("\n", $failures));
    }

    public function testMalformedJsonAndUnknownApiPathReturnCanonicalErrors(): void
    {
        $token = $this->roleTokens()['student'];
        $results = $this->send([
            ['method' => 'POST', 'path' => '/api/v1/me/settings', 'token' => $token, 'raw_payload' => '{"settings":'],
            ['method' => 'GET', 'path' => '/api/v1/unknown-test-route', 'token' => $token],
        ]);
        self::assertSame(400, $results[0]['status']);
        self::assertSame(404, $results[1]['status']);
        foreach ($results as $result) {
            self::assertFalse($result['body']['success']);
            self::assertIsString($result['body']['error']['code']);
        }
    }

    private function assertNoInternalSecrets(array $body, string $path): void
    {
        foreach ($body as $key => $value) {
            if (is_string($key)) {
                self::assertNotContains(strtolower($key), ['password_hash', 'token_hash', 'auth_key', 'attempt_hash', 'client_request_hash', 'storage_key'], $path);
            }
            if (is_array($value)) $this->assertNoInternalSecrets($value, $path);
        }
    }

    private function roleTokens(): array
    {
        if (self::$tokens !== []) return self::$tokens;
        $db = self::$httpDatabase->connection;
        $suffix = bin2hex(random_bytes(6));
        $password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $roles = [];
        $studentEmail = 'boundary-student-' . $suffix . '@functional.test';
        $db->prepare('INSERT INTO users (first_name,last_name,email,email_normalized,password,status,contract,must_change) VALUES (?,?,?,?,?,\'active\',\'yes\',0)')
            ->execute(['Boundary', 'Student', $studentEmail, $studentEmail, $password]);
        $roles['student'] = ['student', (int)$db->lastInsertId()];
        $parentEmail = 'boundary-parent-' . $suffix . '@functional.test';
        $db->prepare('INSERT INTO parents (first_name,last_name,email,email_normalized,password,status,must_change) VALUES (?,?,?,?,?,\'active\',0)')
            ->execute(['Boundary', 'Parent', $parentEmail, $parentEmail, $password]);
        $roles['parent:approved'] = ['parent', (int)$db->lastInsertId()];
        foreach (['tutor', 'assistant', 'admin'] as $index => $role) {
            $email = 'boundary-' . $role . '-' . $suffix . '@functional.test';
            $id = 600000 + $index;
            $db->prepare('INSERT INTO admins (id,email,email_normalized,password,first_name,last_name,role,must_change) VALUES (?,?,?,?,?,?,?,0)')
                ->execute([$id, $email, $email, $password, 'Boundary', ucfirst($role), $role]);
            $roles['staff:' . $role] = ['staff', $id];
        }
        $tokens = [];
        $session = $db->prepare('INSERT INTO api_session (actor_type,actor_id,token_hash,created_at,last_used_at,expires_at) VALUES (?,?,?,?,?,?)');
        foreach ($roles as $role => [$type, $id]) {
            $token = bin2hex(random_bytes(32));
            $now = date('Y-m-d H:i:s');
            $session->execute([$type, $id, hash('sha256', $token), $now, $now, date('Y-m-d H:i:s', time() + 3600)]);
            $tokens[$role] = $token;
        }
        return self::$tokens = $tokens;
    }

    /** @return array<int,array<string,mixed>> */
    private function send(array $requests): array
    {
        $results = [];
        foreach (array_chunk($requests, 24) as $batch) {
            $multi = curl_multi_init();
            $handles = [];
            foreach ($batch as $index => $spec) {
                $port = self::$ports[$index % count(self::$ports)];
                $handle = curl_init('http://127.0.0.1:' . $port . $spec['path']);
                $headers = ['Accept: application/json', 'Content-Type: application/json'];
                if (!empty($spec['token'])) $headers[] = 'Authorization: Bearer ' . $spec['token'];
                curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                    CURLOPT_CUSTOMREQUEST => $spec['method'], CURLOPT_HTTPHEADER => $headers]);
                if ($spec['method'] !== 'GET') curl_setopt($handle, CURLOPT_POSTFIELDS, $spec['raw_payload'] ?? json_encode($spec['payload'] ?? new \stdClass()));
                curl_multi_add_handle($multi, $handle);
                $handles[] = $handle;
            }
            do {
                $state = curl_multi_exec($multi, $running);
                if ($running && curl_multi_select($multi, 1) === -1) usleep(1000);
            } while ($running && $state === CURLM_OK);
            foreach ($handles as $index => $handle) {
                $spec = $batch[$index];
                unset($spec['token']);
                $raw = (string)curl_multi_getcontent($handle);
                $results[] = $spec + ['status' => (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                    'body' => json_decode($raw, true), 'raw' => $raw];
                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
            }
            curl_multi_close($multi);
        }
        return $results;
    }
}
