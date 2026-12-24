<?php

namespace backend\components;

use Yii;
use yii\web\Request;

final class ApiCors
{
    public static function cors(): array
    {
        return [
            'Origin' => self::allowedOrigins(),
            'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
            'Access-Control-Request-Headers' => [
                'Authorization',
                'Content-Type',
                'Idempotency-Key',
                'X-Requested-With',
                'Origin',
                'Accept',
            ],
            'Access-Control-Allow-Headers' => [
                'Authorization',
                'Content-Type',
                'Idempotency-Key',
                'X-Requested-With',
                'Origin',
                'Accept',
            ],
            'Access-Control-Allow-Credentials' => true,
            'Access-Control-Max-Age' => 3600,
            'Access-Control-Expose-Headers' => ['Authorization', 'X-Pagination-Current-Page'],
        ];
    }

    public static function hasTrustedRequestOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');
        if ($origin !== null) {
            // An explicit Origin takes precedence. An opaque Origin cannot be trusted.
            $candidate = self::normalizeOrigin((string)$origin, true);
        } else {
            $candidate = self::normalizeOrigin((string)$request->headers->get('Referer', ''), false);
        }
        if ($candidate === null) {
            return false;
        }

        $allowed = array_merge([$request->hostInfo], self::allowedOrigins());
        foreach ($allowed as $value) {
            if ($candidate === self::normalizeOrigin($value, true)) {
                return true;
            }
        }
        return false;
    }

    public static function hasOriginHeaders(Request $request): bool
    {
        return $request->headers->has('Origin') || $request->headers->has('Referer');
    }

    private static function normalizeOrigin(string $value, bool $originOnly): ?string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/[\\x00-\\x20\\x7f\\\\]/', $value)) {
            return null;
        }
        $parts = parse_url($value);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        if ($originOnly && (($parts['path'] ?? '') !== '' && $parts['path'] !== '/' || isset($parts['query']) || isset($parts['fragment']))) {
            return null;
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $defaultPort = $scheme === 'https' ? 443 : 80;
        return $scheme . '://' . strtolower($parts['host']) . ($port === $defaultPort ? '' : ':' . $port);
    }

    private static function allowedOrigins(): array
    {
        $configured = self::originList(getenv('API_ALLOWED_ORIGINS') ?: '');
        if ($configured !== []) {
            return $configured;
        }

        $env = strtolower((string)(getenv('YII_ENV') ?: 'dev'));
        if (in_array($env, ['prod', 'production'], true)) {
            return [];
        }

        return self::originList(Yii::$app->params['api.devAllowedOrigins'] ?? []);
    }

    /**
     * @param array<string>|string $value
     */
    private static function originList($value): array
    {
        $origins = is_array($value) ? $value : explode(',', $value);
        $origins = array_map(static fn(mixed $origin): string => rtrim(trim((string)$origin), '/'), $origins);
        $origins = array_filter($origins, static fn(string $origin): bool => $origin !== '' && $origin !== '*');

        return array_values(array_unique($origins));
    }
}
