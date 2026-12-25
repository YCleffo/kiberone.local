<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\Application;
use yii\db\Transaction;
use app\models\Admins;
use app\models\Users;
use app\models\Groups;
use app\models\Module;
use app\models\GroupModule;
use app\models\Lesson;
use app\models\Attendance;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\StudentGroupMembership;
use backend\services\staff\StaffApiService;
use backend\serializers\StaffDomainSerializer;

final class EducationalDomainBusinessScenariosTest extends TestCase
{
    private static ?\yii\base\Application $previousApplication = null;
    private ?Transaction $transaction = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$previousApplication = Yii::$app;

        $_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index-test.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $root = dirname(__DIR__, 3);
        $common = require $root . '/common/config/main.php';

        $config = array_replace_recursive($common, [
            'id' => 'educational-domain-scenarios-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'class' => \yii\db\Connection::class,
                    'dsn' => 'sqlite::memory:',
                    'charset' => 'utf8',
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'edu-scenarios-key',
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

        self::createSchema();
    }

    private static function createSchema(): void
    {
        $db = Yii::$app->db;

        $db->createCommand("
            CREATE TABLE admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT,
                role TEXT,
                first_name TEXT,
                last_name TEXT,
                password TEXT,
                avatar TEXT,
                birthdate TEXT,
                last_visit TEXT,
                online INTEGER DEFAULT 0
            );

            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name TEXT,
                last_name TEXT,
                email TEXT,
                password TEXT,
                birthdate TEXT,
                level TEXT,
                last_visit TEXT,
                contract TEXT,
                status TEXT,
                full_name_of_parents TEXT,
                phone_number TEXT
            );

            CREATE TABLE groups (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT,
                day TEXT,
                time TEXT,
                description TEXT
            );

            CREATE TABLE student_group_memberships (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                student_id INTEGER NOT NULL,
                group_id INTEGER NOT NULL,
                joined_at TEXT NOT NULL,
                left_at TEXT NULL,
                status TEXT NOT NULL DEFAULT 'active',
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE modules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                description TEXT,
                lessons_count INTEGER NOT NULL DEFAULT 8,
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE group_modules (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                module_id INTEGER NOT NULL,
                position INTEGER NOT NULL DEFAULT 1,
                status TEXT NOT NULL DEFAULT 'planned',
                started_at TEXT NULL,
                finished_at TEXT NULL,
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE lessons (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                group_module_id INTEGER NULL,
                lesson_number INTEGER NOT NULL,
                starts_at TEXT NOT NULL,
                ends_at TEXT NULL,
                tutor_id INTEGER NULL,
                status TEXT NOT NULL DEFAULT 'scheduled',
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE attendance (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lesson_id INTEGER NOT NULL,
                student_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'present',
                additional_cyberon INTEGER DEFAULT 0,
                penalty INTEGER DEFAULT 0,
                penalty_count INTEGER DEFAULT 0,
                cyberon INTEGER DEFAULT 0,
                counts_in_balance INTEGER DEFAULT 1,
                restorative INTEGER DEFAULT 0,
                comment TEXT NULL,
                created_by_staff_id INTEGER NULL,
                updated_by_staff_id INTEGER NULL,
                created_at TEXT NULL,
                updated_at TEXT NULL,
                CONSTRAINT uq_attendance_lesson_student UNIQUE (lesson_id, student_id)
            );

            CREATE TABLE homeworks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lesson_id INTEGER NOT NULL,
                group_module_id INTEGER NOT NULL,
                author_id INTEGER NULL,
                title TEXT NOT NULL,
                description TEXT NULL,
                deadline_at TEXT NULL,
                created_at TEXT NULL,
                updated_at TEXT NULL
            );

            CREATE TABLE homework_assignments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                homework_id INTEGER NOT NULL,
                student_id INTEGER NOT NULL,
                assigned_at TEXT NOT NULL,
                created_at TEXT NULL,
                CONSTRAINT uq_hw_assign_student UNIQUE (homework_id, student_id)
            );

            CREATE TABLE homework_submissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                homework_assignment_id INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'submitted',
                content TEXT NULL,
                tutor_comment TEXT NULL,
                submitted_at TEXT NULL,
                checked_at TEXT NULL,
                created_at TEXT NULL,
                updated_at TEXT NULL,
                CONSTRAINT uq_homework_submissions_assignment UNIQUE (homework_assignment_id)
            );
        ")->execute();
    }

