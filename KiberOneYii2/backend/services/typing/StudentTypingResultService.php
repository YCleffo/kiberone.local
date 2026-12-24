<?php

namespace backend\services\typing;

use app\models\StudentGroupMembership;
use app\models\StudentTypingResult;
use app\models\Users;
use backend\components\LockedQuery;
use backend\services\audit\MutationInbox;
use backend\services\audit\MutationOutbox;
use InvalidArgumentException;
use Yii;
use yii\db\Query;
use yii\web\ConflictHttpException;

class StudentTypingResultService
{
    private const ALLOWED_MODES = ['time', 'words', 'quote', 'zen', 'keys', 'python', 'js', 'custom'];
    private const ALLOWED_LANGUAGES = ['en', 'ru'];
    private const WEEKDAY_BY_LABEL = [
        'пн' => 1,
        'понедельник' => 1,
        'вт' => 2,
        'вторник' => 2,
        'ср' => 3,
        'среда' => 3,
        'чт' => 4,
        'четверг' => 4,
        'пт' => 5,
        'пятница' => 5,
        'сб' => 6,
        'суббота' => 6,
        'вс' => 7,
        'воскресенье' => 7,
    ];

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function save(Users $student, array $payload): array
    {
        return $this->saveAttempt($student, $payload, 0);
    }

