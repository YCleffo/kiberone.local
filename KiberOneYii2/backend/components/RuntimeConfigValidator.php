<?php

namespace backend\components;

use Yii;
use yii\base\Application;
use yii\base\BootstrapInterface;

final class RuntimeConfigValidator implements BootstrapInterface
{
    /**
     * @param \yii\base\Application $app
     * @return void
     */
    public function bootstrap($app): void
    {
        if (!$app instanceof Application || !$this->isProduction()) {
            return;
        }

        $params = $app->params;
        $publicDomain = trim((string)($params['app.publicDomain'] ?? ''));

        $this->assertHttpsUrl((string)($params['backend.adminBaseUrl'] ?? ''), 'KIBERONE_ADMIN_BASE_URL');
        $this->assertHttpsUrl((string)($params['frontendUrl'] ?? ''), 'FRONTEND_BASE_URL');
        if ($app->request->cookieValidationKey === '') {
            $this->report('COOKIE_VALIDATION_KEY is required in production.');
        }

        $this->assertPublicHost((string)($params['backend.apiHost'] ?? ''), 'KIBERONE_API_HOST');
        $this->assertCookieDomain((string)($params['backend.sessionCookieDomain'] ?? ''), $publicDomain, 'KIBERONE_BACKEND_SESSION_COOKIE_DOMAIN');
        $this->assertCookieDomain((string)($params['api.sessionCookieDomain'] ?? ''), $publicDomain, 'KIBERONE_API_SESSION_COOKIE_DOMAIN');
        $this->assertEnabled(($params['backend.sessionCookieSecure'] ?? null) === true, 'KIBERONE_BACKEND_SESSION_COOKIE_SECURE');

        $this->assertCorsOrigins((string)(getenv('API_ALLOWED_ORIGINS') ?: ''));
        $this->assertDisabled((bool)($params['api.sessionReturnBearer'] ?? false), 'KIBERONE_API_SESSION_RETURN_BEARER');
    }

    private function isProduction(): bool
    {
        $env = strtolower((string)(getenv('YII_ENV') ?: (defined('YII_ENV') ? YII_ENV : 'dev')));
        return in_array($env, ['prod', 'production'], true);
    }

    private function report(string $message): void
    {
        if (function_exists('Yii') && class_exists(Yii::class, false) && Yii::$app !== null) {
            Yii::warning(['event' => 'runtime_config_violation', 'message' => $message], __METHOD__);
            return;
        }

        error_log('KiberOne runtime config violation: ' . $message);
    }

    private function assertHttpsUrl(string $value, string $envName): void
    {
        $value = trim($value);
        if ($value === '') {
            $this->report($envName . ' is required in production.');
            return;
        }
        $parts = parse_url($value);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            $this->report($envName . ' must be an absolute HTTPS URL in production.');
            return;
        }
        $this->assertPublicHost($host, $envName);
    }

    private function assertPublicHost(string $host, string $envName): void
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            $this->report($envName . ' host is required in production.');
            return;
        }
        if ($host === 'localhost' || str_ends_with($host, '.local') || $this->isPrivateHost($host)) {
            $this->report($envName . ' must not use localhost, .local, loopback, or private LAN hosts in production.');
        }
    }

    private function assertCookieDomain(string $domain, string $publicDomain, string $envName): void
    {
        $domain = strtolower(ltrim(trim($domain), '.'));
        if ($domain === '') {
            return;
        }
        $this->assertPublicHost($domain, $envName);
        if ($publicDomain === '') {
            return;
        }

        $expected = strtolower(ltrim($publicDomain, '.'));
        if ($domain !== $expected && !str_ends_with($domain, '.' . $expected)) {
            $this->report($envName . ' must match KIBERONE_PUBLIC_DOMAIN.');
        }
    }

    private function assertCorsOrigins(string $origins): void
    {
        $items = array_filter(array_map('trim', explode(',', $origins)));
        if ($items === []) {
            return;
        }
        foreach ($items as $origin) {
            if ($origin === '*') {
                $this->report('API_ALLOWED_ORIGINS must not contain wildcard origins with credentials.');
                continue;
            }
            $this->assertHttpsUrl(rtrim($origin, '/'), 'API_ALLOWED_ORIGINS');
        }
    }

    private function assertDisabled(bool $enabled, string $envName): void
    {
        if ($enabled) {
            $this->report($envName . ' must be disabled in production.');
        }
    }

    private function assertEnabled(bool $enabled, string $envName): void
    {
        if (!$enabled) {
            $this->report($envName . ' must be enabled in production.');
        }
    }

    private function isPrivateHost(string $host): bool
    {
        if ($host === '127.0.0.1' || $host === '::1' || str_starts_with($host, '127.')) {
            return true;
        }
        if (preg_match('/^10\./', $host) || preg_match('/^192\.168\./', $host)) {
            return true;
        }
        if (preg_match('/^172\.(\d+)\./', $host, $matches)) {
            $second = (int)$matches[1];
            return $second >= 16 && $second <= 31;
        }

        return false;
    }
}
