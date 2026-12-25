<?php

namespace backend\tests\unit;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Module;
use app\models\Users;
use backend\services\staff\LessonScheduleService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Transaction;
use yii\web\Application;

final class LessonScheduleServiceTest extends TestCase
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
            'id' => 'lesson-schedule-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'class' => \yii\db\Connection::class,
                    'dsn' => 'sqlite::memory:',
                    'charset' => 'utf8',
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'lesson-schedule-key',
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

    public function testRescheduleUpdatesSameLessonAndPreservesRelatedData(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $group = $this->createGroup();
        $this->linkTutor($tutor, $group);
        $groupModule = $this->createGroupModule($group);
        $lesson = $this->createLesson($groupModule, 1, '2026-09-01 10:00:00', '2026-09-01 11:00:00', $tutor, Lesson::STATUS_COMPLETED);

        $student = $this->createStudent();
        $attendance = new Attendance([
            'lesson_id' => (int)$lesson->id,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => 3,
        ]);
        self::assertTrue($attendance->save(false), json_encode($attendance->getErrors()));
        $homework = new Homework([
            'lesson_id' => (int)$lesson->id,
            'author_id' => (int)$tutor->id,
            'title' => 'Keep me',
            'description' => 'Keep me',
            'deadline_at' => '2026-09-10 10:00:00',
        ]);
        self::assertTrue($homework->save(false), json_encode($homework->getErrors()));
        $assignment = new HomeworkAssignment([
            'homework_id' => (int)$homework->id,
            'student_id' => (int)$student->id,
            'assigned_at' => '2026-09-01 12:00:00',
        ]);
        self::assertTrue($assignment->save(false), json_encode($assignment->getErrors()));
        $submission = new HomeworkSubmission([
            'homework_assignment_id' => (int)$assignment->id,
            'status' => HomeworkSubmission::STATUS_ACCEPTED,
            'content' => 'Work',
            'submitted_at' => '2026-09-02 12:00:00',
        ]);
        self::assertTrue($submission->save(false), json_encode($submission->getErrors()));

        $service = new LessonScheduleService();
        $result = $service->reschedule($admin, (int)$lesson->id, [
            'starts_at' => '2026-09-02T07:30:00Z',
            'ends_at' => '2026-09-02T10:30:00+02:00',
        ]);

        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        self::assertSame((int)$lesson->id, (int)$result['data']['id']);
        self::assertSame('2026-09-02T12:30:00+05:00', $result['data']['starts_at']);
        self::assertSame('2026-09-02T13:30:00+05:00', $result['data']['ends_at']);
        self::assertSame(Lesson::STATUS_SCHEDULED, $result['data']['status']);
        self::assertArrayHasKey('attendance_count', $result['data']);

        $lesson->refresh();
        self::assertSame('2026-09-02 12:30:00', $lesson->starts_at);
        self::assertSame('2026-09-02 13:30:00', $lesson->ends_at);
        self::assertSame(Lesson::STATUS_SCHEDULED, $lesson->status);
        self::assertSame(1, (int)Attendance::find()->where(['lesson_id' => (int)$lesson->id])->count());
        self::assertSame(1, (int)Homework::find()->where(['lesson_id' => (int)$lesson->id])->count());
        self::assertSame(1, (int)HomeworkSubmission::find()->where(['id' => (int)$submission->id])->count());
    }

    public function testRescheduleValidationScopeAndConflictDetection(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $otherTutor = $this->createAdmin('tutor');
        $group = $this->createGroup();
        $this->linkTutor($tutor, $group);
        $groupModule = $this->createGroupModule($group);
        $lesson = $this->createLesson($groupModule, 1, '2026-09-01 10:00:00', '2026-09-01 11:00:00', $tutor);
        $otherLesson = $this->createLesson($groupModule, 2, '2026-09-03 13:00:00', '2026-09-03 14:00:00', $tutor);

        $service = new LessonScheduleService();

        $missingStart = $service->reschedule($admin, (int)$lesson->id, ['ends_at' => '2026-09-02 11:00:00']);
        self::assertFalse($missingStart['success']);
        self::assertSame(422, $missingStart['status']);

        $invalidStart = $service->reschedule($admin, (int)$lesson->id, ['starts_at' => 'not-a-date']);
        self::assertFalse($invalidStart['success']);
        self::assertSame(422, $invalidStart['status']);

        $invalidEnds = $service->reschedule($admin, (int)$lesson->id, [
            'starts_at' => '2026-09-02 12:00:00',
            'ends_at' => '2026-09-02 11:00:00',
        ]);
        self::assertFalse($invalidEnds['success']);
        self::assertSame(422, $invalidEnds['status']);

        $invalidTutor = $service->reschedule($admin, (int)$lesson->id, [
            'starts_at' => '2026-09-02 12:00:00',
            'tutor_id' => 999999,
        ]);
        self::assertFalse($invalidTutor['success']);
        self::assertSame(422, $invalidTutor['status']);

        $denied = $service->reschedule($otherTutor, (int)$lesson->id, [
            'starts_at' => '2026-09-02 12:00:00',
        ]);
        self::assertFalse($denied['success']);
        self::assertSame(403, $denied['status']);

        $allowed = $service->reschedule($tutor, (int)$lesson->id, [
            'starts_at' => '2026-09-02 12:00:00',
            'ends_at' => '2026-09-02 12:45:00',
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($allowed['success'], json_encode($allowed, JSON_UNESCAPED_UNICODE));

        $conflict = $service->reschedule($admin, (int)$lesson->id, [
            'starts_at' => '2026-09-03 12:45:00',
            'ends_at' => '2026-09-03 13:15:00',
        ]);
        self::assertFalse($conflict['success']);
        self::assertSame(409, $conflict['status']);
        self::assertSame('conflict', $conflict['code']);

        $notFound = $service->reschedule($admin, 999999, ['starts_at' => '2026-09-02 12:00:00']);
        self::assertFalse($notFound['success']);
        self::assertSame(404, $notFound['status']);

        self::assertNotNull(Lesson::findOne((int)$otherLesson->id));
    }

    public function testBulkCancelUpdatesStatusAndPreservesHistory(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $otherTutor = $this->createAdmin('tutor');
        $group = $this->createGroup();
        $this->linkTutor($tutor, $group);
        $groupModule = $this->createGroupModule($group);
        $lessonOne = $this->createLesson($groupModule, 1, '2026-09-01 10:00:00', '2026-09-01 11:00:00', $tutor);
        $lessonTwo = $this->createLesson($groupModule, 2, '2026-09-02 10:00:00', '2026-09-02 11:00:00', $tutor);

        $student = $this->createStudent();
        $attendance = new Attendance([
            'lesson_id' => (int)$lessonOne->id,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
        ]);
        self::assertTrue($attendance->save(false));
        $homework = new Homework([
            'lesson_id' => (int)$lessonOne->id,
            'author_id' => (int)$tutor->id,
            'title' => 'Homework preserved',
            'description' => 'Description',
        ]);
        self::assertTrue($homework->save(false));

        $service = new LessonScheduleService();

        $empty = $service->cancelLessons($admin, [], 'reason');
        self::assertFalse($empty['success']);
        self::assertSame(422, $empty['status']);

        $denied = $service->cancelLessons($otherTutor, [(int)$lessonOne->id], 'reason');
        self::assertFalse($denied['success']);
        self::assertSame(403, $denied['status']);

        $missing = $service->cancelLessons($admin, [(int)$lessonOne->id, 999999], 'reason');
        self::assertFalse($missing['success']);
        self::assertSame(404, $missing['status']);

        $result = $service->cancelLessons($tutor, [(int)$lessonOne->id, (int)$lessonTwo->id], 'Праздник');
        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        self::assertSame(2, $result['count']);
        self::assertSame([(int)$lessonOne->id, (int)$lessonTwo->id], $result['ids']);

        $lessonOne->refresh();
        $lessonTwo->refresh();
        self::assertSame(Lesson::STATUS_CANCELLED, $lessonOne->status);
        self::assertSame(Lesson::STATUS_CANCELLED, $lessonTwo->status);
        self::assertSame(1, (int)Attendance::find()->where(['lesson_id' => (int)$lessonOne->id])->count());
        self::assertSame(1, (int)Homework::find()->where(['lesson_id' => (int)$lessonOne->id])->count());
    }

    private function createAdmin(string $role): Admins
    {
        $email = $role . '_' . bin2hex(random_bytes(4)) . '@test.local';
        $admin = new Admins([
            'email' => $email,
            'email_normalized' => $email,
            'first_name' => 'Staff',
            'last_name' => ucfirst($role),
            'role' => $role,
            'password' => Yii::$app->security->generatePasswordHash('Secret123!'),
        ]);
        self::assertTrue($admin->save(false), json_encode($admin->getErrors()));

        return $admin;
    }

    private function createGroup(): Groups
    {
        $group = new Groups(['name' => 'Group ' . bin2hex(random_bytes(3)), 'day' => 'Mon', 'time' => '10:00']);
        self::assertTrue($group->save(false), json_encode($group->getErrors()));

        return $group;
    }

    private function linkTutor(Admins $tutor, Groups $group): void
    {
        $link = new AdminGroup(['admin_id' => (int)$tutor->id, 'group_id' => (int)$group->id]);
        self::assertTrue($link->save(false), json_encode($link->getErrors()));
    }

    private function createGroupModule(Groups $group): GroupModule
    {
        $module = new Module(['name' => 'Module ' . bin2hex(random_bytes(3)), 'lessons_count' => 8]);
        self::assertTrue($module->save(false), json_encode($module->getErrors()));
        $groupModule = new GroupModule([
            'group_id' => (int)$group->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors()));

        return $groupModule;
    }

    private function createLesson(
        GroupModule $groupModule,
        int $number,
        string $startsAt,
        string $endsAt,
        Admins $tutor,
        string $status = Lesson::STATUS_SCHEDULED
    ): Lesson {
        $lesson = new Lesson([
            'group_module_id' => (int)$groupModule->id,
            'lesson_number' => $number,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'tutor_id' => (int)$tutor->id,
            'status' => $status,
        ]);
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors()));

        return $lesson;
    }

    private function createStudent(): Users
    {
        $email = 'student_' . bin2hex(random_bytes(4)) . '@test.local';
        $student = new Users([
            'first_name' => 'Student',
            'last_name' => 'Test',
            'email' => $email,
            'email_normalized' => $email,
            'password' => Yii::$app->security->generatePasswordHash('Secret123!'),
            'status' => 'active',
        ]);
        self::assertTrue($student->save(false), json_encode($student->getErrors()));

        return $student;
    }

    private static function createSchema(): void
    {
        Yii::$app->db->createCommand("
            CREATE TABLE admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT,
                email_normalized TEXT,
                first_name TEXT,
                last_name TEXT,
                password TEXT,
                role TEXT,
                birthdate TEXT,
                last_visit TEXT,
                online INTEGER DEFAULT 0,
                avatar TEXT,
                totp_secret TEXT NULL,
                totp_enabled INTEGER NOT NULL DEFAULT 0,
                totp_recovery_codes TEXT NULL,
                totp_enabled_at TEXT NULL
            );

            CREATE TABLE admin_group (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                admin_id INTEGER NOT NULL,
                group_id INTEGER NOT NULL
            );

            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name TEXT,
                last_name TEXT,
                email TEXT,
                email_normalized TEXT,
                password TEXT,
                birthdate TEXT,
                last_visit TEXT,
                contract TEXT,
                status TEXT,
                full_name_of_parents TEXT,
                phone_number TEXT,
                avatar TEXT
            );

            CREATE TABLE groups (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT,
                day TEXT,
                time TEXT,
                description TEXT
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
                group_module_id INTEGER NOT NULL,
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
                updated_at TEXT NULL
            );

            CREATE TABLE homeworks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                lesson_id INTEGER NOT NULL,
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
                created_at TEXT NULL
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
                updated_at TEXT NULL
            );
        ")->execute();
    }
}
