<?php

namespace backend\services\audit;

use app\models\SecurityEvent;
use backend\components\audit\AuditContext;
use backend\components\audit\AuditRedactor;
use DateTimeImmutable;
use RuntimeException;
use Throwable;
use Yii;
use yii\web\Request;

final class SecurityEventService
{
    private AuditRedactor $redactor;

    public function __construct(?AuditRedactor $redactor = null)
    {
        $this->redactor = $redactor ?: new AuditRedactor();
    }

    public function record(string $eventType, string $result, array $metadata = [], ?string $identifier = null, bool $required = false): bool
    {
        $context = AuditContext::fromApp();
        if (Yii::$app->db->getTableSchema('{{%security_event}}', true) === null) {
            Yii::warning(['event' => 'security_event_table_missing', 'event_type' => $eventType, 'request_id' => $context->requestId], __METHOD__);
            if ($required) {
                throw new RuntimeException('Security event table is not migrated.');
            }
            return false;
        }

        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s.u');
        $request = Yii::$app->has('request') && Yii::$app->request instanceof Request ? Yii::$app->request : null;

        try {
            $event = new SecurityEvent();
            $event->request_id = $context->requestId;
            $event->occurred_at = $now;
            $event->event_type = $eventType;
            $event->result = $result;
            $event->actor_type = $context->actorType;
            $event->actor_id = $context->actorId;
            $event->identifier_hash = AuditRedactor::hmac($identifier);
            $event->ip_hash = AuditRedactor::hmac($request ? $request->userIP : null);
            $event->user_agent_hash = AuditRedactor::hmac($request ? $request->userAgent : null);
            $event->route = $context->route;
            $event->metadata_json = $this->redactor->encode($metadata);
            $event->created_at = $now;

            $saved = (bool)$event->save(false);
            if (!$saved) {
                Yii::warning(['event' => 'security_event_write_failed', 'event_type' => $eventType, 'request_id' => $context->requestId], __METHOD__);
                if ($required) {
                    throw new RuntimeException('Не удалось записать событие безопасности.');
                }
            }

            return $saved;
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'security_event_write_failed', 'event_type' => $eventType, 'request_id' => $context->requestId], __METHOD__);
            if ($required) {
                throw new RuntimeException('Не удалось записать событие безопасности.', 0, $exception);
            }
            return false;
        }
    }
}
