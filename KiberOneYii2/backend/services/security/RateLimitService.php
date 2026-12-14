<?php

namespace backend\services\security;

use app\models\RateLimitBucket;
use RuntimeException;
use Yii;

final class RateLimitService
{
    /**
     * @return array{allowed: bool, hits: int}
     */
    public function attempt(string $bucketName, string $scope, int $maxAttempts, int $windowSeconds): array
    {
        if ($maxAttempts < 1 || $windowSeconds < 1) {
            throw new RuntimeException('Некорректная настройка ограничения запросов.');
        }
        if (Yii::$app->db->getTableSchema('{{%rate_limit_bucket}}', true) === null) {
            throw new RuntimeException('Rate limit bucket table is not migrated.');
        }

        $now = time();
        $windowStart = (int)(floor($now / $windowSeconds) * $windowSeconds);
        $bucketKey = $this->bucketKey($bucketName, $scope, $windowStart);
        $dateNow = $this->formatTime($now);

        $bucket = RateLimitBucket::findOne($bucketKey);
        if (!$bucket instanceof RateLimitBucket) {
            $bucket = new RateLimitBucket();
            $bucket->bucket_key = $bucketKey;
            $bucket->bucket_name = $bucketName;
            $bucket->window_started_at = $this->formatTime($windowStart);
            $bucket->expires_at = $this->formatTime($windowStart + $windowSeconds);
            $bucket->hits = 1;
            $bucket->version = 1;
            $bucket->created_at = $dateNow;
            $bucket->updated_at = $dateNow;

            if ($bucket->save(false)) {
                return ['allowed' => true, 'hits' => 1];
            }

            $bucket = RateLimitBucket::findOne($bucketKey);
            if (!$bucket instanceof RateLimitBucket) {
                throw new RuntimeException('Не удалось создать bucket ограничения запросов.');
            }
        }

        if (strtotime((string)$bucket->expires_at) <= $now) {
            $bucket->window_started_at = $this->formatTime($windowStart);
            $bucket->expires_at = $this->formatTime($windowStart + $windowSeconds);
            $bucket->hits = 1;
            $bucket->version = (int)$bucket->version + 1;
            $bucket->updated_at = $dateNow;
            $saved = (bool)$bucket->save(false, ['window_started_at', 'expires_at', 'hits', 'version', 'updated_at']);

            return ['allowed' => $saved, 'hits' => 1];
        }

        if ((int)$bucket->hits >= $maxAttempts) {
            return ['allowed' => false, 'hits' => (int)$bucket->hits];
        }

        $bucket->hits = (int)$bucket->hits + 1;
        $bucket->version = (int)$bucket->version + 1;
        $bucket->updated_at = $dateNow;
        $saved = (bool)$bucket->save(false, ['hits', 'version', 'updated_at']);

        return ['allowed' => $saved, 'hits' => (int)$bucket->hits];
    }

    public function hit(string $bucketName, string $scope, int $maxAttempts, int $windowSeconds): bool
    {
        return $this->attempt($bucketName, $scope, $maxAttempts, $windowSeconds)['allowed'];
    }

    public function currentHits(string $bucketName, string $scope, int $windowSeconds): int
    {
        if ($windowSeconds < 1) {
            throw new RuntimeException('Некорректная настройка ограничения запросов.');
        }
        if (Yii::$app->db->getTableSchema('{{%rate_limit_bucket}}', true) === null) {
            throw new RuntimeException('Rate limit bucket table is not migrated.');
        }

        $now = time();
        $windowStart = (int)(floor($now / $windowSeconds) * $windowSeconds);
        $bucket = RateLimitBucket::findOne($this->bucketKey($bucketName, $scope, $windowStart));

        if (!$bucket instanceof RateLimitBucket || strtotime((string)$bucket->expires_at) <= $now) {
            return 0;
        }

        return (int)$bucket->hits;
    }

    public function reset(string $bucketName, string $scope, int $windowSeconds): int
    {
        if ($windowSeconds < 1) {
            throw new RuntimeException('Некорректная настройка ограничения запросов.');
        }
        if (Yii::$app->db->getTableSchema('{{%rate_limit_bucket}}', true) === null) {
            throw new RuntimeException('Rate limit bucket table is not migrated.');
        }

        $now = time();
        $windowStart = (int)(floor($now / $windowSeconds) * $windowSeconds);

        return RateLimitBucket::deleteAll(['bucket_key' => $this->bucketKey($bucketName, $scope, $windowStart)]);
    }

    private function formatTime(int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp);
    }

    private function bucketKey(string $bucketName, string $scope, int $windowStart): string
    {
        return hash('sha256', implode('|', [$bucketName, $scope, $windowStart]));
    }
}
