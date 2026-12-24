<?php

namespace backend\services\audit;

use app\models\AuditEvent;
use backend\components\audit\AuditContext;
use backend\components\audit\AuditRedactor;
use DateTimeImmutable;
use RuntimeException;
use Throwable;
use Yii;
use yii\web\Request;

final class AuditService
{
    private AuditRedactor $redactor;

    public function __construct(?AuditRedactor $redactor = null)
    {
        $this->redactor = $redactor ?: new AuditRedactor();
    }

    public function record(string $action, string $result, array $options = []): bool
    {
        $required = (bool)($options['required'] ?? false);
        $context = $options['context'] ?? AuditContext::fromApp($options['channel'] ?? null);
        if (!$this->tableExists('audit_event')) {
            Yii::warning(['event' => 'audit_table_missing', 'action' => $action, 'request_id' => $context->requestId], __METHOD__);
            if ($required) {
                throw new RuntimeException('Таблица событий аудита не обновлена миграциями.');
            }
            return false;
        }

        $now = $this->now();
        $request = Yii::$app->has('request') && Yii::$app->request instanceof Request ? Yii::$app->request : null;

        try {
            $event = new AuditEvent();
            $event->request_id = $context->requestId;
            $event->occurred_at = $options['occurred_at'] ?? $now;
            $event->channel = $context->channel;
            $event->actor_type = $options['actor_type'] ?? $context->actorType;
            $event->actor_id = $options['actor_id'] ?? $context->actorId;
            $event->subject_type = $options['subject_type'] ?? null;
            $event->subject_id = isset($options['subject_id']) ? (string)$options['subject_id'] : null;
            $event->action = $action;
            $event->summary = !empty($options['summary'])
                ? mb_substr((string)$options['summary'], 0, 255)
                : $this->generateDefaultSummary($action, $options);
            $event->result = $result;
            $event->http_method = $context->method;
            $event->route = $context->route;
            $event->session_id = $context->sessionId;
            $event->ip_hash = array_key_exists('ip_hash', $options) ? $options['ip_hash'] : AuditRedactor::hmac($request ? $request->userIP : null);
            $event->user_agent_hash = array_key_exists('user_agent_hash', $options) ? $options['user_agent_hash'] : AuditRedactor::hmac($request ? $request->userAgent : null);
            $event->changes_json = $this->redactor->encode($options['changes'] ?? null);
            $event->metadata_json = $this->redactor->encode($options['metadata'] ?? null);
            $event->created_at = $now;

            $saved = (bool)$event->save(false);
            if (!$saved) {
                Yii::warning(['event' => 'audit_write_failed', 'action' => $action, 'request_id' => $context->requestId], __METHOD__);
                if ($required) {
                    throw new RuntimeException('Не удалось записать событие аудита.');
                }
            }

            return $saved;
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'audit_write_failed', 'action' => $action, 'request_id' => $context->requestId], __METHOD__);
            if ($required) {
                throw new RuntimeException('Не удалось записать событие аудита.', 0, $exception);
            }
            return false;
        }
    }

    public function actionFromRoute(?string $route): string
    {
        $route = trim((string)$route, '/');
        if ($route === '') {
            return 'request.unknown';
        }

        return str_replace('/', '.', $route);
    }

    private function tableExists(string $table): bool
    {
        return Yii::$app->db->getTableSchema('{{%' . $table . '}}') !== null;
    }

    private function generateDefaultSummary(string $action, array $options): string
    {
        $actionMap = [
            'attendance.save' => 'Сохранение посещаемости',
            'attendance.saveRestorative' => 'Сохранение отработки',
            'trainer_note.create' => 'Создание заметки тьютора',
            'trainer_note.update' => 'Изменение заметки тьютора',
            'trainer_note.delete' => 'Удаление заметки тьютора',
            'task.create' => 'Создание задачи',
            'task.update' => 'Изменение задачи',
            'task.delete' => 'Удаление задачи',
            'group.create' => 'Создание группы',
            'group.update' => 'Изменение группы',
            'group.delete' => 'Удаление группы',
            'group.assign_students' => 'Назначение учеников в группу',
            'student.create' => 'Добавление ученика',
            'student.update' => 'Редактирование ученика',
            'student.delete' => 'Удаление ученика',
            'module.create' => 'Создание модуля',
            'module.update' => 'Изменение модуля',
            'module.delete' => 'Удаление модуля',
            'auth.login.success' => 'Успешный вход в систему',
            'auth.logout' => 'Выход из системы',
            'auth.logout_all' => 'Завершение всех сессий',
            'auth.password.change' => 'Смена пароля',
            'settings.patch' => 'Изменение настроек',
        ];

        if (isset($actionMap[$action])) {
            return $actionMap[$action];
        }

        if (str_ends_with($action, '.create')) {
            $entity = substr($action, 0, -7);
            return 'Создание объекта: ' . $entity;
        }

        if (str_ends_with($action, '.update')) {
            $entity = substr($action, 0, -7);
            return 'Изменение объекта: ' . $entity;
        }

        if (str_ends_with($action, '.delete')) {
            $entity = substr($action, 0, -7);
            return 'Удаление объекта: ' . $entity;
        }

        return $action;
    }

    private function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s.u');
    }
}
