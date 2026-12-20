<?php

namespace backend\tests\unit;

use app\models\AdminNotifications;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Module;
use app\models\ParentStudent;
use app\models\Parents;
use app\models\Users;
use backend\services\notifications\HomeworkNotificationService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Transaction;
use yii\web\Application;

final class HomeworkNotificationsTest extends TestCase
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
            'id' => 'homework-notifications-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'class' => \yii\db\Connection::class,
                    'dsn' => 'sqlite::memory:',
                    'charset' => 'utf8',
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'homework-notifications-key',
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
                    'identityClass' => \app\models\Admins::class,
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

    public function testHomeworkCreatedNotificationsForStudentAndLinkedParents(): void
    {
        [$student, $parent, $lesson, $homework] = $this->createHomeworkFixture();
        $service = new HomeworkNotificationService();

        $summary = $service->notifyHomeworkCreated($homework, $lesson, [(int)$student->id]);

        self::assertSame(1, $summary['students']);
        self::assertSame(1, $summary['parents']);

        $studentNotification = AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_CREATED,
                'recipient_type' => AdminNotifications::RECIPIENT_STUDENT,
                'recipient_id' => (int)$student->id,
            ])
            ->one();
        self::assertInstanceOf(AdminNotifications::class, $studentNotification);
        $payload = $studentNotification->getPayloadData();
        self::assertSame((int)$homework->id, (int)$payload['homework_id']);
        self::assertSame($homework->title, $payload['title']);
        self::assertSame(\backend\components\ApiDateTime::iso($homework->deadline_at), $payload['deadline_at']);
        self::assertSame((int)$lesson->id, (int)$payload['lesson_id']);
        self::assertSame((int)$lesson->group_module_id, (int)$payload['group_module_id']);

        $parentNotification = AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_CREATED,
                'recipient_type' => AdminNotifications::RECIPIENT_PARENT,
                'recipient_id' => (int)$parent->id,
            ])
            ->one();
        self::assertInstanceOf(AdminNotifications::class, $parentNotification);
        $parentPayload = $parentNotification->getPayloadData();
        self::assertSame((int)$homework->id, (int)$parentPayload['homework_id']);
        self::assertSame((int)$student->id, (int)$parentPayload['student_id']);
        self::assertNotSame('', (string)$parentPayload['student_name']);
    }

    public function testHomeworkCheckedNotificationIsSentOnlyOnChanges(): void
    {
        [$student, $parent, $lesson, $homework] = $this->createHomeworkFixture();
        $assignment = HomeworkAssignment::findOne(['homework_id' => (int)$homework->id, 'student_id' => (int)$student->id]);
        self::assertInstanceOf(HomeworkAssignment::class, $assignment);

        $submission = new HomeworkSubmission([
            'homework_assignment_id' => (int)$assignment->id,
            'status' => HomeworkSubmission::STATUS_SUBMITTED,
            'content' => 'Answer',
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($submission->save(false), json_encode($submission->getErrors()));

        $service = new HomeworkNotificationService();
        $first = $service->notifyHomeworkChecked($submission, HomeworkSubmission::STATUS_ACCEPTED, 'Отлично');
        self::assertSame(1, $first['students']);
        self::assertSame(1, $first['parents']);

        $studentNotification = AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_CHECKED,
                'recipient_type' => AdminNotifications::RECIPIENT_STUDENT,
                'recipient_id' => (int)$student->id,
            ])
            ->one();
        self::assertInstanceOf(AdminNotifications::class, $studentNotification);
        $payload = $studentNotification->getPayloadData();
        self::assertSame((int)$homework->id, (int)$payload['homework_id']);
        self::assertSame(HomeworkSubmission::STATUS_ACCEPTED, $payload['status']);
        self::assertSame('Отлично', $payload['tutor_comment']);
        self::assertSame((int)$submission->id, (int)$payload['submission_id']);

        $second = $service->notifyHomeworkChecked($submission, HomeworkSubmission::STATUS_ACCEPTED, 'Отлично');
        self::assertSame(0, $second['students']);
        self::assertSame(0, $second['parents']);
        self::assertSame(2, $second['skipped']);
        self::assertSame(1, (int)AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_CHECKED,
                'recipient_type' => AdminNotifications::RECIPIENT_STUDENT,
                'recipient_id' => (int)$student->id,
            ])
            ->count());

        $third = $service->notifyHomeworkChecked($submission, HomeworkSubmission::STATUS_REVISION_REQUIRED, 'Исправьте');
        self::assertSame(1, $third['students']);
        self::assertSame(1, $third['parents']);
        self::assertSame(2, (int)AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_CHECKED,
                'recipient_type' => AdminNotifications::RECIPIENT_PARENT,
                'recipient_id' => (int)$parent->id,
            ])
            ->count());
    }

    public function testDeadlineRemindersAreSentOnceAndSkipAcceptedSubmissions(): void
    {
        [$student, $parent, $lesson, $homework] = $this->createHomeworkFixture();

        $otherStudent = $this->createStudent('Accepted');
        $otherAssignment = new HomeworkAssignment([
            'homework_id' => (int)$homework->id,
            'student_id' => (int)$otherStudent->id,
            'assigned_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($otherAssignment->save(false), json_encode($otherAssignment->getErrors()));
        $accepted = new HomeworkSubmission([
            'homework_assignment_id' => (int)$otherAssignment->id,
            'status' => HomeworkSubmission::STATUS_ACCEPTED,
            'content' => 'Done',
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($accepted->save(false), json_encode($accepted->getErrors()));

        $service = new HomeworkNotificationService();
        $first = $service->sendDeadlineReminders(24);
        self::assertSame(1, $first['scanned']);
        self::assertSame(1, $first['created_students']);
        self::assertSame(1, $first['created_parents']);
        self::assertSame(2, $first['created']);

        $studentNotification = AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                'recipient_type' => AdminNotifications::RECIPIENT_STUDENT,
                'recipient_id' => (int)$student->id,
            ])
            ->one();
        self::assertInstanceOf(AdminNotifications::class, $studentNotification);
        $payload = $studentNotification->getPayloadData();
        self::assertSame((int)$homework->id, (int)$payload['homework_id']);
        self::assertSame((int)$lesson->id, (int)$payload['lesson_id']);
        self::assertSame((int)$lesson->group_module_id, (int)$payload['group_module_id']);

        $parentNotification = AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                'recipient_type' => AdminNotifications::RECIPIENT_PARENT,
                'recipient_id' => (int)$parent->id,
            ])
            ->one();
        self::assertInstanceOf(AdminNotifications::class, $parentNotification);
        $parentPayload = $parentNotification->getPayloadData();
        self::assertSame((int)$student->id, (int)$parentPayload['student_id']);
        self::assertSame(0, (int)AdminNotifications::find()
            ->where([
                'type' => AdminNotifications::TYPE_HOMEWORK_DEADLINE,
                'recipient_type' => AdminNotifications::RECIPIENT_STUDENT,
                'recipient_id' => (int)$otherStudent->id,
            ])
            ->count());

        $second = $service->sendDeadlineReminders(24);
        self::assertSame(1, $second['scanned']);
        self::assertSame(0, $second['created']);
        self::assertSame(2, $second['skipped_duplicates']);
        self::assertSame(2, (int)AdminNotifications::find()
            ->where(['type' => AdminNotifications::TYPE_HOMEWORK_DEADLINE])
            ->count());
    }

    public function testPushHelpersAndDedupeHelper(): void
    {
        $student = $this->createStudent('Helper');

        self::assertSame(1, AdminNotifications::pushForStudents(
            [(int)$student->id],
            AdminNotifications::TYPE_HOMEWORK_CREATED,
            ['homework_id' => 500]
        ));
        self::assertTrue(AdminNotifications::existsForRecipient(
            AdminNotifications::TYPE_HOMEWORK_CREATED,
            AdminNotifications::RECIPIENT_STUDENT,
            (int)$student->id,
            ['homework_id' => 500]
        ));
        self::assertFalse(AdminNotifications::existsForRecipient(
            AdminNotifications::TYPE_HOMEWORK_CREATED,
            AdminNotifications::RECIPIENT_STUDENT,
            (int)$student->id,
            ['homework_id' => 501]
        ));
    }

    /**
     * @return array{0:Users,1:Parents,2:Lesson,3:Homework}
     */
    private function createHomeworkFixture(): array
    {
        $student = $this->createStudent('Student');
        $parent = new Parents([
            'first_name' => 'Parent',
            'last_name' => 'Test',
            'email' => 'parent_' . bin2hex(random_bytes(4)) . '@test.local',
            'email_normalized' => 'parent_' . bin2hex(random_bytes(4)) . '@test.local',
            'password' => Yii::$app->security->generatePasswordHash('Secret123!'),
            'status' => 'active',
        ]);
        self::assertTrue($parent->save(false), json_encode($parent->getErrors()));
        $link = new ParentStudent(['parent_id' => (int)$parent->id, 'student_id' => (int)$student->id]);
        self::assertTrue($link->save(false), json_encode($link->getErrors()));

        $group = new Groups(['name' => 'Group ' . bin2hex(random_bytes(3)), 'day' => 'Mon', 'time' => '10:00']);
        self::assertTrue($group->save(false), json_encode($group->getErrors()));
        $module = new Module(['name' => 'Module ' . bin2hex(random_bytes(3)), 'lessons_count' => 4]);
        self::assertTrue($module->save(false), json_encode($module->getErrors()));
        $groupModule = new GroupModule([
            'group_id' => (int)$group->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors()));

        $lesson = new Lesson([
            'group_module_id' => (int)$groupModule->id,
            'lesson_number' => 1,
            'starts_at' => date('Y-m-d H:i:s', time() - 3600),
            'tutor_id' => null,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors()));

        $homework = new Homework([
            'lesson_id' => (int)$lesson->id,
            'author_id' => 1,
            'title' => 'Homework ' . bin2hex(random_bytes(3)),
            'description' => 'Description',
            'deadline_at' => date('Y-m-d H:i:s', time() + 7200),
        ]);
        self::assertTrue($homework->save(false), json_encode($homework->getErrors()));

        $assignment = new HomeworkAssignment([
            'homework_id' => (int)$homework->id,
            'student_id' => (int)$student->id,
            'assigned_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($assignment->save(false), json_encode($assignment->getErrors()));

        return [$student, $parent, $lesson, $homework];
    }

    private function createStudent(string $prefix): Users
    {
        $email = strtolower($prefix) . '_' . bin2hex(random_bytes(4)) . '@test.local';
        $student = new Users([
            'first_name' => 'Student',
            'last_name' => $prefix,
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
                avatar TEXT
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

            CREATE TABLE parents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                first_name TEXT,
                last_name TEXT,
                email TEXT,
                email_normalized TEXT,
                password TEXT,
                phone TEXT,
                avatar TEXT,
                token TEXT,
                token_hash TEXT,
                token_revoked_at TEXT,
                created_at TEXT,
                updated_at TEXT,
                status TEXT DEFAULT 'active',
                child_name_hint TEXT
            );

            CREATE TABLE parent_student (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parent_id INTEGER NOT NULL,
                student_id INTEGER NOT NULL,
                relation TEXT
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

            CREATE TABLE admin_notifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                type TEXT NOT NULL,
                payload TEXT NULL,
                recipient_type TEXT NULL,
                recipient_id INTEGER NULL,
                is_read INTEGER DEFAULT 0,
                read_at TEXT NULL,
                created_at TEXT NULL
            );
        ")->execute();
    }
}
