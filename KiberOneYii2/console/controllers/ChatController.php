<?php

namespace console\controllers;

use backend\services\chat\ChatParticipantService;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

class ChatController extends Controller
{
    public bool $dryRun = true;
    public int $limit = 500;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['dryRun', 'limit']);
    }

    public function actionReconcileParticipants(): int
    {
        $this->configureBackendModelAlias();
        $this->stdout(json_encode((new ChatParticipantService())->reconcile(), JSON_UNESCAPED_SLASHES) . "\n");

        return ExitCode::OK;
    }

    public function actionBackfillParticipants(): int
    {
        $this->configureBackendModelAlias();
        $this->stdout(json_encode((new ChatParticipantService())->backfillFromLegacy($this->limit, $this->dryRun), JSON_UNESCAPED_SLASHES) . "\n");

        return ExitCode::OK;
    }

    private function configureBackendModelAlias(): void
    {
        Yii::setAlias('@app', Yii::getAlias('@backend'));
    }
}
