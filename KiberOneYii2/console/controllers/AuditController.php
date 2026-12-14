<?php

namespace console\controllers;

use backend\services\audit\AuditService;
use Yii;
use yii\console\Controller;

class AuditController extends Controller
{
    public function actionPurge(int $days = 180): int
    {
        if ($days < 30) {
            $this->stderr("Retention must be at least 30 days.\n");
            return self::EXIT_CODE_ERROR;
        }

        $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
        $deleted = [];

        foreach ([
            'audit_event' => 'occurred_at',
            'security_event' => 'occurred_at',
            'auth_email_challenge' => 'expires_at',
            'email_change_challenge' => 'expires_at',
            'password_reset_token' => 'expires_at',
            'rate_limit_bucket' => 'expires_at',
            'api_session' => 'expires_at',
            'outbox_event' => 'created_at',
        ] as $table => $column) {
            if (Yii::$app->db->getTableSchema('{{%' . $table . '}}', true) === null) {
                continue;
            }

            $deleted[$table] = (int)Yii::$app->db
                ->createCommand()
                ->delete('{{%' . $table . '}}', ['<', $column, $cutoff])
                ->execute();
        }

        (new AuditService())->record('audit.retention.purge', 'success', [
            'channel' => 'cli',
            'metadata' => [
                'days' => $days,
                'cutoff' => $cutoff,
                'deleted' => $deleted,
            ],
        ]);

        $this->stdout(json_encode(['success' => true, 'deleted' => $deleted], JSON_UNESCAPED_SLASHES) . "\n");
        return self::EXIT_CODE_NORMAL;
    }
}
