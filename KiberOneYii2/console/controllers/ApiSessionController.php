<?php

namespace console\controllers;

use app\models\ApiSession;
use yii\console\Controller;
use yii\console\ExitCode;

class ApiSessionController extends Controller
{
    public function actionPrune(int $revokedDays = 30): int
    {
        $now = date('Y-m-d H:i:s');
        $revokedBefore = date('Y-m-d H:i:s', strtotime('-' . max(0, $revokedDays) . ' days'));

        $expired = ApiSession::deleteAll(['<', 'expires_at', $now]);
        $revoked = ApiSession::deleteAll([
            'and',
            ['not', ['revoked_at' => null]],
            ['<', 'revoked_at', $revokedBefore],
        ]);

        $this->stdout("Pruned expired sessions: {$expired}\n");
        $this->stdout("Pruned revoked sessions: {$revoked}\n");

        return ExitCode::OK;
    }
}
