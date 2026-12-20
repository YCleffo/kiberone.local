<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\Application;
use yii\db\Transaction;
use app\models\Admins;
use app\models\Users;
use app\models\Groups;
use app\models\AdminGroup;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Lesson;
use app\models\Module;
use app\models\StudentGroupMembership;
use app\models\Trainers;
use app\models\TypingRecords;
use backend\services\attendance\AttendanceRecordsService;
use backend\services\profile\ProfileService;
use backend\services\staff\StaffApiService;

final class AttendanceRecordsDecompositionTest extends TestCase
{
    private ?Transaction $transaction = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (Yii::$app !== null) {
            return;
        }

        $_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index-test.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $root = dirname(__DIR__, 3);
        $common = require $root . '/common/config/main.php';
        $local = require $root . '/common/config/main-local.php';
        $config = array_replace_recursive($common, $local, [
            'id' => 'attendance-decomposition-test',
            'basePath' => $root . '/backend',
            'components' => [
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'attendance-decomposition-test-key',
                    'scriptFile' => __FILE__,
                    'scriptUrl' => '/index-test.php',
                ],
                'response' => [
                    'class' => \yii\web\Response::class,
                ],
                'log' => ['targets' => []],
                'user' => [
                    'class' => \yii\web\User::class,
                    'identityClass' => Admins::class,
                    'enableSession' => false,
                ],
            ],
        ]);

        new Application($config);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Yii::$app->db->open();
        $this->transaction = Yii::$app->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->transaction !== null && $this->transaction->isActive) {
            $this->transaction->rollBack();
        }
        parent::tearDown();
    }

    private function createStudent(string $prefix): Users
    {
        $student = new Users();
        $student->first_name = 'Test';
        $student->last_name = $prefix;
        $student->email = $prefix . '-' . uniqid('', true) . '@example.com';
        $student->email_normalized = strtolower($student->email);
        $student->password = password_hash('password', PASSWORD_BCRYPT);
        $student->status = 'active';
        $student->contract = 'yes';
        $this->assertTrue($student->save(false), json_encode($student->getErrors()));
        return $student;
    }

    private function createGroup(string $name): Groups
    {
        $group = new Groups();
        $group->day = 'Tuesday';
        $group->time = '14:00';
        $group->name = $name . '-' . uniqid('', true);
        $this->assertTrue($group->save(false), json_encode($group->getErrors()));
        return $group;
    }

    private function createLesson(Groups $group, string $startsAt): Lesson
    {
        $module = new Module();
        $module->name = 'Module-' . uniqid('', true);
        $module->description = 'Test module';
        $module->lessons_count = 1;
        $this->assertTrue($module->save(false), json_encode($module->getErrors()));

        $groupModule = new GroupModule();
        $groupModule->group_id = $group->id;
        $groupModule->module_id = $module->id;
        $groupModule->position = 1;
        $groupModule->status = GroupModule::STATUS_ACTIVE;
        $this->assertTrue($groupModule->save(false), json_encode($groupModule->getErrors()));

        $lesson = new Lesson();
        $lesson->group_module_id = $groupModule->id;
        $lesson->lesson_number = 1;
        $lesson->starts_at = $startsAt;
        $lesson->status = Lesson::STATUS_SCHEDULED;
        $this->assertTrue($lesson->save(false), json_encode($lesson->getErrors()));
        return $lesson;
    }

    private function createTrainer(string $value): Trainers
    {
        $trainer = new Trainers();
        $trainer->name = $value;
        $trainer->value = $value;
        $trainer->is_active = 1;
        $this->assertTrue($trainer->save(false), json_encode($trainer->getErrors()));
        return $trainer;
    }

    private function createAdmin(string $role = 'admin'): Admins
    {
        $admin = new Admins();
        $admin->role = $role;
        $admin->email = $role . '-' . uniqid('', true) . '@example.com';
        $admin->email_normalized = strtolower($admin->email);
        $admin->first_name = ucfirst($role);
        $admin->last_name = 'User';
        $admin->password = password_hash('password', PASSWORD_BCRYPT);
        $admin->must_change = 0;
        $this->assertTrue($admin->save(false), json_encode($admin->getErrors()));
        return $admin;
    }

    public function testServiceTrainerUserRecordsForAdminAndTutor(): void
    {
        $group = $this->createGroup('TypingGroup');
        $student = $this->createStudent('TrainerRecords');
        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-06-01 10:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        $lesson = $this->createLesson($group, '2026-06-23 14:00:00');
        $attendance = new Attendance();
        $attendance->student_id = $student->id;
        $attendance->lesson_id = $lesson->id;
        $attendance->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance->save(false), json_encode($attendance->getErrors()));

        $trainer = $this->createTrainer('TestTrainer');
        $typingRecord = new TypingRecords();
        $typingRecord->attendance_id = $attendance->id;
        $typingRecord->trainer_id = $trainer->id;
        $typingRecord->typing_time = '10';
        $typingRecord->typing_speed = '150';
        $typingRecord->typing_accuracy = '98';
        $typingRecord->typing_typed = '25';
        $typingRecord->typed_word = '5';
        $this->assertTrue($typingRecord->save(false), json_encode($typingRecord->getErrors()));

        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $service = new AttendanceRecordsService();
        $payload = ['trainerId' => 'TestTrainer', 'userId' => (int)$student->id];

        $adminResult = $service->getTrainerUserRecords($admin, $payload);
        $this->assertTrue($adminResult['success'], json_encode($adminResult, JSON_UNESCAPED_UNICODE));
        $this->assertSame('10', (string)$adminResult['data']['all']['typing_time']);
        $this->assertSame('150', (string)$adminResult['data']['all']['typing_speed']);
        $this->assertSame('98', (string)$adminResult['data']['all']['typing_accuracy']);
        $this->assertArrayNotHasKey('10', $adminResult['data']);

        $tutorDenied = $service->getTrainerUserRecords($tutor, $payload);
        $this->assertFalse($tutorDenied['success']);
        $this->assertSame('Доступ запрещен.', $tutorDenied['message']);

        $adminGroup = new AdminGroup();
        $adminGroup->admin_id = $tutor->id;
        $adminGroup->group_id = $group->id;
        $this->assertTrue($adminGroup->save(false), json_encode($adminGroup->getErrors()));

        $tutorAllowed = $service->getTrainerUserRecords($tutor, $payload);
        $this->assertTrue($tutorAllowed['success'], json_encode($tutorAllowed, JSON_UNESCAPED_UNICODE));
    }

    public function testServiceGroupDateRecordsForAdminAndTutor(): void
    {
        $group = $this->createGroup('DateGroup');
        $student = $this->createStudent('GroupDate');
        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-06-20 10:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        $lesson = $this->createLesson($group, '2026-06-23 14:00:00');
        $attendance = new Attendance();
        $attendance->student_id = $student->id;
        $attendance->lesson_id = $lesson->id;
        $attendance->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance->save(false), json_encode($attendance->getErrors()));

        $trainer = $this->createTrainer('DateTrainer');
        $typingRecord = new TypingRecords();
        $typingRecord->attendance_id = $attendance->id;
        $typingRecord->trainer_id = $trainer->id;
        $typingRecord->typing_time = '60';
        $typingRecord->typing_speed = '200';
        $this->assertTrue($typingRecord->save(false));

        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $service = new AttendanceRecordsService();
        $payload = ['group_id' => (int)$group->id, 'date' => '2026-06-23'];

        $result = $service->getGroupDateRecords($admin, $payload);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['data']);
        $this->assertEquals((int)$attendance->id, $result['data'][0]['id']);

        $tutorDenied = $service->getGroupDateRecords($tutor, $payload);
        $this->assertFalse($tutorDenied['success']);
        $this->assertSame('Доступ запрещен.', $tutorDenied['message']);

        $adminGroup = new AdminGroup();
        $adminGroup->admin_id = $tutor->id;
        $adminGroup->group_id = $group->id;
        $this->assertTrue($adminGroup->save(false));

        $tutorAllowed = $service->getGroupDateRecords($tutor, $payload);
        $this->assertTrue($tutorAllowed['success']);
        $this->assertCount(1, $tutorAllowed['data']);
    }

    public function testStaffAttendanceTypingRecordsKeepSeveralTrainersAndUpdateSameTrainer(): void
    {
        $group = $this->createGroup('FridayGroup');
        $student = $this->createStudent('TypingStudent');
        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-08-01 00:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        $lesson = $this->createLesson($group, '2026-08-28 18:00:00');
        $admin = $this->createAdmin('admin');
        $stamina = $this->createTrainer('staminaRU');
        $monkey = $this->createTrainer('monkeyTypeRU');

        $service = new StaffApiService();
        $base = [
            'student_id' => (int)$student->id,
            'lesson_id' => (int)$lesson->id,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => 0,
            'additional_cyberon' => 0,
            'penalty' => 0,
            'penalty_count' => 0,
        ];

        $first = $service->saveAttendance($admin, [[
            ...$base,
            'typing_records' => [[
                'selected_trainer' => 'staminaRU',
                'typing_time' => '60',
                'typing_typed' => '300',
                'typing_speed' => '120',
                'typing_accuracy' => '91',
                'typed_word' => '50',
            ]],
        ]]);
        $this->assertTrue($first['success'], json_encode($first, JSON_UNESCAPED_UNICODE));

        $second = $service->saveAttendance($admin, [[
            ...$base,
            'typing_records' => [[
                'selected_trainer' => 'monkeyTypeRU',
                'typing_time' => '60',
                'typing_typed' => '260',
                'typing_speed' => '100',
                'typing_accuracy' => '90',
                'typed_word' => '40',
            ]],
        ]]);
        $this->assertTrue($second['success'], json_encode($second, JSON_UNESCAPED_UNICODE));

        $third = $service->saveAttendance($admin, [[
            ...$base,
            'typing_records' => [[
                'selected_trainer' => 'staminaRU',
                'typing_time' => '60',
                'typing_typed' => '360',
                'typing_speed' => '160',
                'typing_accuracy' => '97',
                'typed_word' => '60',
            ]],
        ]]);
        $this->assertTrue($third['success'], json_encode($third, JSON_UNESCAPED_UNICODE));

        $attendance = Attendance::findOne(['lesson_id' => $lesson->id, 'student_id' => $student->id]);
        $this->assertInstanceOf(Attendance::class, $attendance);

        $records = TypingRecords::find()->where(['attendance_id' => $attendance->id])->all();
        $savedRecords = [];
        foreach ($records as $record) {
            $trainer = Trainers::findOne($record->trainer_id);
            $savedRecords[$trainer->value] = $record;
        }

        $this->assertCount(2, $savedRecords);
        $this->assertArrayHasKey('staminaRU', $savedRecords);
        $this->assertArrayHasKey('monkeyTypeRU', $savedRecords);
        $this->assertSame('160', $savedRecords['staminaRU']->typing_speed);
        $this->assertSame('360', $savedRecords['staminaRU']->typing_typed);
        $this->assertSame('100', $savedRecords['monkeyTypeRU']->typing_speed);
        $this->assertSame((int)$admin->id, (int)$savedRecords['staminaRU']->created_by_staff_id);
        $this->assertSame((int)$admin->id, (int)$savedRecords['staminaRU']->updated_by_staff_id);
        $this->assertNotNull($savedRecords['staminaRU']->updated_at);

        $this->assertSame((int)$admin->id, (int)$attendance->created_by_staff_id);
        $this->assertSame((int)$admin->id, (int)$attendance->updated_by_staff_id);
        $this->assertNotNull($attendance->created_at);
        $this->assertNotNull($attendance->updated_at);

        $dayResult = $service->attendanceByDate($admin, [
            'group_id' => (int)$group->id,
            'date' => '2026-08-28',
        ]);
        $this->assertTrue($dayResult['success']);
        $this->assertCount(1, $dayResult['data']);
        $dayRow = $dayResult['data'][0];
        $this->assertEquals((int)$attendance->id, $dayRow['id']);

        $dayTypingRecords = [];
        foreach ($dayRow['typingRecords'] as $typingRecord) {
            $dayTypingRecords[$typingRecord['selected_trainer']] = $typingRecord;
        }
        $this->assertCount(2, $dayTypingRecords);
        $this->assertSame('160', $dayTypingRecords['staminaRU']['typing_speed']);
        $this->assertSame('100', $dayTypingRecords['monkeyTypeRU']['typing_speed']);

        $recordResult = $service->recordSelect($admin, [
            'trainerId' => 'staminaRU',
            'userId' => (int)$student->id,
        ]);
        $this->assertTrue($recordResult['success'], json_encode($recordResult, JSON_UNESCAPED_UNICODE));
        $this->assertEquals('160', $recordResult['data']['all']['typing_speed']);
        $this->assertEquals('97', $recordResult['data']['all']['typing_accuracy']);
    }

    public function testTrainerUserRecordsUseBestMetricAcrossAttempts(): void
    {
        $group = $this->createGroup('RecordDirectionGroup');
        $student = $this->createStudent('RecordDirection');
        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-06-01 10:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        $trainer = $this->createTrainer('RecordDirectionTrainer');
        $lesson1 = $this->createLesson($group, '2026-06-23 14:00:00');
        $lesson2 = new Lesson();
        $lesson2->group_module_id = $lesson1->group_module_id;
        $lesson2->lesson_number = 2;
        $lesson2->starts_at = '2026-06-24 14:00:00';
        $lesson2->status = Lesson::STATUS_SCHEDULED;
        $this->assertTrue($lesson2->save(false), json_encode($lesson2->getErrors()));

        $attendance1 = new Attendance();
        $attendance1->student_id = $student->id;
        $attendance1->lesson_id = $lesson1->id;
        $attendance1->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance1->save(false));

        $attendance2 = new Attendance();
        $attendance2->student_id = $student->id;
        $attendance2->lesson_id = $lesson2->id;
        $attendance2->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance2->save(false));

        $record1 = new TypingRecords();
        $record1->attendance_id = $attendance1->id;
        $record1->trainer_id = $trainer->id;
        $record1->typing_time = '45';
        $record1->typing_speed = '120';
        $record1->typing_accuracy = '93.5';
        $record1->typing_typed = '40';
        $record1->typed_word = '9';
        $this->assertTrue($record1->save(false));

        $record2 = new TypingRecords();
        $record2->attendance_id = $attendance2->id;
        $record2->trainer_id = $trainer->id;
        $record2->typing_time = '30';
        $record2->typing_speed = '150';
        $record2->typing_accuracy = '98,5';
        $record2->typing_typed = '30';
        $record2->typed_word = '7';
        $this->assertTrue($record2->save(false));

        $admin = $this->createAdmin('admin');
        $service = new AttendanceRecordsService();
        $result = $service->getTrainerUserRecords($admin, [
            'trainerId' => 'RecordDirectionTrainer',
            'userId' => (int)$student->id,
        ]);

        $this->assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        $record = $result['data']['all'];
        $this->assertSame('30', (string)$record['typing_time']);
        $this->assertSame('150', (string)$record['typing_speed']);
        $this->assertSame('98.5', (string)$record['typing_accuracy']);
        $this->assertSame('40', (string)$record['typing_typed']);
        $this->assertSame('9', (string)$record['typed_word']);
        $this->assertArrayNotHasKey('45', $result['data']);
        $this->assertArrayNotHasKey('30', $result['data']);
    }

    public function testStudentDiaryAttendanceIncludesLessonDateAndTypingMetrics(): void
    {
        $student = $this->createStudent('StudentDiary');
        $group = $this->createGroup('StudentDiaryGroup');
        $lesson = $this->createLesson($group, '2026-06-23 14:00:00');
        $trainer = $this->createTrainer('DiaryTrainer-' . uniqid());

        $attendance = new Attendance([
            'lesson_id' => $lesson->id,
            'student_id' => $student->id,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => 12,
        ]);
        $this->assertTrue($attendance->save(false));

        $typing = new TypingRecords([
            'attendance_id' => $attendance->id,
            'trainer_id' => $trainer->id,
            'typing_speed' => '32',
            'typing_accuracy' => '95%',
        ]);
        $this->assertTrue($typing->save(false));

        $result = (new ProfileService())->studentAttendance($student, []);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['data']);
        $row = $result['data'][0];
        $this->assertSame('2026-06-23', substr($row['date'], 0, 10));
        $this->assertSame((int)$group->id, $row['group_id']);
        $this->assertSame(12, $row['cyberon']);
        $this->assertSame($trainer->name, $row['selected_trainer']);
        $this->assertSame('32', $row['typing_speed']);
        $this->assertSame('95%', $row['typing_accuracy']);
    }

    public function testStaticStructureVerification(): void
    {
        $serviceFile = dirname(__DIR__, 3) . '/backend/services/staff/StaffApiService.php';
        $controllerFile = dirname(__DIR__, 3) . '/backend/controllers/api/v1/staff/AttendanceController.php';
        $contents = file_get_contents($serviceFile);
        $controller = file_get_contents($controllerFile);
        $this->assertIsString($contents);
        $this->assertIsString($controller);

        $this->assertFileDoesNotExist(dirname(__DIR__, 3) . '/backend/controllers/ApiController.php');
        $this->assertStringContainsString('use backend\services\attendance\AttendanceRecordsService;', $contents);
        $this->assertStringContainsString('getTrainerUserRecords($actor, $data)', $contents);
        $this->assertStringContainsString('getGroupDateRecords($actor, $data)', $contents);
        $this->assertStringContainsString('records($this->getActor(), Yii::$app->request->post())', $controller);
        $this->assertStringContainsString('recordSelect($this->getActor(), Yii::$app->request->post())', $controller);
    }
}
