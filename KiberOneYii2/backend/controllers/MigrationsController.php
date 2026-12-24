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

        $search = mb_substr(trim((string)Yii::$app->request->get('search', '')), 0, 100);
        $statusFilter = (string)Yii::$app->request->get('status', '');
        if (!in_array($statusFilter, ['applied', 'pending'], true)) {
            $statusFilter = '';
        }

        $items = $this->filterItems($status['items'], $search, $statusFilter);

        $report = Yii::$app->session->get('migration_run_report');
        if ($report !== null) {
            Yii::$app->session->remove('migration_run_report');
        }

        return $this->render('index', [
            'items' => $items,
            'summary' => $summary,
            'schema' => $schema,
            'report' => $report,
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    /**
     * Фильтрация списка миграций по поиску (version/description) и статусу.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    private function filterItems(array $items, string $search, string $statusFilter): array
    {
        if ($search !== '') {
            $items = array_values(array_filter($items, static function (array $item) use ($search): bool {
                return mb_stripos((string)($item['version'] ?? ''), $search) !== false
                    || mb_stripos((string)($item['description'] ?? ''), $search) !== false;
            }));
        }

        if ($statusFilter !== '') {
            $items = array_values(array_filter($items, static function (array $item) use ($statusFilter): bool {
                return $statusFilter === 'applied' ? !empty($item['applied']) : empty($item['applied']);
            }));
        }

        return $items;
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
