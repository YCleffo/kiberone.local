<?php

namespace backend\controllers\api\v1;

use Yii;
use backend\components\audit\MetricsTracker;
use yii\web\Response;

class MetricsController extends BaseApiController
{
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['contentNegotiator']['formats'] = [
            'text/plain' => Response::FORMAT_RAW,
        ];
        return $behaviors;
    }

    public function verbs()
    {
        return [
            'index' => ['GET', 'OPTIONS'],
        ];
    }

    protected function publicActions(): array
    {
        return ['index'];
    }

    public function actionIndex()
    {
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
        
        $metrics = MetricsTracker::getAll();
        $lines = [];
        
        // Group by metric name
        $grouped = [];
        foreach ($metrics as $m) {
            $grouped[$m['metric_name']][] = $m;
        }
        
        foreach ($grouped as $name => $items) {
            $lines[] = "# HELP {$name} Metric collected from Yii2 backend";
            $lines[] = "# TYPE {$name} gauge";
            foreach ($items as $item) {
                $labels = json_decode($item['labels_json'], true) ?: [];
                $labelPairs = [];
                foreach ($labels as $k => $v) {
                    $labelPairs[] = sprintf('%s="%s"', $k, addslashes((string)$v));
                }
                $labelStr = $labelPairs ? '{' . implode(',', $labelPairs) . '}' : '';
                $lines[] = sprintf('%s%s %f', $name, $labelStr, $item['metric_value']);
            }
        }
        
        return implode("\n", $lines) . "\n";
    }
}
