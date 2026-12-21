<?php

namespace backend\controllers\api\v1\staff;

use app\models\AdminNotifications;
use app\models\Admins;
use Yii;
use yii\db\ActiveQuery;

class NotificationsController extends BaseStaffApiController
{
    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'read' => ['POST', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $actor = $this->getActor();
        $notifications = $this->visibleQuery($actor)
            ->orderBy(['id' => SORT_DESC])
            ->limit(50)
            ->all();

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

        return $this->success([
            'notifications' => $data,
            'unreadCount' => $this->unreadCount($actor),
        ]);
    }

    public function actionRead(): array
    {
        $actor = $this->getActor();
        $id = (int)Yii::$app->request->post('id', 0);

        if ($id > 0) {
            $notification = $this->visibleQuery($actor)->andWhere(['id' => $id])->one();
            if (!$notification instanceof AdminNotifications) {
                return $this->fail('not_found', 'Уведомление не найдено.', 404);
            }

            if (!(int)$notification->is_read) {
                $notification->is_read = 1;
                if ($notification->hasAttribute('read_at')) {
                    $notification->read_at = date('Y-m-d H:i:s');
                }
                $notification->save(false, ['is_read', 'read_at']);
            }

            return $this->success(['unreadCount' => $this->unreadCount($actor)]);
        }

        $attributes = ['is_read' => 1];
        if (Yii::$app->db->getTableSchema(AdminNotifications::tableName(), true)?->getColumn('read_at') !== null) {
            $attributes['read_at'] = date('Y-m-d H:i:s');
        }
        $condition = ['and', $this->visibleCondition($actor), ['is_read' => 0]];
        AdminNotifications::updateAll($attributes, $condition);

        return $this->success(['unreadCount' => 0]);
    }

    private function visibleQuery(Admins $actor): ActiveQuery
    {
        return AdminNotifications::find()->where($this->visibleCondition($actor));
    }

    private function visibleCondition(Admins $actor): array
    {
        $actorId = (int)$actor->id;
        if ($actor->isAdmin()) {
            return [
                'or',
                ['recipient_type' => null],
                [
                    'and',
                    ['recipient_type' => AdminNotifications::RECIPIENT_ADMIN],
                    ['or', ['recipient_id' => null], ['recipient_id' => $actorId]],
                ],
                ['recipient_type' => AdminNotifications::RECIPIENT_SYSTEM],
            ];
        }

        return [
            'or',
            ['recipient_type' => AdminNotifications::RECIPIENT_SYSTEM],
            [
                'and',
                ['recipient_type' => AdminNotifications::RECIPIENT_STAFF],
                ['or', ['recipient_id' => null], ['recipient_id' => $actorId]],
            ],
        ];
    }

    private function unreadCount(Admins $actor): int
    {
        return (int)$this->visibleQuery($actor)->andWhere(['is_read' => 0])->count();
    }
}
