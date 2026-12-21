<?php

namespace console\controllers;

use backend\services\maintenance\DatabaseMigrationService;
use Yii;

final class MigrateController extends \yii\console\controllers\MigrateController
{
    private const LOCKED_ACTIONS = ['up', 'down', 'redo', 'fresh', 'to', 'mark'];

    /** @var DatabaseMigrationService|null */
    private $lockService;

    /** @var array{type:string,name:string}|resource|null */
    private $lockHandle;

    /**
     * @param \yii\base\Action $action
     */
    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (in_array($action->id, self::LOCKED_ACTIONS, true)) {
            $service = new DatabaseMigrationService(Yii::$app->db);
            $lock = $service->acquireLock();
            if ($lock === null) {
                $this->stderr("Другие миграции уже выполняются. Попробуйте позже.\n");

                return false;
            }
            $this->lockService = $service;
            $this->lockHandle = $lock;
        }

        return true;
    }

    /**
     * @param string $id
     * @param array $params
     * @return mixed
     */
    public function runAction($id, $params = [])
    {
        try {
            return parent::runAction($id, $params);
        } finally {
            $this->releaseMigrationLock();
        }
    }

    private function releaseMigrationLock(): void
    {
        if ($this->lockService !== null && $this->lockHandle !== null) {
            $this->lockService->releaseLock($this->lockHandle);
        }
        $this->lockService = null;
        $this->lockHandle = null;
    }
}