    private function saveAttempt(Users $student, array $payload, int $attempt): array
    {
        $attemptId = $payload['attempt_id'] ?? null;
        if ($attemptId !== null && (!is_string($attemptId) || !preg_match('/^[a-z0-9_-]{1,64}$/D', $attemptId))) {
            return ['success' => false, 'message' => 'Некорректный идентификатор попытки.'];
        }
        try {
            $wpm = $this->clampFloat($payload['wpm'] ?? 0, 0, 400);
            $rawWpm = $this->clampFloat($payload['raw_wpm'] ?? $payload['rawWpm'] ?? $wpm, 0, 500);
            $accuracy = $this->clampFloat($payload['accuracy'] ?? 0, 0, 100);
            $consistency = $this->clampFloat($payload['consistency'] ?? 0, 0, 100);
            $errors = $this->counter($payload['errors'] ?? 0);
            $corrections = $this->counter($payload['corrections'] ?? 0);
            $elapsedMs = $this->counter($payload['elapsed_ms'] ?? $payload['elapsedMs'] ?? 0);
            $chars = $this->counter($payload['chars'] ?? $payload['totalTypedChars'] ?? 0);
            $words = $this->counter($payload['words'] ?? 0);
            $samples = $this->samples($payload['wpm_samples'] ?? $payload['wpmSamples'] ?? []);
        } catch (InvalidArgumentException $exception) {
            return ['success' => false, 'message' => 'Некорректные данные результата печати.'];
        }

        if ($wpm <= 0 && $chars <= 0) {
            return ['success' => false, 'message' => 'Пустой результат печати.'];
        }

        $mode = $payload['mode'] ?? $payload['submode'] ?? 'time';
        $language = $payload['language'] ?? 'en';
        if (!is_string($mode) || !is_string($language)) {
            return ['success' => false, 'message' => 'Некорректный режим или язык печати.'];
        }
        if (!in_array($mode, self::ALLOWED_MODES, true)) {
            $mode = 'time';
        }
        if (!in_array($language, self::ALLOWED_LANGUAGES, true)) {
            $language = 'en';
        }

        $timezone = new \DateTimeZone(Yii::$app->timeZone ?: 'Asia/Yekaterinburg');
        $now = new \DateTimeImmutable('now', $timezone);

        $model = new StudentTypingResult();
        $model->student_id = (int)$student->id;
        $model->practice_date = $now->format('Y-m-d');
        $model->wpm = $wpm;
        $model->raw_wpm = $rawWpm;
        $model->accuracy = $accuracy;
        $model->consistency = $consistency;
        $model->errors = $errors;
        $model->corrections = $corrections;
        $model->elapsed_ms = $elapsedMs;
        $model->mode = $mode;
        $model->language = $language;
        $model->words = $words;
        $model->chars = $chars;
        $model->wpm_samples = json_encode($samples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $model->created_at = $now->format('Y-m-d H:i:s');

        if ($attemptId !== null) {
            $model->attempt_id = $attemptId;
            $model->attempt_hash = hash('sha256', json_encode($model->getAttributes([
                'wpm', 'raw_wpm', 'accuracy', 'consistency', 'errors', 'corrections',
                'elapsed_ms', 'mode', 'language', 'words', 'chars', 'wpm_samples',
            ]), JSON_THROW_ON_ERROR));
        }

        $studentId = (int)$student->id;
        $inbox = new MutationInbox();
        $outbox = new MutationOutbox();
        $outboxId = null;
        $db = Yii::$app->db;
        $transaction = $db->beginTransaction();
        try {
            if (LockedQuery::all((new Query())->select('id')->from(Users::tableName())->where(['id' => $studentId]), $db) === []) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Ученик не найден.', 'status' => 404];
            }
            $created = true;
            if ($attemptId !== null) {
                $receipt = $inbox->replay('student', $studentId, 'typing.save', $attemptId, $model->attempt_hash);
                // The student row is already locked. Avoid locking an absent unique-key
                // range, which makes independent students' concurrent inserts deadlock.
                $rows = (new Query())->from($model::tableName())->where([
                    'student_id' => $studentId, 'attempt_id' => $attemptId,
                ])->all($db);
                if ($receipt !== null) {
                    $transaction->commit();
                    return $rows !== [] && (int)($receipt['record']['id'] ?? 0) === (int)$rows[0]['id']
                        ? $receipt : ['success' => false, 'message' => 'Результат этой попытки удалён.', 'status' => 409, 'code' => 'conflict'];
                }
                if ($rows !== []) {
                    if (!hash_equals((string)$rows[0]['attempt_hash'], $model->attempt_hash)) {
                        throw new ConflictHttpException('Попытка с таким идентификатором уже сохранена.');
                    }
                    StudentTypingResult::populateRecord($model, $rows[0]);
                    $created = false;
                }
            }
            if ($created && !$model->save(false)) {
                $transaction->rollBack();
                return ['success' => false, 'message' => 'Не удалось сохранить результат.'];
            }
            $result = [
                'success' => true,
                'record' => $this->serialize($model),
                'monthly_record' => $this->monthlyRecordContext($studentId, $model),
            ];
            if ($attemptId !== null) {
                $inbox->complete('student', $studentId, 'typing.save', $attemptId, $model->attempt_hash, $result);
            }
            if ($created) {
                $outboxId = $outbox->enqueue('typing.result.saved', 'student', $studentId, 'student_typing_result', (string)$model->id);
            }
            $transaction->commit();
        } catch (ConflictHttpException $exception) {
            $transaction->rollBack();
            return ['success' => false, 'message' => $exception->getMessage(), 'status' => 409, 'code' => 'conflict'];
        } catch (\Throwable $exception) {
            if ($transaction->isActive) $transaction->rollBack();
            if ($attempt < 2 && $exception instanceof \yii\db\Exception && in_array((int)($exception->errorInfo[1] ?? 0), [1205, 1213], true)) {
                usleep(random_int(10000, 50000) * ($attempt + 1));
                return $this->saveAttempt($student, $payload, $attempt + 1);
            }
            throw $exception;
        }
        if ($outboxId !== null) {
            $outbox->publish($outboxId);
        }
        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function history(Users $student, int $limit = 60): array
    {
        $limit = max(1, min(200, $limit));
        $rows = StudentTypingResult::find()
            ->where(['student_id' => (int)$student->id])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit($limit)
            ->all();

        $records = array_map(fn (StudentTypingResult $row): array => $this->serialize($row), $rows);

        // Агрегаты (график, рекорды) считаем по всей истории, а не только по последней выборке.
        $allRows = StudentTypingResult::find()
            ->where(['student_id' => (int)$student->id])
            ->orderBy(['created_at' => SORT_ASC, 'id' => SORT_ASC])
            ->all();
        $all = array_map(fn (StudentTypingResult $row): array => $this->serialize($row), $allRows);
        $chartRows = $all;

        $today = (new \DateTimeImmutable('now', new \DateTimeZone(Yii::$app->timeZone ?: 'Asia/Yekaterinburg')))->format('Y-m-d');
        $todayRecords = array_values(array_filter($all, static fn (array $row): bool => $row['date'] === $today));
        $bestWpm = $all === [] ? 0.0 : max(array_map(static fn (array $row): float => (float)$row['wpm'], $all));
        $bestAccuracy = $all === [] ? 0.0 : max(array_map(static fn (array $row): float => (float)$row['accuracy'], $all));

        $byDate = [];
        foreach ($chartRows as $row) {
            $date = $row['date'];
            if (!isset($byDate[$date])) {
                $byDate[$date] = ['date' => $date, 'wpm' => 0.0, 'accuracy' => 0.0, 'sessions' => 0];
            }
            $byDate[$date]['wpm'] = max($byDate[$date]['wpm'], (float)$row['wpm']);
            $byDate[$date]['accuracy'] = max($byDate[$date]['accuracy'], (float)$row['accuracy']);
            $byDate[$date]['sessions'] += 1;
        }

        return [
            'success' => true,
            'records' => $records,
            'chart' => array_values($byDate),
            'today' => $today,
            'today_count' => count($todayRecords),
            'today_best_wpm' => $todayRecords === [] ? 0.0 : max(array_map(static fn (array $row): float => (float)$row['wpm'], $todayRecords)),
            'best_wpm' => $bestWpm,
            'best_accuracy' => $bestAccuracy,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function clear(Users $student): array
    {
        return Yii::$app->db->transaction(function () use ($student): array {
            LockedQuery::all((new Query())->select('id')->from(Users::tableName())->where(['id' => (int)$student->id]), Yii::$app->db);
            $this->preserveDeletedAttempts((int)$student->id);
            $deleted = StudentTypingResult::deleteAll(['student_id' => (int)$student->id]);
            return ['success' => true, 'deleted' => $deleted];
        });
    }

    public function deleteOne(Users $student, int $id): array
    {
        $deleted = Yii::$app->db->transaction(function () use ($student, $id): int {
            LockedQuery::all((new Query())->select('id')->from(Users::tableName())->where(['id' => (int)$student->id]), Yii::$app->db);
            $this->preserveDeletedAttempts((int)$student->id, $id);
            return StudentTypingResult::deleteAll(['id' => $id, 'student_id' => (int)$student->id]);
        });
        if ($deleted === 0) {
            return [
                'success' => false,
                'status' => 404,
                'code' => 'not_found',
                'message' => 'Результат не найден.',
            ];
        }

        return [
            'success' => true,
            'id' => $id,
            'deleted' => (int)$deleted,
        ];
    }

    private function preserveDeletedAttempts(int $studentId, ?int $id = null): void
    {
        $inbox = new MutationInbox();
        $query = (new Query())->select(['id', 'attempt_id', 'attempt_hash'])->from(StudentTypingResult::tableName())
            ->where(['student_id' => $studentId])->andWhere(['not', ['attempt_id' => null]])->andWhere(['not', ['attempt_hash' => null]]);
        if ($id !== null) $query->andWhere(['id' => $id]);
        foreach ($query->each() as $row) {
            if ($inbox->replay('student', $studentId, 'typing.save', $row['attempt_id'], $row['attempt_hash']) === null) {
                $inbox->complete('student', $studentId, 'typing.save', $row['attempt_id'], $row['attempt_hash'], ['deleted' => true]);
            } else {
                $inbox->replaceResult('student', $studentId, 'typing.save', $row['attempt_id'], ['deleted' => true]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(StudentTypingResult $row): array
    {
        $samples = $row->wpm_samples;
        // MySQL JSON typecasting may return an array or a historical JSON string.
        if (is_string($samples)) {
            $samples = json_decode($samples, true);
        }
        if (is_string($samples)) {
            $samples = json_decode($samples, true);
        }

        return [
            'id' => (int)$row->id,
            'date' => (string)$row->practice_date,
            'created_at' => (string)$row->created_at,
            'wpm' => (float)$row->wpm,
            'raw_wpm' => (float)$row->raw_wpm,
            'accuracy' => (float)$row->accuracy,
            'consistency' => (float)$row->consistency,
            'errors' => (int)$row->errors,
            'corrections' => (int)$row->corrections,
            'elapsed_ms' => (int)$row->elapsed_ms,
            'mode' => (string)$row->mode,
            'language' => (string)$row->language,
            'words' => (int)$row->words,
            'chars' => (int)$row->chars,
            'wpm_samples' => is_array($samples) ? $samples : [],
            'attempt_id' => $row->attempt_id,
        ];
    }

    /**
     * True when the given date is the last lesson day of the month for any
     * active group of the student (weekly schedule pattern of the group).
     */
    public function isLastLessonOfMonth(int $studentId, string $date): bool
    {
        $practiceDate = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($practiceDate === false) {
            return false;
        }

        $groupIds = (new Query())
            ->select('group_id')
            ->from(['{{%student_group_memberships}}'])
            ->where(['student_id' => $studentId])
            ->andWhere(['status' => StudentGroupMembership::STATUS_ACTIVE])
            ->andWhere(['left_at' => null])
            ->column();
        if ($groupIds === []) {
            return false;
        }

        $labels = (new Query())
            ->select('day')
            ->from(['{{%groups}}'])
            ->where(['id' => $groupIds])
            ->column();

        foreach ($labels as $label) {
            $weekday = self::WEEKDAY_BY_LABEL[mb_strtolower(trim((string)$label))] ?? null;
            if ($weekday === null) {
                continue;
            }

            if (self::lastWeekdayOfMonth($practiceDate, $weekday) === $practiceDate->format('Y-m-d')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Monthly record context for the result screen: whether the month-final
     * lesson was beaten the student's best result inside the current month.
     *
     * @return array<string, mixed>
     */
    private function monthlyRecordContext(int $studentId, StudentTypingResult $model): array
    {
        $practiceDate = new \DateTimeImmutable((string)$model->practice_date);
        $monthStart = $practiceDate->format('Y-m-01');
        $monthEnd = $practiceDate->format('Y-m-t');
        $currentWpm = (float)$model->wpm;

        $aggregate = (new Query())
            ->select(['best' => 'MAX(wpm)', 'sessions' => 'COUNT(*)'])
            ->from(['{{%student_typing_results}}'])
            ->where(['student_id' => $studentId])
            ->andWhere(['between', 'practice_date', $monthStart, $monthEnd])
            ->andWhere(['<', 'id', (int)$model->id])
            ->one();

        $previousBest = isset($aggregate['best']) && $aggregate['best'] !== null
            ? round((float)$aggregate['best'], 2)
            : null;
        $broken = $previousBest !== null && $currentWpm > $previousBest;

        return [
            'is_last_lesson' => $this->isLastLessonOfMonth($studentId, (string)$model->practice_date),
            'broken' => $broken,
            'previous_best' => $previousBest,
            'current_wpm' => $currentWpm,
            'delta' => $broken ? round($currentWpm - $previousBest, 2) : null,
            'delta_percent' => $broken && $previousBest > 0
                ? round(($currentWpm - $previousBest) / $previousBest * 100, 1)
                : null,
            'sessions_in_month' => (int)($aggregate['sessions'] ?? 0) + 1,
        ];
    }

    private static function lastWeekdayOfMonth(\DateTimeImmutable $date, int $weekday): string
    {
        $cursor = $date->setDate(
            (int)$date->format('Y'),
            (int)$date->format('n'),
            (int)$date->format('t')
        );

        while ((int)$cursor->format('N') !== $weekday) {
            $cursor = $cursor->modify('-1 day');
        }

        return $cursor->format('Y-m-d');
    }

    private function clampFloat(mixed $value, float $min, float $max): float
    {
        $number = $this->finiteNumber($value);

        return max($min, min($max, round($number, 2)));
    }

    private function finiteNumber(mixed $value): float
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0) {
            throw new InvalidArgumentException('Expected a finite nonnegative number.');
        }
        return (float)$value;
    }

    private function counter(mixed $value): int
    {
        $number = $this->finiteNumber($value);
        if ($number > 2147483647 || floor($number) !== $number) {
            throw new InvalidArgumentException('Counter outside signed integer range.');
        }
        return (int)$number;
    }

    private function samples(mixed $samples): array
    {
        if (!is_array($samples) || !array_is_list($samples)) {
            throw new InvalidArgumentException('Invalid samples.');
        }
        $samples = array_slice($samples, -300);
        foreach ($samples as $sample) {
            if (is_numeric($sample)) {
                $this->sampleNumber($sample);
                continue;
            }
            if (!is_array($sample) || !array_key_exists('wpm', $sample)
                || (!array_key_exists('second', $sample) && !array_key_exists('time', $sample))
                || array_diff(array_keys($sample), ['second', 'time', 'wpm', 'rawWpm', 'errors']) !== []) {
                throw new InvalidArgumentException('Invalid sample fields.');
            }
            foreach ($sample as $key => $value) {
                if ($key === 'errors') {
                    $this->counter($value);
                } else {
                    $this->sampleNumber($value);
                }
            }
        }
        return $samples;
    }

    private function sampleNumber(mixed $value): void
    {
        if ((is_string($value) && strlen($value) > 32) || $this->finiteNumber($value) > 2147483647) {
            throw new InvalidArgumentException('Sample outside supported range.');
        }
    }
}
