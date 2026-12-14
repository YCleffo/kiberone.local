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
use app\models\Lesson;
use app\models\StudentGroupMembership;
use app\models\TypingRecords;
use backend\forms\TrainerUserRecordForm;
use backend\forms\GroupDateRecordForm;
use backend\services\attendance\AttendanceRecordsService;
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
                'log' => [
                    'targets' => [],
                ],
                'user' => [
                    'class' => \yii\web\User::class,
                    'identityClass' => Admins::class,
                    'enableSession' => false,
                ],
            ],
        ]);

        new Application($config);
    }

    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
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

    public function testTrainerUserRecordFormValidation(): void
    {
        $form = new TrainerUserRecordForm();
        
        // Assert field requirements
        $this->assertFalse($form->validate());
        $this->assertArrayHasKey('trainerId', $form->errors);
        $this->assertArrayHasKey('userId', $form->errors);

        $form->trainerId = 'TestTrainer';
        $form->userId = 999999; // Non-existent user
        
        $this->assertFalse($form->validate());
        $this->assertArrayHasKey('userId', $form->errors); // 'exist' validator checks users table
    }

    public function testGroupDateRecordFormValidation(): void
    {
        $form = new GroupDateRecordForm();
        
        // Assert field requirements
        $this->assertFalse($form->validate());
        $this->assertArrayHasKey('group_id', $form->errors);
        $this->assertArrayHasKey('date', $form->errors);

        $form->group_id = 999999; // Non-existent group
        $form->date = 'invalid-date';
        
        $this->assertFalse($form->validate());
        $this->assertArrayHasKey('group_id', $form->errors);
        $this->assertArrayHasKey('date', $form->errors);
    }

    public function testServiceTrainerUserRecordsForAdminAndTutor(): void
    {
        // 1. Create a group
        $group = new Groups();
        $group->day = 'Monday';
        $group->time = '12:00';
        $group->name = 'Monday 12:00';
        $this->assertTrue($group->save(false));

        // 2. Create a student in that group
        $student = new Users();
        $student->first_name = 'John';
        $student->last_name = 'Doe';
        $student->email = 'john.doe@example.com';
        $student->password = 'password_hash';
        $student->contract = 'Да';
        $this->assertTrue($student->save(false));

        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-06-20 10:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        // 3. Create attendance and trainer record
        $lesson = new Lesson([
            'group_id' => $group->id,
            'lesson_number' => 1,
            'starts_at' => '2026-06-23 12:00:00',
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        $this->assertTrue($lesson->save(false));

        $attendance = new Attendance();
        $attendance->student_id = $student->id;
        $attendance->lesson_id = $lesson->id;
        $attendance->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance->save(false));

        $typingRecord = new TypingRecords();
        $typingRecord->user_id = $student->id;
        $typingRecord->group_id = $group->id;
        $typingRecord->date = '2026-06-23';
        $typingRecord->selected_trainer = 'TestTrainer';
        $typingRecord->typing_time = '10';
        $typingRecord->typing_speed = '150';
        $typingRecord->typing_accuracy = '98';
        $typingRecord->typing_typed = '25';
        $typingRecord->typed_word = '5';
        $this->assertTrue($typingRecord->save(false));

        // 4. Create an Admin actor
        $admin = new Admins();
        $admin->role = 'admin';
        $admin->email = 'admin@example.com';
        $admin->first_name = 'Admin';
        $admin->last_name = 'User';
        $admin->password = 'password_hash';
        $this->assertTrue($admin->save(false));

        // 5. Create a Tutor actor
        $tutor = new Admins();
        $tutor->role = 'tutor';
        $tutor->email = 'tutor@example.com';
        $tutor->first_name = 'Tutor';
        $tutor->last_name = 'User';
        $tutor->password = 'password_hash';
        $this->assertTrue($tutor->save(false));

        // 6. Test Admin access (unscoped/always allowed)
        $service = new AttendanceRecordsService();
        $payload = [
            'trainerId' => 'TestTrainer',
            'userId' => $student->id,
        ];
        
        $result = $service->getTrainerUserRecords($admin, $payload);
        $this->assertTrue($result['success']);
        $this->assertArrayHasKey('data', $result);
        $this->assertArrayHasKey('10', $result['data']);
        $this->assertEquals('150', $result['data']['10']['typing_speed']);
        $this->assertEquals('98', $result['data']['10']['typing_accuracy']);

        // 7. Test Tutor access (denied initially as not linked to group)
        $resultTutorDenied = $service->getTrainerUserRecords($tutor, $payload);
        $this->assertFalse($resultTutorDenied['success']);
        $this->assertSame('Доступ запрещен.', $resultTutorDenied['message']);

        // 8. Link Tutor to group
        $adminGroup = new AdminGroup();
        $adminGroup->admin_id = $tutor->id;
        $adminGroup->group_id = $group->id;
        $this->assertTrue($adminGroup->save(false));

        // 9. Test Tutor access (allowed after link)
        $resultTutorAllowed = $service->getTrainerUserRecords($tutor, $payload);
        $this->assertTrue($resultTutorAllowed['success']);
        $this->assertArrayHasKey('10', $resultTutorAllowed['data']);
    }

    public function testServiceGroupDateRecordsForAdminAndTutor(): void
    {
        // 1. Create a group
        $group = new Groups();
        $group->day = 'Tuesday';
        $group->time = '14:00';
        $group->name = 'Tuesday 14:00';
        $this->assertTrue($group->save(false));

        // 2. Create a student in that group
        $student = new Users();
        $student->first_name = 'Jane';
        $student->last_name = 'Doe';
        $student->email = 'jane.doe@example.com';
        $student->password = 'password_hash';
        $student->contract = 'Да';
        $this->assertTrue($student->save(false));

        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-06-20 10:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        // 3. Create attendance record
        $lesson = new Lesson([
            'group_id' => $group->id,
            'lesson_number' => 1,
            'starts_at' => '2026-06-23 14:00:00',
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        $this->assertTrue($lesson->save(false));

        $attendance = new Attendance();
        $attendance->student_id = $student->id;
        $attendance->lesson_id = $lesson->id;
        $attendance->status = Attendance::STATUS_PRESENT;
        $this->assertTrue($attendance->save(false));

        $typingRecord = new TypingRecords();
        $typingRecord->user_id = $student->id;
        $typingRecord->group_id = $group->id;
        $typingRecord->date = '2026-06-23';
        $typingRecord->selected_trainer = 'TestTrainer';
        $typingRecord->typing_speed = '200';
        $this->assertTrue($typingRecord->save(false));

        // 4. Create an Admin actor
        $admin = new Admins();
        $admin->role = 'admin';
        $admin->email = 'admin2@example.com';
        $admin->first_name = 'Admin';
        $admin->last_name = 'User';
        $admin->password = 'password_hash';
        $this->assertTrue($admin->save(false));

        // 5. Create a Tutor actor
        $tutor = new Admins();
        $tutor->role = 'tutor';
        $tutor->email = 'tutor2@example.com';
        $tutor->first_name = 'Tutor';
        $tutor->last_name = 'User';
        $tutor->password = 'password_hash';
        $this->assertTrue($tutor->save(false));

        // 6. Test Admin access
        $service = new AttendanceRecordsService();
        $payload = [
            'group_id' => $group->id,
            'date' => '2026-06-23',
        ];
        
        $result = $service->getGroupDateRecords($admin, $payload);
        $this->assertTrue($result['success']);
        $this->assertCount(1, $result['data']);
        $this->assertEquals($attendance->id, $result['data'][0]->id);

        // 7. Test Tutor access (denied initially)
        $resultTutorDenied = $service->getGroupDateRecords($tutor, $payload);
        $this->assertFalse($resultTutorDenied['success']);
        $this->assertSame('Доступ запрещен.', $resultTutorDenied['message']);

        // 8. Link Tutor to group
        $adminGroup = new AdminGroup();
        $adminGroup->admin_id = $tutor->id;
        $adminGroup->group_id = $group->id;
        $this->assertTrue($adminGroup->save(false));

        // 9. Test Tutor access (allowed after link)
        $resultTutorAllowed = $service->getGroupDateRecords($tutor, $payload);
        $this->assertTrue($resultTutorAllowed['success']);
        $this->assertCount(1, $resultTutorAllowed['data']);
    }

    public function testStaffAttendanceTypingRecordsKeepSeveralTrainersAndUpdateSameTrainer(): void
    {
        $group = new Groups();
        $group->day = 'Friday';
        $group->time = '18:00';
        $group->name = 'Friday 18:00';
        $this->assertTrue($group->save(false));

        $student = new Users();
        $student->first_name = 'Typing';
        $student->last_name = 'Student';
        $student->email = 'typing-student-' . uniqid('', true) . '@example.com';
        $student->password = 'password_hash';
        $student->contract = 'yes';
        $this->assertTrue($student->save(false));

        $membership = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $group->id,
            'joined_at' => '2026-08-01 00:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($membership->save(false));

        $admin = new Admins();
        $admin->role = 'admin';
        $admin->email = 'typing-admin-' . uniqid('', true) . '@example.com';
        $admin->first_name = 'Admin';
        $admin->last_name = 'Typing';
        $admin->password = 'password_hash';
        $this->assertTrue($admin->save(false));

        $service = new StaffApiService();
        $date = '2026-08-28';
        $base = [
            'user_id' => $student->id,
            'group_id' => $group->id,
            'date' => $date,
            'present' => 1,
            'absent' => 0,
            'cyberon' => 0,
        ];

        $first = $service->saveAttendance($admin, [[
            ...$base,
            'typingRecords' => [[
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
            'typingRecords' => [[
                'selected_trainer' => 'monkeyTypeRU',
                'typing_time' => '60',
                'typing_typed' => '260',
                'typing_speed' => '100',
                'typing_accuracy' => '90',
                'typed_word' => '40',
            ]],
        ]]);
        $this->assertTrue($second['success'], json_encode($second, JSON_UNESCAPED_UNICODE));

        $updatedFirst = $service->saveAttendance($admin, [[
            ...$base,
            'typingRecords' => [[
                'selected_trainer' => 'staminaRU',
                'typing_time' => '60',
                'typing_typed' => '360',
                'typing_speed' => '160',
                'typing_accuracy' => '97',
                'typed_word' => '60',
            ]],
        ]]);
        $this->assertTrue($updatedFirst['success'], json_encode($updatedFirst, JSON_UNESCAPED_UNICODE));

        $savedRecords = TypingRecords::find()
            ->where([
                'user_id' => $student->id,
                'group_id' => $group->id,
                'date' => $date,
            ])
            ->indexBy('selected_trainer')
            ->all();

        $this->assertCount(2, $savedRecords);
        $this->assertArrayHasKey('staminaRU', $savedRecords);
        $this->assertArrayHasKey('monkeyTypeRU', $savedRecords);
        $this->assertSame('160', $savedRecords['staminaRU']->typing_speed);
        $this->assertSame('360', $savedRecords['staminaRU']->typing_typed);
        $this->assertSame('100', $savedRecords['monkeyTypeRU']->typing_speed);
        $this->assertSame((int)$admin->id, (int)$savedRecords['staminaRU']->created_by_staff_id);
        $this->assertSame((int)$admin->id, (int)$savedRecords['staminaRU']->updated_by_staff_id);
        $this->assertNotNull($savedRecords['staminaRU']->updated_at);

        $savedAttendance = Attendance::find()
            ->innerJoinWith('lesson')
            ->where([
                'attendance.student_id' => $student->id,
                'lessons.group_id' => $group->id,
            ])
            ->andWhere(['like', 'lessons.starts_at', $date])
            ->one();
        $this->assertInstanceOf(Attendance::class, $savedAttendance);
        $this->assertSame((int)$admin->id, (int)$savedAttendance->created_by_staff_id);
        $this->assertSame((int)$admin->id, (int)$savedAttendance->updated_by_staff_id);
        $this->assertNotNull($savedAttendance->created_at);
        $this->assertNotNull($savedAttendance->updated_at);

        $dayResult = $service->attendanceByDate($admin, [
            'group_id' => $group->id,
            'date' => $date,
        ]);
        $this->assertTrue($dayResult['success']);
        $dayRow = $dayResult['data'][0] ?? null;
        $this->assertIsArray($dayRow);

        $dayTypingRecords = [];
        foreach ($dayRow['typingRecords'] as $typingRecord) {
            $dayTypingRecords[$typingRecord['selected_trainer']] = $typingRecord;
        }
        $this->assertCount(2, $dayTypingRecords);
        $this->assertSame('160', $dayTypingRecords['staminaRU']['typing_speed']);
        $this->assertSame('100', $dayTypingRecords['monkeyTypeRU']['typing_speed']);

        $recordResult = $service->recordSelect($admin, [
            'trainerId' => 'staminaRU',
            'userId' => $student->id,
        ]);
        $this->assertTrue($recordResult['success']);
        $this->assertEquals('160', $recordResult['data']['all']['typing_speed']);
        $this->assertEquals('97', $recordResult['data']['all']['typing_accuracy']);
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
