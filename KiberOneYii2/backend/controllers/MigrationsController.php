<?php

namespace backend\controllers;

use backend\services\maintenance\DatabaseMigrationService;
use backend\services\maintenance\SchemaCheckService;
use Yii;
use yii\filters\VerbFilter;

final class MigrationsController extends AdminWebController
{
    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'apply' => ['POST'],
                    'rollback' => ['POST'],
                ],
            ],
        ]);
    }

    /**
     * @return string
     */
    public function actionIndex()
    {
        $service = new DatabaseMigrationService();
        $status = $service->status();
        $summary = $service->summary($status);
        $schema = (new SchemaCheckService())->check();

        $report = Yii::$app->session->get('migration_run_report');
        if ($report !== null) {
            Yii::$app->session->remove('migration_run_report');
        }

        return $this->render('index', [
            'items' => $status['items'],
            'summary' => $summary,
            'schema' => $schema,
            'report' => $report,
        ]);
    }

    /**
     * @return \yii\web\Response
     */
    public function actionApply()
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $report = (new DatabaseMigrationService())->applyPending();
        Yii::$app->session->set('migration_run_report', $report);

        if (!empty($report['success'])) {
            Yii::$app->session->setFlash('success', (string)($report['message'] ?? 'Миграции применены.'));
        } else {
            Yii::$app->session->setFlash('error', (string)($report['message'] ?? 'Не удалось применить миграции.'));
        }

        return $this->redirect(['/migrations']);
    }

    /**
     * @return \yii\web\Response
     */
    public function actionRollback()
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $report = (new DatabaseMigrationService())->rollbackLast();
        Yii::$app->session->set('migration_run_report', $report);

        if (!empty($report['success'])) {
            Yii::$app->session->setFlash('success', (string)($report['message'] ?? 'Миграция откатена.'));
        } else {
            Yii::$app->session->setFlash('error', (string)($report['message'] ?? 'Не удалось откатить миграцию.'));
        }

        return $this->redirect(['/migrations']);
    }
}
