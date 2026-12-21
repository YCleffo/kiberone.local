<?php

namespace console\controllers;

use backend\services\media\MediaAssetBackfillService;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

class MediaController extends Controller
{
    public bool $dryRun = true;
    public int $limit = 100;

    /**
     * @param string $actionID
     */
    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['dryRun', 'limit']);
    }

    public function actionBackfillAssets(): int
    {
        $this->configureBackendModelAlias();
        $result = (new MediaAssetBackfillService())->backfill($this->limit, $this->dryRun);
        $this->stdout(json_encode($result, JSON_UNESCAPED_SLASHES) . "\n");

        return ExitCode::OK;
    }

    public function actionReconcile(): int
    {
        $this->configureBackendModelAlias();
        $result = (new MediaAssetBackfillService())->reconcile();
        $this->stdout(json_encode($result, JSON_UNESCAPED_SLASHES) . "\n");

        return ExitCode::OK;
    }

    private function configureBackendModelAlias(): void
    {
        Yii::setAlias('@app', Yii::getAlias('@backend'));
    }
}
