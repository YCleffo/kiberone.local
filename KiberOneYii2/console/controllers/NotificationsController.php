<?php

namespace console\controllers;

use backend\services\notifications\HomeworkNotificationService;
use yii\console\Controller;
use yii\console\ExitCode;

final class NotificationsController extends Controller
{
    public $hours = 24;

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['hours']);
    }

    public function actionHomeworkDeadlines(): int
    {
        $hours = max(1, (int)$this->hours);
        $summary = (new HomeworkNotificationService())->sendDeadlineReminders($hours);
        $command = 'php yii notifications/homework-deadlines --hours=' . $hours;
        $summary['command'] = $command;
        $summary['cron'] = '*/15 * * * * ' . $command;

        $this->stdout(json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);

        return ExitCode::OK;
    }
}
