<?php

namespace backend\services\audit;

use backend\components\audit\AuditContext;
use backend\components\audit\AuditRedactor;
use backend\components\LockedQuery;
use DateTimeImmutable;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\Request;

/** Publishes committed mutation events into the existing audit inbox. */
final class MutationOutbox
{
    private const TABLE = '{{%outbox_event}}';

    public function enqueue(string $event, string $actorType, int $actorId, string $subjectType, string $subjectId, array $metadata = []): int
    {
        if (Yii::$app->db->getTransaction() === null) {
            throw new RuntimeException('Outbox events must be written within the domain transaction.');
        }
        $context = AuditContext::fromApp();
        $request = Yii::$app->has('request') && Yii::$app->request instanceof Request ? Yii::$app->request : null;
        $payload = [
            'request_id' => $context->requestId, 'channel' => $context->channel,
            'session_id' => $context->sessionId, 'route' => $context->route, 'method' => $context->method,
            'ip_hash' => AuditRedactor::hmac($request?->userIP),
            'user_agent_hash' => AuditRedactor::hmac($request?->userAgent),
            'metadata' => (new AuditRedactor())->redact($metadata),
        ];
        Yii::$app->db->createCommand()->insert(self::TABLE, [
            'event_type' => $event, 'actor_type' => $actorType, 'actor_id' => $actorId,
            'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'event_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s.u'),
            'available_at' => date('Y-m-d H:i:s'),
        ])->execute();
        return (int)Yii::$app->db->getLastInsertID();
    }

    public function deliver(int $eventId): bool
    {
        try {
            return Yii::$app->db->transaction(function () use ($eventId): bool {
                $rows = LockedQuery::all((new Query())->from(self::TABLE)->where(['id' => $eventId]), Yii::$app->db);
                $event = $rows[0] ?? null;
                if (!$event || $event['delivered_at'] !== null) return true;
                $payload = json_decode($event['event_json'], true, 32, JSON_THROW_ON_ERROR);
                $sessionId = $payload['session_id'];
                if ($sessionId !== null && !(new Query())->from('{{%api_session}}')->where(['id' => $sessionId])->exists()) {
                    $sessionId = null;
                }
                $context = new AuditContext($payload['channel'], $payload['request_id'], $event['actor_type'],
                    (int)$event['actor_id'], $sessionId, $payload['route'], $payload['method']);
                (new AuditService())->record($event['event_type'], 'success', [
                    'required' => true, 'context' => $context, 'occurred_at' => $event['created_at'],
                    'subject_type' => $event['subject_type'], 'subject_id' => $event['subject_id'],
                    'metadata' => $payload['metadata'], 'ip_hash' => $payload['ip_hash'], 'user_agent_hash' => $payload['user_agent_hash'],
                ]);
                Yii::$app->db->createCommand()->update(self::TABLE, ['delivered_at' => date('Y-m-d H:i:s')], ['id' => $eventId])->execute();
                return true;
            });
        } catch (Throwable $exception) {
            // A failed consumer never undoes or reports failure for a committed domain operation.
            Yii::warning(['event' => 'outbox.delivery_failed', 'id' => $eventId, 'exception' => get_class($exception)], __METHOD__);
            try {
                Yii::$app->db->createCommand()->update(self::TABLE, [
                    'attempts' => new Expression('[[attempts]] + 1'),
                    'available_at' => date('Y-m-d H:i:s', time() + 60),
                ], ['id' => $eventId, 'delivered_at' => null])->execute();
            } catch (Throwable) {
                // The next maintenance pass can retry even if this bookkeeping write failed.
            }
            return false;
        }
    }

    /** Deliver the new event and periodically catch up while the application receives requests. */
    public function publish(int $eventId): bool
    {
        $delivered = $this->deliver($eventId);
        try {
            if ($delivered && Yii::$app->has('cache') && Yii::$app->cache->add('mutation-outbox-retry', true, 15)) {
                $this->drain(25);
            }
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'outbox.retry_failed', 'exception' => get_class($exception)], __METHOD__);
        }
        return $delivered;
    }

    public function drain(int $limit = 100): array
    {
        $ids = (new Query())->select('id')->from(self::TABLE)->where(['delivered_at' => null])
            ->andWhere(['<=', 'available_at', date('Y-m-d H:i:s')])->orderBy(['id' => SORT_ASC])->limit(max(1, min(1000, $limit)))->column();
        $delivered = 0;
        foreach ($ids as $id) {
            if ($this->deliver((int)$id)) $delivered++;
        }
        return ['delivered' => $delivered, 'failed' => count($ids) - $delivered,
            'pending' => (int)(new Query())->from(self::TABLE)->where(['delivered_at' => null])->count()];
    }
}
