<?php

namespace backend\controllers\api\v1;

use Yii;
use yii\db\Query;

final class CpsResultsController extends BaseApiController
{
    private const TABLE = '{{%cps_results}}';
    private const TIME_TARGETS = [1, 5, 10, 15, 20, 30, 45, 60];
    private const CLICK_TARGETS = [10, 25, 50, 100, 200];

    public function verbs(): array
    {
        return array_merge(parent::verbs(), [
            'index' => ['GET', 'OPTIONS'],
            'save' => ['POST', 'OPTIONS'],
            'delete' => ['DELETE', 'OPTIONS'],
            'clear' => ['DELETE', 'OPTIONS'],
        ]);
    }

    public function actionIndex(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        return $this->success($this->history($owner));
    }

    public function actionSave(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }

        $body = $this->requestBody();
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
            return $this->fail('validation_error', 'Некорректный результат теста.', 422);
        }

        $values = [
            'attempt_id' => $attempt,
            'mode' => $mode,
            'target' => $target,
            'clicks' => $clicks,
            'elapsed_ms' => $elapsed,
        ];
        Yii::$app->db->createCommand()->upsert(self::TABLE, array_merge($owner, $values, [
            'created_at' => (new \DateTimeImmutable('now', new \DateTimeZone(Yii::$app->timeZone)))->format('Y-m-d H:i:s'),
        ]), false)->execute();

        $record = (new Query())->from(self::TABLE)->where($owner)->andWhere(['attempt_id' => $attempt])->one();
        if (!$record || (int)$record['target'] !== $target || $record['mode'] !== $mode
            || (int)$record['clicks'] !== $clicks || (int)$record['elapsed_ms'] !== $elapsed) {
            return $this->fail('conflict', 'Результат этой попытки уже зарегистрирован.', 409);
        }

        return $this->success(['record' => $this->serialize($record)] + $this->history($owner));
    }

    public function actionDelete(int $id): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }
        $deleted = Yii::$app->db->createCommand()->delete(self::TABLE, $owner + ['id' => $id])->execute();
        if ($deleted === 0) {
            return $this->fail('not_found', 'Результат не найден.', 404);
        }
        return $this->success($this->history($owner));
    }

    public function actionClear(): array
    {
        $owner = $this->owner();
        if ($owner === null) {
            return $this->fail('forbidden', 'Требуется аккаунт ученика или сотрудника.', 403);
        }
        Yii::$app->db->createCommand()->delete(self::TABLE, $owner)->execute();
        return $this->success(['records' => [], 'best' => []]);
    }

    private function owner(): ?array
    {
        $context = $this->authContext();
        return match ($context?->actorType) {
            'student' => ['student_id' => (int)$context->actorId],
            'staff' => ['admin_id' => (int)$context->actorId],
            default => null,
        };
    }

    private function history(array $owner): array
    {
        $records = (new Query())->from(self::TABLE)->where($owner)
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])->limit(100)->all();
        $best = (new Query())->from(self::TABLE)->where($owner)
            ->select(['mode', 'target', 'clicks' => 'MAX(clicks)', 'elapsed_ms' => 'MIN(elapsed_ms)'])
            ->groupBy(['mode', 'target'])->all();

        return [
            'records' => array_map(fn (array $row): array => $this->serialize($row), $records),
            'best' => array_map(fn (array $row): array => $this->serialize($row), $best),
        ];
    }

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
