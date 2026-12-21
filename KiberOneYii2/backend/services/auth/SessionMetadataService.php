<?php

namespace backend\services\auth;

use yii\web\Request;

final class SessionMetadataService
{
    /**
     * @param array<string,mixed> $clientSnapshot
     * @param array<string,mixed> $trustedMetadata
     */
    public function build(?string $userAgent, ?string $ipAddress, array $clientSnapshot, ?Request $request = null, array $trustedMetadata = []): array
    {
        $userAgent = trim((string)$userAgent);
        $browser = $this->browser($userAgent);
        $platform = $this->platform($userAgent);

        return [
            'login_method' => $this->clean($trustedMetadata['login_method'] ?? 'password', 20) ?: 'password',
            'browser' => $this->clean($clientSnapshot['browser'] ?? $browser, 80),
            'platform' => $this->clean($platform ?? ($clientSnapshot['platform'] ?? null), 80),
            'device_type' => $this->deviceType($userAgent, $clientSnapshot),
            'language' => $this->clean($clientSnapshot['language'] ?? null, 20),
            'timezone' => $this->clean($clientSnapshot['timezone'] ?? null, 80),
            'screen' => $this->screen($clientSnapshot['screen'] ?? null),
            'location' => $this->location($ipAddress, $request),
        ];
    }

    private function browser(string $userAgent): ?string
    {
        foreach ([
            'Edg/' => 'Microsoft Edge',
            'OPR/' => 'Opera',
            'Firefox/' => 'Firefox',
            'Chrome/' => 'Chrome',
            'Safari/' => 'Safari',
        ] as $needle => $label) {
            if (stripos($userAgent, $needle) !== false) {
                return $label;
            }
        }

        return $userAgent === '' ? null : 'Другой браузер';
    }

    private function platform(string $userAgent): ?string
    {
        foreach ([
            'Windows' => 'Windows',
            'Android' => 'Android',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Macintosh' => 'macOS',
            'Linux' => 'Linux',
        ] as $needle => $label) {
            if (stripos($userAgent, $needle) !== false) {
                return $label;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $snapshot */
    private function deviceType(string $userAgent, array $snapshot): string
    {
        $provided = $this->clean($snapshot['device_type'] ?? null, 20);
        if (in_array($provided, ['desktop', 'tablet', 'mobile'], true)) {
            return $provided;
        }
        if (preg_match('/iPad|Tablet/i', $userAgent)) {
            return 'tablet';
        }
        if (preg_match('/Mobile|Android|iPhone/i', $userAgent)) {
            return 'mobile';
        }
        return 'desktop';
    }

    /** @param mixed $value */
    private function screen($value): ?string
    {
        if (!is_array($value)) {
            return null;
        }
        $width = max(0, min(10000, (int)($value['width'] ?? 0)));
        $height = max(0, min(10000, (int)($value['height'] ?? 0)));
        return $width > 0 && $height > 0 ? $width . 'x' . $height : null;
    }

    private function location(?string $ipAddress, ?Request $request): string
    {
        $ipAddress = trim((string)$ipAddress);
        if ($ipAddress === '' || $this->isPrivateIp($ipAddress)) {
            return 'Локальная сеть';
        }

        $headers = $request?->headers;
        $parts = array_filter([
            $headers?->get('X-Geo-City'),
            $headers?->get('X-Geo-Region'),
            $headers?->get('CF-IPCountry'),
        ], static fn(mixed $value): bool => is_string($value) && trim($value) !== '');

        return $parts ? implode(', ', array_map('trim', $parts)) : 'Местоположение не определено';
    }

    private function isPrivateIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** @param mixed $value */
    private function clean($value, int $maxLength): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $value = trim(strip_tags((string)$value));
        return $value === '' ? null : mb_substr($value, 0, $maxLength);
    }
}