    public static function tearDownAfterClass(): void
    {
        Yii::$app = self::$previousApplication;
        self::$previousApplication = null;
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->transaction = Yii::$app->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->transaction !== null && $this->transaction->isActive) {
            $this->transaction->rollBack();
        }
        parent::tearDown();
    }

    public function testScenario1StudentTransferPreservesHistoryAndIsolatesAssignments(): void
    {
        $admin = new Admins(['email' => 'admin_' . uniqid() . '@test.com', 'role' => 'admin', 'first_name' => 'Ad', 'last_name' => 'Min', 'password' => 'hash']);
        $this->assertTrue($admin->save(false));

        // Group A and Group B
        $groupA = new Groups(['name' => 'Group A', 'day' => 'Mon', 'time' => '10:00']);
        $this->assertTrue($groupA->save(false));

        $groupB = new Groups(['name' => 'Group B', 'day' => 'Tue', 'time' => '14:00']);
        $this->assertTrue($groupB->save(false));

        // Module Python
        $pythonModule = new Module(['name' => 'Python', 'lessons_count' => 8]);
        $this->assertTrue($pythonModule->save(false));

        $gmA = new GroupModule(['group_id' => $groupA->id, 'module_id' => $pythonModule->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gmA->save(false));

        $gmB = new GroupModule(['group_id' => $groupB->id, 'module_id' => $pythonModule->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gmB->save(false));

        // Student joins Group A on 2026-01-01
        $student = new Users(['first_name' => 'Alice', 'last_name' => 'Smith', 'email' => 'alice_' . uniqid() . '@test.com', 'password' => 'hash', 'contract' => 'yes']);
        $this->assertTrue($student->save(false));

        $memA = new StudentGroupMembership([
            'student_id' => $student->id,
            'group_id' => $groupA->id,
            'joined_at' => '2026-01-01 00:00:00',
            'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        $this->assertTrue($memA->save(false));

        // Group A lessons 1, 2, 3
        $lessonA1 = new Lesson(['group_id' => $groupA->id, 'group_module_id' => $gmA->id, 'lesson_number' => 1, 'starts_at' => '2026-01-10 10:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lessonA1->save(false));

        $lessonA2 = new Lesson(['group_id' => $groupA->id, 'group_module_id' => $gmA->id, 'lesson_number' => 2, 'starts_at' => '2026-01-17 10:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lessonA2->save(false));

        $lessonA3 = new Lesson(['group_id' => $groupA->id, 'group_module_id' => $gmA->id, 'lesson_number' => 3, 'starts_at' => '2026-01-24 10:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lessonA3->save(false));

        // Attendance for lesson 1
        $attA1 = new Attendance(['lesson_id' => $lessonA1->id, 'student_id' => $student->id, 'status' => Attendance::STATUS_PRESENT, 'cyberon' => 5]);
        $this->assertTrue($attA1->save(false));

        // Homework for lesson 2 with assignment
        $hwA2 = new Homework(['lesson_id' => $lessonA2->id, 'group_module_id' => $gmA->id, 'author_id' => $admin->id, 'title' => 'Python Basics HW']);
        $this->assertTrue($hwA2->save(false));

        $hwAssignA2 = new HomeworkAssignment(['homework_id' => $hwA2->id, 'student_id' => $student->id, 'assigned_at' => '2026-01-17 12:00:00']);
        $this->assertTrue($hwAssignA2->save(false));

        $submissionA2 = new HomeworkSubmission([
            'homework_assignment_id' => $hwAssignA2->id,
            'status' => HomeworkSubmission::STATUS_ACCEPTED,
            'content' => 'print("hello world")',
            'submitted_at' => '2026-01-18 10:00:00',
        ]);
        $this->assertTrue($submissionA2->save(false));

        // In Group B, an old homework was created on 2026-01-15
        $lessonB1 = new Lesson(['group_id' => $groupB->id, 'group_module_id' => $gmB->id, 'lesson_number' => 1, 'starts_at' => '2026-01-15 14:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lessonB1->save(false));

        $hwB1 = new Homework(['lesson_id' => $lessonB1->id, 'group_module_id' => $gmB->id, 'author_id' => $admin->id, 'title' => 'Group B Old HW']);
        $this->assertTrue($hwB1->save(false));

        // Now transfer student from Group A to Group B
        $staffService = new StaffApiService();
        $transferResult = $staffService->transferStudent($admin, (int)$student->id, (int)$groupB->id);
        $this->assertTrue($transferResult['success'], json_encode($transferResult));

        // Check active membership
        $student->refresh();
        $this->assertEquals((int)$groupB->id, (int)$student->activeMembership->group_id);

        // Check old membership
        $memA->refresh();
        $this->assertEquals(StudentGroupMembership::STATUS_TRANSFERRED, $memA->status);
        $this->assertNotNull($memA->left_at);

        // Verify historical attendance and homework for Group A still intact
        $this->assertEquals(1, Attendance::find()->where(['lesson_id' => $lessonA1->id, 'student_id' => $student->id])->count());
        $this->assertEquals(1, HomeworkAssignment::find()->where(['homework_id' => $hwA2->id, 'student_id' => $student->id])->count());
        $this->assertEquals(1, HomeworkSubmission::find()->where(['homework_assignment_id' => $hwAssignA2->id])->count());

        // Verify student does NOT have old homework from Group B (hwB1)
        $this->assertEquals(0, HomeworkAssignment::find()->where(['homework_id' => $hwB1->id, 'student_id' => $student->id])->count());

        $now = time();
        // Now a new lesson is conducted in Group B
        $lessonB2 = new Lesson([
            'group_id' => $groupB->id,
            'group_module_id' => $gmB->id,
            'lesson_number' => 2,
            'starts_at' => date('Y-m-d H:i:s', $now + 3600),
            'status' => Lesson::STATUS_COMPLETED,
        ]);
        $this->assertTrue($lessonB2->save(false));

        // Eligible students for lessonB2 should include our transferred student
        $eligibleB2 = $lessonB2->getEligibleStudentsQuery()->all();
        $eligibleIdsB2 = array_map(fn(\app\models\Users $u): int => (int)$u->id, $eligibleB2);
        $this->assertContains((int)$student->id, $eligibleIdsB2);

        // However, a new lesson in Group A must NOT include our student
        $lessonA4 = new Lesson([
            'group_id' => $groupA->id,
            'group_module_id' => $gmA->id,
            'lesson_number' => 4,
            'starts_at' => date('Y-m-d H:i:s', $now + 7200),
            'status' => Lesson::STATUS_COMPLETED,
        ]);
        $this->assertTrue($lessonA4->save(false));

        $eligibleA4 = $lessonA4->getEligibleStudentsQuery()->all();
        $eligibleIdsA4 = array_map(fn(\app\models\Users $u): int => (int)$u->id, $eligibleA4);
        $this->assertNotContains((int)$student->id, $eligibleIdsA4);
    }

    public function testScenario2OneModuleSharedBetweenGroupsWithDifferentProgress(): void
    {
        $python = new Module(['name' => 'Python Core', 'lessons_count' => 8]);
        $this->assertTrue($python->save(false));

        $groupA = new Groups(['name' => 'Group Alpha', 'day' => 'Sat', 'time' => '10:00']);
        $this->assertTrue($groupA->save(false));

        $groupB = new Groups(['name' => 'Group Beta', 'day' => 'Sun', 'time' => '10:00']);
        $this->assertTrue($groupB->save(false));

        $gmA = new GroupModule(['group_id' => $groupA->id, 'module_id' => $python->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gmA->save(false));

        $gmB = new GroupModule(['group_id' => $groupB->id, 'module_id' => $python->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gmB->save(false));

        // Single module ID
        $this->assertEquals($gmA->module_id, $gmB->module_id);
        $this->assertNotEquals($gmA->id, $gmB->id);

        // Group A completes 3 lessons
        for ($i = 1; $i <= 3; $i++) {
            $l = new Lesson(['group_id' => $groupA->id, 'group_module_id' => $gmA->id, 'lesson_number' => $i, 'starts_at' => "2026-03-0{$i} 10:00:00", 'status' => Lesson::STATUS_COMPLETED]);
            $this->assertTrue($l->save(false));
        }

        // Group B completes 1 lesson
        $lB = new Lesson(['group_id' => $groupB->id, 'group_module_id' => $gmB->id, 'lesson_number' => 1, 'starts_at' => '2026-03-01 10:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lB->save(false));

        $this->assertEquals(3, $gmA->getCompletedLessonsCount());
        $this->assertEquals(1, $gmB->getCompletedLessonsCount());
        $this->assertEquals(8, $gmA->getTotalLessonsCount());
        $this->assertEquals(8, $gmB->getTotalLessonsCount());
    }

    public function testScenario3ProgressComputedFromLessonsWithoutManualCounters(): void
    {
        $module = new Module(['name' => 'Robotics', 'lessons_count' => 8]);
        $this->assertTrue($module->save(false));

        $group = new Groups(['name' => 'Robo Group', 'day' => 'Wed', 'time' => '16:00']);
        $this->assertTrue($group->save(false));

        $gm = new GroupModule(['group_id' => $group->id, 'module_id' => $module->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gm->save(false));

        $this->assertEquals(0, $gm->getCompletedLessonsCount());

        // Create 4 completed lessons and 1 scheduled
        for ($i = 1; $i <= 4; $i++) {
            $l = new Lesson(['group_id' => $group->id, 'group_module_id' => $gm->id, 'lesson_number' => $i, 'starts_at' => "2026-04-0{$i} 16:00:00", 'status' => Lesson::STATUS_COMPLETED]);
            $this->assertTrue($l->save(false));
        }

        $scheduled = new Lesson(['group_id' => $group->id, 'group_module_id' => $gm->id, 'lesson_number' => 5, 'starts_at' => '2026-04-10 16:00:00', 'status' => Lesson::STATUS_SCHEDULED]);
        $this->assertTrue($scheduled->save(false));

        // Completed must be 4 out of 8
        $this->assertEquals(4, $gm->getCompletedLessonsCount());
        $this->assertEquals(8, $gm->getTotalLessonsCount());
    }

    public function testScenario4UniqueAttendancePerStudentPerLesson(): void
    {
        $group = new Groups(['name' => 'Unique Att Group', 'day' => 'Thu', 'time' => '15:00']);
        $this->assertTrue($group->save(false));

        $student = new Users(['first_name' => 'Bob', 'last_name' => 'Smith', 'email' => 'bob_' . uniqid() . '@test.com', 'password' => 'hash']);
        $this->assertTrue($student->save(false));

        $lesson = new Lesson(['group_id' => $group->id, 'lesson_number' => 1, 'starts_at' => '2026-05-01 15:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lesson->save(false));

        $att1 = new Attendance(['lesson_id' => $lesson->id, 'student_id' => $student->id, 'status' => Attendance::STATUS_PRESENT]);
        $this->assertTrue($att1->save(false));

        $att2 = new Attendance(['lesson_id' => $lesson->id, 'student_id' => $student->id, 'status' => Attendance::STATUS_ABSENT]);

        $this->expectException(\yii\db\Exception::class);
        $att2->save(false); // Triggers DB UNIQUE constraint
    }

    public function testScenario5UniqueHomeworkAssignmentPerStudent(): void
    {
        $group = new Groups(['name' => 'Unique Assign Group', 'day' => 'Fri', 'time' => '17:00']);
        $this->assertTrue($group->save(false));

        $student = new Users(['first_name' => 'Charlie', 'last_name' => 'Brown', 'email' => 'charlie_' . uniqid() . '@test.com', 'password' => 'hash']);
        $this->assertTrue($student->save(false));

        $module = new Module(['name' => 'Web Dev', 'lessons_count' => 6]);
        $this->assertTrue($module->save(false));

        $gm = new GroupModule(['group_id' => $group->id, 'module_id' => $module->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gm->save(false));

        $lesson = new Lesson(['group_id' => $group->id, 'group_module_id' => $gm->id, 'lesson_number' => 1, 'starts_at' => '2026-05-05 17:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lesson->save(false));

        $hw = new Homework(['lesson_id' => $lesson->id, 'group_module_id' => $gm->id, 'title' => 'HTML HW']);
        $this->assertTrue($hw->save(false));

        $assign1 = new HomeworkAssignment(['homework_id' => $hw->id, 'student_id' => $student->id, 'assigned_at' => date('Y-m-d H:i:s')]);
        $this->assertTrue($assign1->save(false));

        $assign2 = new HomeworkAssignment(['homework_id' => $hw->id, 'student_id' => $student->id, 'assigned_at' => date('Y-m-d H:i:s')]);

        $this->expectException(\yii\db\Exception::class);
        $assign2->save(false); // Triggers DB UNIQUE constraint
    }

    public function testScenario6UniqueHomeworkSubmissionRequiresAssignment(): void
    {
        $group = new Groups(['name' => 'Submission Group', 'day' => 'Sat', 'time' => '11:00']);
        $this->assertTrue($group->save(false));

        $student = new Users(['first_name' => 'Diana', 'last_name' => 'Prince', 'email' => 'diana_' . uniqid() . '@test.com', 'password' => 'hash']);
        $this->assertTrue($student->save(false));

        $module = new Module(['name' => 'CSS', 'lessons_count' => 4]);
        $this->assertTrue($module->save(false));

        $gm = new GroupModule(['group_id' => $group->id, 'module_id' => $module->id, 'position' => 1, 'status' => GroupModule::STATUS_ACTIVE]);
        $this->assertTrue($gm->save(false));

        $lesson = new Lesson(['group_id' => $group->id, 'group_module_id' => $gm->id, 'lesson_number' => 1, 'starts_at' => '2026-05-10 11:00:00', 'status' => Lesson::STATUS_COMPLETED]);
        $this->assertTrue($lesson->save(false));

        $hw = new Homework(['lesson_id' => $lesson->id, 'group_module_id' => $gm->id, 'title' => 'CSS Flexbox HW']);
        $this->assertTrue($hw->save(false));

        // Submitting without assignment must fail validation
        $subWithoutAssign = new HomeworkSubmission([
            'status' => HomeworkSubmission::STATUS_SUBMITTED,
            'content' => 'My solution',
        ]);
        $this->assertFalse($subWithoutAssign->validate());
        $this->assertArrayHasKey('homework_assignment_id', $subWithoutAssign->getErrors());

        // Assign to student
        $assign = new HomeworkAssignment(['homework_id' => $hw->id, 'student_id' => $student->id, 'assigned_at' => date('Y-m-d H:i:s')]);
        $this->assertTrue($assign->save(false));

        // Now validation passes
        $subWithoutAssign->homework_assignment_id = $assign->id;
        $this->assertTrue($subWithoutAssign->validate());
        $this->assertTrue($subWithoutAssign->save(false));
        $this->assertSame($subWithoutAssign->id, $assign->submission->id);

        // Duplicate submission triggers UNIQUE constraint
        $sub2 = new HomeworkSubmission([
            'homework_assignment_id' => $assign->id,
            'status' => HomeworkSubmission::STATUS_SUBMITTED,
            'content' => 'Duplicate solution',
        ]);

        $this->expectException(\yii\db\Exception::class);
        $sub2->save(false);
    }

    public function testModuleProgressCountsCompletedLessonsAndAutoCompletes(): void
    {
        $admin = new Admins(['email' => 'admin_' . uniqid() . '@test.com', 'role' => 'admin', 'first_name' => 'Ad', 'last_name' => 'Min', 'password' => 'hash']);
        $this->assertTrue($admin->save(false));

        $group = new Groups(['name' => 'Progress Group', 'day' => 'Mon', 'time' => '10:00']);
        $this->assertTrue($group->save(false));

        $module = new Module(['name' => 'Progress Module', 'lessons_count' => 2]);
        $this->assertTrue($module->save(false));

        $gm = new GroupModule([
            'group_id' => $group->id,
            'module_id' => $module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        $this->assertTrue($gm->save(false));

        $lesson1 = new Lesson([
            'group_id' => $group->id,
            'group_module_id' => $gm->id,
            'lesson_number' => 1,
            'starts_at' => '2026-06-01 10:00:00',
            'status' => Lesson::STATUS_COMPLETED,
        ]);
        $this->assertTrue($lesson1->save(false));

        $lesson2 = new Lesson([
            'group_id' => $group->id,
            'group_module_id' => $gm->id,
            'lesson_number' => 2,
            'starts_at' => '2026-06-08 10:00:00',
            'status' => Lesson::STATUS_COMPLETED,
        ]);
        $this->assertTrue($lesson2->save(false));

        $homework = new Homework([
            'lesson_id' => $lesson1->id,
            'group_module_id' => $gm->id,
            'author_id' => $admin->id,
            'title' => 'Module HW',
        ]);
        $this->assertTrue($homework->save(false));

        $serialized = StaffDomainSerializer::groupModule($gm);
        $this->assertSame(2, $serialized['completed_lessons']);
        $this->assertSame(2, $serialized['total_lessons']);
        $this->assertSame(100, $serialized['progress']);
        $this->assertSame(2, $serialized['lessons_created']);
        $this->assertSame(1, $serialized['homework_count']);
        $this->assertSame(3, $serialized['next_lesson_number']);

        $lessonSerialized = StaffDomainSerializer::lesson($lesson1, [
            'attendance_count' => 3,
            'present_count' => 2,
            'absent_count' => 1,
            'homework_count' => 1,
        ]);
        $this->assertSame(3, $lessonSerialized['attendance_count']);
        $this->assertSame(2, $lessonSerialized['present_count']);
        $this->assertSame(1, $lessonSerialized['absent_count']);
        $this->assertSame(1, $lessonSerialized['homework_count']);

        $this->assertTrue($gm->syncStatusFromProgress());
        $this->assertSame(GroupModule::STATUS_COMPLETED, $gm->status);
        $this->assertNotEmpty($gm->finished_at);
        $this->assertFalse($gm->syncStatusFromProgress());
    }
}
