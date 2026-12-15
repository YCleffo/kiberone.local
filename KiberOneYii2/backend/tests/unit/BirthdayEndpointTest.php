<?php

namespace backend\tests\unit;

use backend\controllers\api\v1\staff\TasksController;
use backend\services\staff\StaffApiService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class BirthdayEndpointTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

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

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetFunctionalState();
        $this->beginFunctionalTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackFunctionalTransaction();
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testAdminSeesBirthdaysAcrossYearBoundaryAndLeapDay(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $assistant = $this->createAdmin('assistant');

        $groupA = $this->createGroup('BirthdayGroupA');
        $groupB = $this->createGroup('BirthdayGroupB');
        $this->linkTutorToGroup($tutor, $groupA);
        $this->linkTutorToGroup($assistant, $groupA);

        $studentA = $this->createStudent('birthdaya');
        $studentA->birthdate = '2010-03-15';
        $studentA->save(false);

        $studentB = $this->createStudent('birthdayb');
        $studentB->birthdate = '2012-02-29';
        $studentB->save(false);

        $studentOutOfRange = $this->createStudent('birthdayout');
        $studentOutOfRange->birthdate = '2010-06-15';
        $studentOutOfRange->save(false);

        $studentNoBirthdate = $this->createStudent('birthdaynone');
        $studentNoBirthdate->birthdate = null;
        $studentNoBirthdate->save(false);

        $this->attachStudentToGroup($studentA, $groupA);
        $this->attachStudentToGroup($studentB, $groupB);
        $this->attachStudentToGroup($studentOutOfRange, $groupA);
        $this->attachStudentToGroup($studentNoBirthdate, $groupA);

        $query = ['start_date' => '2026-09-01', 'end_date' => '2027-03-31'];

        $service = new StaffApiService();
        $adminResult = $service->birthdays($admin, $query);
        self::assertTrue($adminResult['success']);
        $tasks = $adminResult['tasks'] ?? [];

        $byUser = [];
        foreach ($tasks as $task) {
            $byUser[(int)$task['user_id']][] = $task;
            self::assertSame('happy', $task['direction']);
            self::assertSame('happy', $task['title']);
        }
        self::assertCount(1, $byUser[(int)$studentA->id] ?? []);
        self::assertCount(1, $byUser[(int)$studentB->id] ?? []);
        self::assertArrayNotHasKey((int)$studentOutOfRange->id, $byUser);
        self::assertArrayNotHasKey((int)$studentNoBirthdate->id, $byUser);

        $taskA = $byUser[(int)$studentA->id][0];
        $taskB = $byUser[(int)$studentB->id][0];
        self::assertSame('2027-03-15', $taskA['date']);
        self::assertSame(17, $taskA['age']);
        self::assertSame((string)$groupA->name, $taskA['group_name']);
        self::assertSame('2027-02-28', $taskB['date']);
        self::assertSame(15, $taskB['age']);
        self::assertSame((string)$groupB->name, $taskB['group_name']);

        $tutorResult = $service->birthdays($tutor, $query);
        self::assertTrue($tutorResult['success']);
        self::assertCount(1, $tutorResult['tasks']);
        self::assertSame((int)$studentA->id, $tutorResult['tasks'][0]['user_id']);

        $assistantResult = $service->birthdays($assistant, $query);
        self::assertTrue($assistantResult['success']);
        self::assertCount(1, $assistantResult['tasks']);
        self::assertSame((int)$studentA->id, $assistantResult['tasks'][0]['user_id']);

        $this->resetFunctionalState();
        Yii::$app->request->setQueryParams($query);
        $controller = $this->makeStaffController(TasksController::class, $admin);
        $response = $controller->actionBirthdays();
        self::assertTrue($response['success']);
        self::assertSame(200, Yii::$app->response->statusCode);
        self::assertSame($response['tasks'], $response['data']['tasks']);
        $responseUserIds = array_map('intval', array_column($response['tasks'], 'user_id'));
        self::assertContains((int)$studentA->id, $responseUserIds);
        self::assertContains((int)$studentB->id, $responseUserIds);
        self::assertNotContains((int)$studentOutOfRange->id, $responseUserIds);
    }

    public function testBirthdayRangeSupportsReverseOrderAndDayMonthYearFormat(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $group = $this->createGroup('BirthdayFormatGroup');
        $this->linkTutorToGroup($tutor, $group);
        $student = $this->createStudent('birthdayformat');
        $student->birthdate = '2009-12-31';
        $student->save(false);
        $this->attachStudentToGroup($student, $group);

        $service = new StaffApiService();
        $result = $service->birthdays($tutor, [
            'start_date' => '31.12.2026',
            'end_date' => '01.12.2026',
        ]);

        self::assertTrue($result['success']);
        self::assertCount(1, $result['tasks']);
        self::assertSame('2026-12-31', $result['tasks'][0]['date']);
        self::assertSame(17, $result['tasks'][0]['age']);
    }
}
