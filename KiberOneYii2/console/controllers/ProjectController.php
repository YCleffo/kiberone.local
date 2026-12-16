<?php

namespace console\controllers;

use backend\services\maintenance\SchemaCheckService;
use yii\console\Controller;
use yii\console\ExitCode;

final class ProjectController extends Controller
{
    public function actionSchemaCheck(): int
    {
        $result = (new SchemaCheckService())->check();
        if ($result['ok']) {
            $this->stdout("OK\n");
            return ExitCode::OK;
        }

        foreach ($result['errors'] as $error) {
            $this->stderr($error . PHP_EOL);
        }

        return ExitCode::UNSPECIFIED_ERROR;
    }
}
