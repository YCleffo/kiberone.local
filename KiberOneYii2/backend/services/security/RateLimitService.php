<?php

namespace backend\services\security;

use app\models\RateLimitBucket;
use backend\components\LockedQuery;
use RuntimeException;
use Yii;
use yii\db\Expression;
use yii\db\Query;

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

        $db = Yii::$app->db;
        return $db->transaction(function () use ($db, $bucketKey, $bucketName, $windowStart, $windowSeconds, $dateNow, $maxAttempts): array {
            // The window is part of the unique key. Create it without changing an existing counter.
            $db->createCommand()->upsert(RateLimitBucket::tableName(), [
                'bucket_key' => $bucketKey,
                'bucket_name' => $bucketName,
                'window_started_at' => $this->formatTime($windowStart),
                'expires_at' => $this->formatTime($windowStart + $windowSeconds),
                'hits' => 0,
                'version' => 0,
                'created_at' => $dateNow,
                'updated_at' => $dateNow,
            ], false)->execute();

            // The increment and test happen in a single statement under the row lock.
            $changed = $db->createCommand()->update(RateLimitBucket::tableName(), [
                'hits' => new Expression('[[hits]] + 1'),
                'version' => new Expression('[[version]] + 1'),
                'updated_at' => $dateNow,
            ], ['and', ['bucket_key' => $bucketKey], ['<', 'hits', $maxAttempts]])->execute();

            $rows = LockedQuery::all((new Query())->select('hits')->from(RateLimitBucket::tableName())->where(['bucket_key' => $bucketKey]), $db);
            if ($rows === []) {
                throw new RuntimeException('Rate limit bucket missing after upsert.');
            }

            return ['allowed' => $changed === 1, 'hits' => (int)$rows[0]['hits']];
        });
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
