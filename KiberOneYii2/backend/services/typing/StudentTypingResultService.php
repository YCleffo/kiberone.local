<?php

namespace backend\services\typing;

use app\models\StudentGroupMembership;
use app\models\StudentTypingResult;
use app\models\Users;
use Yii;
use yii\db\Query;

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
        $wpm = $this->clampFloat($payload['wpm'] ?? 0, 0, 400);
        $rawWpm = $this->clampFloat($payload['raw_wpm'] ?? $payload['rawWpm'] ?? $wpm, 0, 500);
        $accuracy = $this->clampFloat($payload['accuracy'] ?? 0, 0, 100);
        $consistency = $this->clampFloat($payload['consistency'] ?? 0, 0, 100);
        $errors = max(0, (int)($payload['errors'] ?? 0));
        $corrections = max(0, (int)($payload['corrections'] ?? 0));
        $elapsedMs = max(0, (int)($payload['elapsed_ms'] ?? $payload['elapsedMs'] ?? 0));
        $chars = max(0, (int)($payload['chars'] ?? $payload['totalTypedChars'] ?? 0));
        $words = max(0, (int)($payload['words'] ?? 0));

        if ($wpm <= 0 && $chars <= 0) {
            return ['success' => false, 'message' => 'Пустой результат печати.'];
        }

        $mode = (string)($payload['mode'] ?? $payload['submode'] ?? 'time');
        if (!in_array($mode, self::ALLOWED_MODES, true)) {
            $mode = 'time';
        }
        $language = (string)($payload['language'] ?? 'en');
        if (!in_array($language, self::ALLOWED_LANGUAGES, true)) {
            $language = 'en';
        }

        $samples = $payload['wpm_samples'] ?? $payload['wpmSamples'] ?? [];
        if (!is_array($samples)) {
            $samples = [];
        }
        $samples = array_slice(array_values($samples), -300);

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
        $model->wpm_samples = json_encode($samples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $model->created_at = $now->format('Y-m-d H:i:s');

        if (!$model->save(false)) {
            return ['success' => false, 'message' => 'Не удалось сохранить результат.'];
        }

        return [
            'success' => true,
            'record' => $this->serialize($model),
            'monthly_record' => $this->monthlyRecordContext((int)$student->id, $model),
        ];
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
        $chartRows = array_reverse($records);

        $today = (new \DateTimeImmutable('now', new \DateTimeZone(Yii::$app->timeZone ?: 'Asia/Yekaterinburg')))->format('Y-m-d');
        $todayRecords = array_values(array_filter($records, static fn (array $row): bool => $row['date'] === $today));
        $bestWpm = $records === [] ? 0.0 : max(array_map(static fn (array $row): float => (float)$row['wpm'], $records));
        $bestAccuracy = $records === [] ? 0.0 : max(array_map(static fn (array $row): float => (float)$row['accuracy'], $records));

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
        $deleted = StudentTypingResult::deleteAll(['student_id' => (int)$student->id]);

        return [
            'success' => true,
            'deleted' => (int)$deleted,
        ];
    }

    public function deleteOne(Users $student, int $id): array
    {
        $model = StudentTypingResult::findOne([
            'id' => $id,
            'student_id' => (int)$student->id,
        ]);
        if (!$model instanceof StudentTypingResult) {
            return [
                'success' => false,
                'status' => 404,
                'code' => 'not_found',
                'message' => 'Результат не найден.',
            ];
        }

        $deleted = $model->delete();

        return [
            'success' => true,
            'id' => $id,
            'deleted' => (int)$deleted,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(StudentTypingResult $row): array
    {
        $samples = [];
        if (is_string($row->wpm_samples) && $row->wpm_samples !== '') {
            $decoded = json_decode($row->wpm_samples, true);
            if (is_array($decoded)) {
                $samples = $decoded;
            }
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
            'wpm_samples' => $samples,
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
            ->andWhere(['<>', 'id', (int)$model->id])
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
        $number = is_numeric($value) ? (float)$value : 0.0;

        return max($min, min($max, round($number, 2)));
    }
}
