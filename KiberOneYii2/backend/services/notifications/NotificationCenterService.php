<?php

namespace backend\services\notifications;

use backend\components\ApiDateTime;
use app\models\AdminNotifications;
use app\models\Admins;
use backend\components\auth\AuthContext;
use backend\components\auth\PrincipalResolver;
use Yii;
use yii\db\ActiveQuery;

final class NotificationCenterService
{
    public function index(AuthContext $context, int $limit = 50): array
    {
        $limit = max(1, min(50, $limit));
        $notifications = $this->visibleQuery($context)
            ->orderBy(['id' => SORT_DESC])
            ->limit($limit)
            ->all();

        $data = [];
        foreach ($notifications as $notification) {
            $data[] = $this->serialize($notification);
        }

        return [
            'notifications' => $data,
            'unreadCount' => $this->unreadCount($context),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function markRead(AuthContext $context, int $id = 0, bool $all = false): array
    {
        if (!$all && $id > 0) {
            $notification = $this->visibleQuery($context)
                ->andWhere(['id' => $id])
                ->one();

            if (!$notification instanceof AdminNotifications) {
                return [
                    'success' => false,
                    'code' => 'not_found',
                    'message' => 'Уведомление не найдено.',
                    'status' => 404,
                ];
            }

            if (!(int)$notification->is_read) {
                $notification->is_read = 1;
                $columns = ['is_read'];
                if ($notification->hasAttribute('read_at')) {
                    $notification->read_at = date('Y-m-d H:i:s');
                    $columns[] = 'read_at';
                }
                $notification->save(false, $columns);
            }

            return [
                'success' => true,
                'unreadCount' => $this->unreadCount($context),
            ];
        }

        $attributes = ['is_read' => 1];
        $schema = Yii::$app->db->getTableSchema(AdminNotifications::tableName(), true);
        if ($schema !== null && $schema->getColumn('read_at') !== null) {
            $attributes['read_at'] = date('Y-m-d H:i:s');
        }

        AdminNotifications::updateAll($attributes, [
            'and',
            $this->visibleCondition($context),
            ['is_read' => 0],
        ]);

        return [
            'success' => true,
            'unreadCount' => $this->unreadCount($context),
        ];
    }

    public function unreadCount(AuthContext $context): int
    {
        return (int)$this->visibleQuery($context)->andWhere(['is_read' => 0])->count();
    }

    private function visibleQuery(AuthContext $context): ActiveQuery
    {
        return AdminNotifications::find()->where($this->visibleCondition($context));
    }

    /**
     * @return array<int|string,mixed>
     */
    public function visibleCondition(AuthContext $context): array
    {
        $actorId = (int)$context->actorId;

        if ($context->actorType === PrincipalResolver::ACTOR_STAFF) {
            $actor = $context->actor;
            $isAdmin = $actor instanceof Admins
                ? $actor->isAdmin()
                : in_array('admin', $context->roles, true)
                    || in_array('superadmin', $context->roles, true);

            if ($isAdmin) {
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

        if ($context->actorType === PrincipalResolver::ACTOR_STUDENT) {
            return [
                'and',
                ['recipient_type' => AdminNotifications::RECIPIENT_STUDENT],
                ['recipient_id' => $actorId],
            ];
        }

        if ($context->actorType === PrincipalResolver::ACTOR_PARENT) {
            return [
                'and',
                ['recipient_type' => AdminNotifications::RECIPIENT_PARENT],
                ['recipient_id' => $actorId],
            ];
        }

        return ['id' => 0];
    }

    private function serialize(AdminNotifications $notification): array
    {
        return [
            'id' => (int)$notification->id,
            'type' => $notification->type,
            'payload' => $notification->getPayloadData(),
            'recipient_type' => $notification->recipient_type,
            'recipient_id' => $notification->recipient_id ? (int)$notification->recipient_id : null,
            'is_read' => (int)$notification->is_read,
            'read_at' => ApiDateTime::iso($notification->read_at),
            'created_at' => ApiDateTime::iso($notification->created_at),
        ];
    }
}
