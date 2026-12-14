<?php

namespace backend\components\audit;

use Yii;

class MetricsTracker
{
    public static function increment(string $name, array $labels = [], float $value = 1.0): void
    {
        try {
            $labelsJson = json_encode($labels, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $db = Yii::$app->db;
            $table = '{{%kiberone_metrics}}';
            
            // Check driver for UPSERT syntax
            if ($db->driverName === 'sqlite') {
                $sql = "INSERT INTO {$table} (metric_name, labels_json, metric_value) 
                        VALUES (:name, :labels, :val) 
                        ON CONFLICT(metric_name, labels_json) DO UPDATE SET metric_value = metric_value + :val";
            } else {
                $sql = "INSERT INTO {$table} (metric_name, labels_json, metric_value) 
                        VALUES (:name, :labels, :val) 
                        ON DUPLICATE KEY UPDATE metric_value = metric_value + :val";
            }
            
            $db->createCommand($sql, [
                ':name' => $name,
                ':labels' => $labelsJson,
                ':val' => $value
            ])->execute();
        } catch (\Throwable $e) {
            Yii::error('Failed to increment metric ' . $name . ': ' . $e->getMessage(), __METHOD__);
        }
    }
    
    public static function getAll(): array
    {
        try {
            return (new \yii\db\Query())
                ->from('{{%kiberone_metrics}}')
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
