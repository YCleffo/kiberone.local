<?php

namespace backend\components;

use Yii;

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
                'X-Requested-With',
                'Origin',
                'Accept',
            ],
            'Access-Control-Allow-Headers' => [
                'Authorization',
                'Content-Type',
                'X-Requested-With',
                'Origin',
                'Accept',
            ],
            'Access-Control-Allow-Credentials' => true,
            'Access-Control-Max-Age' => 3600,
            'Access-Control-Expose-Headers' => ['Authorization', 'X-Pagination-Current-Page'],
        ];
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
