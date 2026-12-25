<?php

namespace backend\services\cps;

use backend\components\LockedQuery;
use backend\services\audit\MutationInbox;
use backend\services\audit\MutationOutbox;
use Yii;
use yii\db\Query;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;

/**
 * Результаты CPS-теста: история, идемпотентное сохранение, удаление и очистка.
 * Контроллер отвечает только за verbs и envelope-adapter (success/fail).
 */
final class CpsResultService
{
    private const TABLE = '{{%cps_results}}';
    private const SAVE_OPERATION = 'cps.result.save';
    private const TIME_TARGETS = [1, 5, 10, 15, 20, 30, 45, 60];
    private const CLICK_TARGETS = [10, 25, 50, 100, 200];

    /**
     * @param array<string,int> $owner ['student_id'=>int] либо ['admin_id'=>int]
     * @return array<string,mixed>
     */
    public function history(array $owner): array
    {
        $records = (new Query())->from(self::TABLE)->where($owner)
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->limit(100)->all();

        // Лучший результат выбирается одной строкой на связку режим+цель,
        // чтобы рекорд не собирался из метрик разных попыток.
        $scan = (new Query())->from(self::TABLE)->where($owner)
            ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC])->limit(500)->all();
        $best = [];
        $bestCps = [];
        foreach ($scan as $row) {
            $key = $row['mode'] . ':' . (int)$row['target'];
            $cps = (int)$row['clicks'] * 1000 / max(1, (int)$row['elapsed_ms']);
            if (!isset($best[$key]) || $cps > $bestCps[$key]) {
                $best[$key] = $row;
                $bestCps[$key] = $cps;
            }
        }

        return [
            'success' => true,
            'records' => array_map(fn (array $row): array => $this->serialize($row), $records),
            'best' => array_map(fn (array $row): array => $this->serialize($row), array_values($best)),
        ];
    }

    /**
     * @param array<string,int> $owner
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    public function save(array $owner, array $body): array
    {
        $attempt = $body['attempt_id'] ?? '';
        $mode = $body['mode'] ?? '';
        $target = filter_var($body['target'] ?? null, FILTER_VALIDATE_INT);
        $clicks = filter_var($body['clicks'] ?? null, FILTER_VALIDATE_INT);
        $elapsed = filter_var($body['elapsed_ms'] ?? null, FILTER_VALIDATE_INT);

        $validTime = $mode === 'time'
            && in_array($target, self::TIME_TARGETS, true)
            && $elapsed === $target * 1000
            && $clicks > 0 && $clicks <= $target * 100;
        $validClicks = $mode === 'clicks'
            && in_array($target, self::CLICK_TARGETS, true)
            && $clicks === $target
            && $elapsed > 0 && $elapsed <= 86400000;

        if (!is_string($attempt) || !preg_match('/^[a-f0-9]{32}$/D', $attempt) || (!$validTime && !$validClicks)) {
            return [
                'success' => false,
                'code' => 'validation_error',
                'message' => 'Некорректный результат теста.',
                'status' => 422,
            ];
        }

        $values = [
            'attempt_id' => $attempt,
            'mode' => $mode,
            'target' => $target,
            'clicks' => $clicks,
            'elapsed_ms' => $elapsed,
        ];
        $inbox = new MutationInbox();
        $outbox = new MutationOutbox();
        $type = isset($owner['student_id']) ? 'student' : 'staff';
        $actorId = (int)reset($owner);
        $eventId = null;
        try {
            $result = Yii::$app->db->transaction(function () use ($owner, $values, $attempt, $inbox, $outbox, $type, $actorId, &$eventId): array {
                $this->lockOwner($owner);
                $hash = $this->attemptHash($values);
                $receipt = $inbox->replay($type, $actorId, self::SAVE_OPERATION, $attempt, $hash);
                $recordQuery = (new Query())->from(self::TABLE)->where($owner)->andWhere(['attempt_id' => $attempt]);
                $record = $recordQuery->one();

                if ($receipt !== null && (!$record || (int)$receipt['id'] !== (int)$record['id'])) {
                    throw new ConflictHttpException('Результат этой попытки уже зарегистрирован.');
                }

                $created = false;
                if (!$record) {
                    Yii::$app->db->createCommand()->upsert(self::TABLE, array_merge($owner, $values, [
                        'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone(Yii::$app->timeZone)))->format('Y-m-d H:i:s'),
                    ]), false)->execute();
                    $record = $recordQuery->one();
                    // Query::one() возвращает null, а не false: сравнение только с null.
                    $created = $record !== null;
                }
                if (!$record || $this->attemptHash($record) !== $hash) {
                    throw new ConflictHttpException('Результат этой попытки уже зарегистрирован.');
                }
                if ($receipt === null) {
                    $inbox->complete($type, $actorId, self::SAVE_OPERATION, $attempt, $hash, ['id' => (int)$record['id']]);
                }
                if ($created) {
                    $eventId = $outbox->enqueue(self::SAVE_OPERATION, $type, $actorId, 'cps_result', (string)$record['id']);
                }

                return ['success' => true, 'record' => $this->serialize($record)] + $this->history($owner);
            });
        } catch (ConflictHttpException) {
            return [
                'success' => false,
                'code' => 'conflict',
                'message' => 'Результат этой попытки уже зарегистрирован.',
                'status' => 409,
            ];
        }
        if ($eventId !== null) {
            $outbox->publish($eventId);
        }

        return $result;
    }

    /**
     * @param array<string,int> $owner
     * @return array<string,mixed>
     */
    public function delete(array $owner, int $id): array
    {
        return $this->deleteResults($owner, $id);
    }

    /**
     * @param array<string,int> $owner
     * @return array<string,mixed>
     */
    public function clear(array $owner): array
    {
        return $this->deleteResults($owner);
    }

    /**
     * @param array<string,int> $owner
     * @return array<string,mixed>
     */
    private function deleteResults(array $owner, ?int $id = null): array
    {
        return Yii::$app->db->transaction(function () use ($owner, $id): array {
            $this->lockOwner($owner);
            $condition = $id === null ? $owner : $owner + ['id' => $id];
            $inbox = new MutationInbox();
            $type = isset($owner['student_id']) ? 'student' : 'staff';
            $actorId = (int)reset($owner);
            // Existing rows created before inbox support also need a receipt before removal.
            foreach ((new Query())->from(self::TABLE)->where($condition)->each() as $record) {
                $hash = $this->attemptHash($record);
                $key = (string)$record['attempt_id'];
                if ($inbox->replay($type, $actorId, self::SAVE_OPERATION, $key, $hash) === null) {
                    $inbox->complete($type, $actorId, self::SAVE_OPERATION, $key, $hash, ['id' => (int)$record['id']]);
                }
            }
            $deleted = Yii::$app->db->createCommand()->delete(self::TABLE, $condition)->execute();
            if ($id !== null && $deleted === 0) {
                return [
                    'success' => false,
                    'code' => 'not_found',
                    'message' => 'Результат не найден.',
                    'status' => 404,
                ];
            }

            return ['success' => true] + ($id === null ? ['records' => [], 'best' => []] : $this->history($owner));
        });
    }

    /**
     * @param array<string,int> $owner
     */
    private function lockOwner(array $owner): void
    {
        $table = isset($owner['student_id']) ? '{{%users}}' : '{{%admins}}';
        $id = (int)reset($owner);
        if (LockedQuery::all((new Query())->select('id')->from($table)->where(['id' => $id]), Yii::$app->db) === []) {
            throw new ForbiddenHttpException('Аккаунт не найден.');
        }
    }

    /**
     * @param array<string,mixed> $values
     */
    private function attemptHash(array $values): string
    {
        return hash('sha256', json_encode([
            (string)$values['mode'], (int)$values['target'], (int)$values['clicks'], (int)$values['elapsed_ms'],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function serialize(array $row): array
    {
        $entry = [
            'mode' => $row['mode'],
            'target' => (int)$row['target'],
            'clicks' => (int)$row['clicks'],
            'elapsed_ms' => (int)$row['elapsed_ms'],
            'cps' => round((int)$row['clicks'] * 1000 / max(1, (int)$row['elapsed_ms']), 2),
        ];
        if (isset($row['id'])) {
            $entry['id'] = (int)$row['id'];
            $entry['attempt_id'] = $row['attempt_id'];
            $entry['created_at'] = $row['created_at'];
        }

        return $entry;
    }
}