<?php

namespace backend\controllers\api\v1\staff;

use app\models\AdminNotifications;
use app\models\Admins;
use backend\services\audit\AuditService;
use Yii;
use yii\db\Expression;

class NotificationsController extends BaseStaffApiController
{
    public function verbs()
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'read' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $actor = $this->getActor();
        $query = AdminNotifications::find();

        if (!$actor->isAdmin()) {
            $query->andWhere(['recipient_type' => [AdminNotifications::RECIPIENT_STAFF, AdminNotifications::RECIPIENT_SYSTEM]]);
        }

        $notifications = $query->orderBy(['id' => SORT_DESC])->limit(50)->all();

        $data = [];
        foreach ($notifications as $notification) {
            $data[] = [
                'id' => (int)$notification->id,
                'type' => $notification->type,
                'payload' => $notification->getPayloadData(),
                'recipient_type' => $notification->recipient_type,
                'recipient_id' => $notification->recipient_id ? (int)$notification->recipient_id : null,
                'is_read' => (int)$notification->is_read,
                'read_at' => $notification->read_at,
                'created_at' => $notification->created_at,
            ];
        }

        return [
            'success' => true,
            'data' => $data,
            'unreadCount' => $this->getUnreadCount($actor)
        ];
    }

    public function actionRead(): array
    {
        $actor = $this->getActor();
        $id = (int)Yii::$app->request->post('id', 0);

        $attributes = ['is_read' => 1];
        $schema = Yii::$app->db->getTableSchema(AdminNotifications::tableName(), true);
        if ($schema !== null && $schema->getColumn('read_at') !== null) {
            $attributes['read_at'] = new Expression('NOW(6)');
        }

        if ($id > 0) {
            $notification = AdminNotifications::findOne($id);
            if (!$notification) {
                return $this->fail('not_found', 'Уведомление не найдено.', 404);
            }

            if (!$actor->isAdmin() && $notification->recipient_type === AdminNotifications::RECIPIENT_ADMIN) {
                return $this->fail('forbidden', 'Только администраторы могут прочитать это уведомление.', 403);
            }

            $notification->is_read = 1;
            if ($notification->hasAttribute('read_at')) {
                $notification->read_at = date('Y-m-d H:i:s');
            }
            if ($notification->save(false)) {
                (new AuditService())->record('notification.read', 'success', [
                    'subject_type' => 'admin_notifications',
                    'metadata' => ['id' => $id],
                ]);
                return [
                    'success' => true,
                    'unreadCount' => $this->getUnreadCount($actor)
                ];
            }
            return $this->fail('save_failed', 'Не удалось обновить уведомление.', 500);
        } else {
            $cond = ['is_read' => 0];
            if (!$actor->isAdmin()) {
                $cond['recipient_type'] = [AdminNotifications::RECIPIENT_STAFF, AdminNotifications::RECIPIENT_SYSTEM];
            }

            $marked = (int)AdminNotifications::updateAll($attributes, $cond);
            if ($marked > 0) {
                (new AuditService())->record('notification.read', 'success', [
                    'subject_type' => 'admin_notifications',
                    'metadata' => ['count' => $marked],
                ]);
            }
            return [
                'success' => true,
                'unreadCount' => 0
            ];
        }
    }

    private function getUnreadCount(Admins $actor): int
    {
        $query = AdminNotifications::find()->where(['is_read' => 0]);
        if (!$actor->isAdmin()) {
            $query->andWhere(['recipient_type' => [AdminNotifications::RECIPIENT_STAFF, AdminNotifications::RECIPIENT_SYSTEM]]);
        }
        return (int)$query->count();
    }
}
