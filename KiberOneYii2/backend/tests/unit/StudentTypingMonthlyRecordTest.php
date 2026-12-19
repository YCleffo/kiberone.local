<?php

namespace backend\tests\unit;

use app\models\Groups;
use app\models\StudentTypingResult;
use backend\services\typing\StudentTypingResultService;
use PHPUnit\Framework\TestCase;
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
}