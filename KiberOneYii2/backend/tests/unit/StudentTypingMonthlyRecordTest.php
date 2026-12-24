<?php

namespace backend\tests\unit;

use app\models\Groups;
use app\models\StudentTypingResult;
use backend\services\typing\StudentTypingResultService;
use PHPUnit\Framework\TestCase;
use yii\db\Query;
use ReflectionMethod;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class StudentTypingMonthlyRecordTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    private const WEEKDAY_LABELS = [1 => 'ПН', 2 => 'ВТ', 3 => 'СР', 4 => 'ЧТ', 5 => 'ПТ', 6 => 'СБ', 7 => 'ВС'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
        parent::tearDownAfterClass();
    }

    private function expectedLastLessonDate(\DateTimeImmutable $date, int $weekday): string
    {
        $cursor = $date->setDate((int)$date->format('Y'), (int)$date->format('n'), (int)$date->format('t'));
        while ((int)$cursor->format('N') !== $weekday) {
            $cursor = $cursor->modify('-1 day');
        }

        return $cursor->format('Y-m-d');
    }

    private function insertResult(int $studentId, string $date, float $wpm, string $time): StudentTypingResult
    {
        $row = new StudentTypingResult();
        $row->student_id = $studentId;
        $row->practice_date = $date;
        $row->wpm = $wpm;
        $row->accuracy = 95;
        $row->created_at = $date . ' ' . $time;
        self::assertTrue($row->save(false));

        return $row;
    }

    public function testIsLastLessonOfMonthFollowsGroupSchedule(): void
    {
        $service = new StudentTypingResultService();
        $this->beginFunctionalTransaction();
        try {
            $student = $this->createStudent('monthly');
            $group = new Groups();
            $group->day = 'ВС';
            $group->time = '11:00';
            $group->name = 'ВС 11:00 test';
            self::assertTrue($group->save(false));
            $this->attachStudentToGroup($student, $group);

            $today = new \DateTimeImmutable('now');
            $lastSunday = $this->expectedLastLessonDate($today, 7);
            $previousWeek = (new \DateTimeImmutable($lastSunday))->modify('-7 days')->format('Y-m-d');

            self::assertTrue($service->isLastLessonOfMonth((int)$student->id, $lastSunday));
            self::assertFalse($service->isLastLessonOfMonth((int)$student->id, $previousWeek));
            self::assertFalse($service->isLastLessonOfMonth(999999999, $lastSunday));
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }

    public function testSaveReturnsMonthlyRecordBreakdown(): void
    {
        $service = new StudentTypingResultService();
        $this->beginFunctionalTransaction();
        try {
            $student = $this->createStudent('monthly');
            $group = new Groups();
            $group->day = self::WEEKDAY_LABELS[(int)(new \DateTimeImmutable('now'))->format('N')];
            $group->time = '10:00';
            $group->name = $group->day . ' 10:00 test';
            self::assertTrue($group->save(false));
            $this->attachStudentToGroup($student, $group);

            $today = (new \DateTimeImmutable('now'))->format('Y-m-d');
            $this->insertResult((int)$student->id, $today, 50.0, '08:00:00');

            $response = $service->save($student, [
                'wpm' => 80,
                'accuracy' => 95,
                'mode' => 'time',
                'language' => 'en',
                'chars' => 120,
            ]);
            self::assertTrue($response['success']);
            $monthly = $response['monthly_record'];
            self::assertTrue($monthly['broken']);
            self::assertSame(50.0, $monthly['previous_best']);
            self::assertSame(80.0, $monthly['current_wpm']);
            self::assertSame(30.0, $monthly['delta']);
            self::assertSame(60.0, $monthly['delta_percent']);
            self::assertSame(2, $monthly['sessions_in_month']);
            $expectedLast = $this->expectedLastLessonDate(
                new \DateTimeImmutable('now'),
                (int)(new \DateTimeImmutable('now'))->format('N')
            );
            self::assertSame($expectedLast === $today, $monthly['is_last_lesson']);

            $weaker = $service->save($student, ['wpm' => 40, 'accuracy' => 90, 'chars' => 80]);
            self::assertFalse($weaker['monthly_record']['broken']);
            self::assertNull($weaker['monthly_record']['delta']);
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }

    public function testMonthlyRecordContextOnLastLessonDay(): void
    {
        $service = new StudentTypingResultService();
        $this->beginFunctionalTransaction();
        try {
            $student = $this->createStudent('monthly');
            $group = new Groups();
            $group->day = 'ВС';
            $group->time = '11:00';
            $group->name = 'ВС 11:00 test';
            self::assertTrue($group->save(false));
            $this->attachStudentToGroup($student, $group);

            $lastSunday = $this->expectedLastLessonDate(new \DateTimeImmutable('now'), 7);
            $this->insertResult((int)$student->id, $lastSunday, 60.0, '11:00:00');
            $stored = $this->insertResult((int)$student->id, $lastSunday, 65.0, '11:40:00');

            $model = new StudentTypingResult();
            $model->id = (int)$stored->id;
            $model->student_id = (int)$student->id;
            $model->practice_date = $lastSunday;
            $model->wpm = 75.0;

            $method = new ReflectionMethod($service, 'monthlyRecordContext');
            $method->setAccessible(true);
            $context = $method->invoke($service, (int)$student->id, $model);

            self::assertTrue($context['is_last_lesson']);
            self::assertTrue($context['broken']);
            self::assertSame(60.0, $context['previous_best']);
            self::assertSame(75.0, $context['current_wpm']);
            self::assertSame(15.0, $context['delta']);
            self::assertSame(25.0, $context['delta_percent']);
            self::assertSame(2, $context['sessions_in_month']);
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }

    public function testTypingAttemptRetryIsIdempotentAndScopedToStudent(): void
    {
        $service = new StudentTypingResultService();
        $this->beginFunctionalTransaction();
        try {
            $student = $this->createStudent('typing-retry');
            $another = $this->createStudent('typing-retry-other');
            $payload = [
                'attempt_id' => 'retry-' . bin2hex(random_bytes(16)),
                'wpm' => 80,
                'accuracy' => 97,
                'chars' => 120,
                'wpm_samples' => [['wpm' => 50, 'time' => 1], ['wpm' => 80, 'time' => 2]],
            ];
            $first = $service->save($student, $payload);
            self::assertTrue($first['success']);
            self::assertSame($payload['wpm_samples'], $first['record']['wpm_samples']);
            $replay = $service->save($student, $payload);
            self::assertSame(json_decode(json_encode($first, JSON_THROW_ON_ERROR), true), $replay);

            $conflict = $service->save($student, array_replace($payload, ['wpm' => 81]));
            self::assertFalse($conflict['success']);
            self::assertSame(409, $conflict['status']);
            self::assertSame(1, (int)StudentTypingResult::find()->where(['student_id' => $student->id])->count());

            $other = $service->save($another, $payload);
            self::assertTrue($other['success']);
            self::assertNotSame($first['record']['id'], $other['record']['id']);

            $invalid = $service->save($student, array_replace($payload, ['attempt_id' => ['invalid']]));
            self::assertFalse($invalid['success']);
            unset($payload['attempt_id']);
            self::assertTrue($service->save($student, $payload)['success']);
            self::assertTrue($service->save($student, $payload)['success']);
            self::assertSame(3, (int)StudentTypingResult::find()->where(['student_id' => $student->id])->count());

            $attempt = $first['record']['attempt_id'];
            self::assertSame(1, (int)(new Query())->from('api_inbox')->where(['actor_type' => 'student', 'actor_id' => $student->id, 'operation' => 'typing.save', 'request_key' => hash('sha256', $attempt)])->count());
            self::assertTrue($service->deleteOne($student, $first['record']['id'])['success']);
            $receipt = (new Query())->select('result_json')->from('api_inbox')->where(['actor_type' => 'student', 'actor_id' => $student->id, 'operation' => 'typing.save', 'request_key' => hash('sha256', $attempt)])->scalar();
            self::assertSame(['deleted' => true], json_decode($receipt, true));
            $deletedReplay = $service->save($student, $payload + ['attempt_id' => $attempt]);
            self::assertFalse($deletedReplay['success']);
            self::assertSame(409, $deletedReplay['status']);
            self::assertSame(2, (int)StudentTypingResult::find()->where(['student_id' => $student->id])->count());
            self::assertSame(1, (int)(new Query())->from('outbox_event')->where(['event_type' => 'typing.result.saved', 'subject_type' => 'student_typing_result', 'subject_id' => (string)$first['record']['id']])->count());
            $afterClear = $payload + ['attempt_id' => 'clear-' . bin2hex(random_bytes(6))];
            self::assertTrue($service->save($student, $afterClear)['success']);
            self::assertSame(3, $service->clear($student)['deleted']);
            self::assertSame(409, $service->save($student, $afterClear)['status']);
            self::assertSame(0, (int)StudentTypingResult::find()->where(['student_id' => $student->id])->count());
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }

    public function testMalformedAndOverflowMetricsAreRejectedAndHistorySamplesAreBounded(): void
    {
        $service = new StudentTypingResultService();
        $this->beginFunctionalTransaction();
        try {
            $student = $this->createStudent('typing-bounds');
            $valid = ['wpm' => 80, 'chars' => 120, 'accuracy' => 98];
            foreach ([
                ['wpm' => INF], ['accuracy' => NAN], ['raw_wpm' => '1e500'], ['consistency' => []],
                ['chars' => 2147483648], ['elapsed_ms' => 1.5], ['errors' => -1], ['words' => true],
                ['mode' => ['time']], ['wpm_samples' => 'unsafe'], ['wpm_samples' => [INF]], ['wpm_samples' => [1e30]],
                ['wpm_samples' => [['wpm' => ['nested'], 'second' => 0]]],
                ['wpm_samples' => [['wpm' => 42, 'time' => 1, 'secret' => 'discard']]],
                ['wpm_samples' => [['wpm' => 42, 'time' => 1, 'errors' => 2147483648]]],
            ] as $invalid) {
                self::assertFalse($service->save($student, array_replace($valid, $invalid))['success']);
            }
            self::assertSame(0, (int)StudentTypingResult::find()->where(['student_id' => $student->id])->count());
            $samples = array_fill(0, 301, 50);
            $samples[300] = ['second' => 7, 'wpm' => 71.5, 'rawWpm' => 72, 'errors' => 1];
            $result = $service->save($student, $valid + ['wpm_samples' => $samples]);
            self::assertTrue($result['success']);
            self::assertCount(300, $result['record']['wpm_samples']);
            self::assertSame($samples[300], $result['record']['wpm_samples'][299]);
            self::assertSame($result['record']['wpm_samples'], $service->history($student)['records'][0]['wpm_samples']);
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }
}
