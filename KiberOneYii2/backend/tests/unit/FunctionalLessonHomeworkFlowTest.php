<?php

namespace backend\tests\unit;

use app\models\AdminNotifications;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkSubmission;
use app\models\Lesson;
use app\models\Module;
use backend\services\homework\HomeworkService;
use backend\services\staff\StaffApiService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class FunctionalLessonHomeworkFlowTest extends TestCase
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

    public function testLessonCreateUpdateRescheduleAndModuleAutoCompletion(): void
    {
        $admin = $this->createAdmin('admin');
        $group = $this->createGroup('LessonFlow');
        $student = $this->createStudent('lessonflow');
        $this->attachStudentToGroup($student, $group, '2026-08-01 00:00:00');

        $moduleOne = new Module(['name' => 'Module One ' . bin2hex(random_bytes(3)), 'lessons_count' => 1]);
        self::assertTrue($moduleOne->save(false), json_encode($moduleOne->getErrors()));
        $moduleTwo = new Module(['name' => 'Module Two ' . bin2hex(random_bytes(3)), 'lessons_count' => 2]);
        self::assertTrue($moduleTwo->save(false), json_encode($moduleTwo->getErrors()));

        $service = new StaffApiService();

        $assignOne = $service->assignGroupModule($admin, (int)$group->id, (int)$moduleOne->id);
        self::assertTrue($assignOne['success'], json_encode($assignOne, JSON_UNESCAPED_UNICODE));
        $groupModuleOneId = (int)($assignOne['data']['id'] ?? 0);
        self::assertGreaterThan(0, $groupModuleOneId);

        $assignTwo = $service->assignGroupModule($admin, (int)$group->id, (int)$moduleTwo->id);
        self::assertTrue($assignTwo['success'], json_encode($assignTwo, JSON_UNESCAPED_UNICODE));
        $groupModuleTwoId = (int)($assignTwo['data']['id'] ?? 0);
        self::assertGreaterThan(0, $groupModuleTwoId);

        $activate = $service->activateGroupModule($admin, $groupModuleOneId);
        self::assertTrue($activate['success'], json_encode($activate, JSON_UNESCAPED_UNICODE));

        $create = $service->createLesson($admin, [
            'group_module_id' => $groupModuleOneId,
            'starts_at' => '2026-09-01T10:00:00',
            'ends_at' => '2026-09-01T11:00:00',
            'tutor_id' => (int)$admin->id,
        ]);
        self::assertTrue($create['success'], json_encode($create, JSON_UNESCAPED_UNICODE));
        $lessonId = (int)($create['data']['id'] ?? 0);
        self::assertGreaterThan(0, $lessonId);

        $reschedule = $service->updateLesson($admin, $lessonId, [
            'starts_at' => '2026-09-02T12:30:00',
            'ends_at' => '2026-09-02T13:30:00',
        ]);
        self::assertTrue($reschedule['success'], json_encode($reschedule, JSON_UNESCAPED_UNICODE));

        $lesson = Lesson::findOne($lessonId);
        self::assertNotNull($lesson);
        self::assertSame('2026-09-02 12:30:00', $lesson->starts_at);
        self::assertSame('2026-09-02 13:30:00', $lesson->ends_at);
        self::assertSame(1, (int)$lesson->lesson_number);

        $attendanceResult = $service->saveAttendance($admin, [[
            'lesson_id' => $lessonId,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => 5,
        ]]);
        self::assertTrue($attendanceResult['success'], json_encode($attendanceResult, JSON_UNESCAPED_UNICODE));

        $attendance = Attendance::findOne(['lesson_id' => $lessonId, 'student_id' => (int)$student->id]);
        self::assertNotNull($attendance);
        self::assertSame(Attendance::STATUS_PRESENT, $attendance->status);
        self::assertSame(5, (int)$attendance->cyberon);
        self::assertSame((int)$admin->id, (int)$attendance->created_by_staff_id);

        $lesson->refresh();
        self::assertSame(Lesson::STATUS_COMPLETED, $lesson->status);

        $groupModuleOne = GroupModule::findOne($groupModuleOneId);
        $groupModuleTwo = GroupModule::findOne($groupModuleTwoId);
        self::assertNotNull($groupModuleOne);
        self::assertNotNull($groupModuleTwo);
        self::assertSame(GroupModule::STATUS_COMPLETED, $groupModuleOne->status);
        self::assertNotEmpty($groupModuleOne->finished_at);
        self::assertSame(GroupModule::STATUS_ACTIVE, $groupModuleTwo->status);
        self::assertNotEmpty($groupModuleTwo->started_at);

        $lessonView = $service->lesson($admin, $lessonId);
        self::assertTrue($lessonView['success']);
        self::assertSame('completed', $lessonView['lesson']['status'] ?? null);
        self::assertCount(1, $lessonView['attendance'] ?? []);
    }

    public function testHomeworkCreateAssignSubmitAndGradeFlow(): void
    {
        $admin = $this->createAdmin('admin');
        $group = $this->createGroup('HomeworkFlow');
        $student = $this->createStudent('homeworkflow');
        $otherStudent = $this->createStudent('homeworkother');
        $this->attachStudentToGroup($student, $group, '2026-09-01 00:00:00');

        $module = new Module(['name' => 'Homework Module ' . bin2hex(random_bytes(3)), 'lessons_count' => 8]);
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
            'starts_at' => '2026-10-01 10:00:00',
            'tutor_id' => (int)$admin->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors()));

        $service = new HomeworkService();
        $token = bin2hex(random_bytes(4));

        $created = $service->createForStaff($admin, [
            'lesson_id' => (int)$lesson->id,
            'title' => 'Homework ' . $token,
            'description' => 'Solve task ' . $token,
            'deadline_at' => '2026-10-08T05:00:00Z',
        ], []);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $homeworkId = (int)($created['homework']['id'] ?? 0);
        self::assertGreaterThan(0, $homeworkId);
        self::assertSame(1, (int)($created['homework']['assigned_count'] ?? 0));

        $homework = Homework::findOne($homeworkId);
        self::assertNotNull($homework);
        self::assertSame($admin->id, $homework->author_id);
        self::assertSame('2026-10-08 10:00:00', $homework->deadline_at);

        $assignment = HomeworkAssignment::findOne([
            'homework_id' => $homeworkId,
            'student_id' => (int)$student->id,
        ]);
        self::assertNotNull($assignment);
        self::assertNull(HomeworkAssignment::findOne([
            'homework_id' => $homeworkId,
            'student_id' => (int)$otherStudent->id,
        ]));

        self::assertTrue(AdminNotifications::existsForRecipient(
            AdminNotifications::TYPE_HOMEWORK_CREATED,
            AdminNotifications::RECIPIENT_STUDENT,
            (int)$student->id,
            ['homework_id' => $homeworkId]
        ));

        $foreignSubmit = $service->submitForStudent($otherStudent, [
            'homework_assignment_id' => (int)$assignment->id,
            'content' => 'Should be rejected',
        ], null);
        self::assertFalse($foreignSubmit['success']);

        $submitted = $service->submitForStudent($student, [
            'homework_assignment_id' => (int)$assignment->id,
            'content' => 'My solution ' . $token,
        ], null);
        self::assertTrue($submitted['success'], json_encode($submitted, JSON_UNESCAPED_UNICODE));
        $submissionId = (int)($submitted['submission']['id'] ?? 0);
        self::assertGreaterThan(0, $submissionId);
        self::assertSame(HomeworkSubmission::STATUS_SUBMITTED, $submitted['submission']['status'] ?? null);

        $duplicateSubmit = $service->submitForStudent($student, [
            'homework_assignment_id' => (int)$assignment->id,
            'content' => 'Duplicate',
        ], null);
        self::assertFalse($duplicateSubmit['success']);

        $comment = 'Accepted ' . $token;
        $graded = $service->gradeSubmission($submissionId, HomeworkSubmission::STATUS_ACCEPTED, $comment);
        self::assertTrue($graded['success'], json_encode($graded, JSON_UNESCAPED_UNICODE));
        self::assertSame(HomeworkSubmission::STATUS_ACCEPTED, $graded['submission']['status'] ?? null);
        self::assertSame($comment, $graded['submission']['tutor_comment'] ?? null);

        $submission = HomeworkSubmission::findOne($submissionId);
        self::assertNotNull($submission);
        self::assertSame(HomeworkSubmission::STATUS_ACCEPTED, $submission->status);
        self::assertSame($comment, $submission->tutor_comment);
        self::assertNotEmpty($submission->checked_at);

        self::assertTrue(AdminNotifications::existsForRecipient(
            AdminNotifications::TYPE_HOMEWORK_CHECKED,
            AdminNotifications::RECIPIENT_STUDENT,
            (int)$student->id,
            [
                'homework_id' => $homeworkId,
                'homework_assignment_id' => (int)$assignment->id,
                'submission_id' => $submissionId,
                'status' => HomeworkSubmission::STATUS_ACCEPTED,
            ]
        ));

        $studentList = $service->listForStudent($student);
        $studentHomework = null;
        foreach ($studentList as $item) {
            if ((int)($item['id'] ?? 0) === $homeworkId) {
                $studentHomework = $item;
                break;
            }
        }
        self::assertNotNull($studentHomework);
        self::assertSame(HomeworkSubmission::STATUS_ACCEPTED, $studentHomework['submission']['status'] ?? null);
        self::assertSame($comment, $studentHomework['submission']['tutor_comment'] ?? null);

        $staffList = $service->listForStaff((int)$admin->id, true, ['group_id' => (int)$group->id]);
        $staffHomework = null;
        foreach ($staffList as $item) {
            if ((int)($item['id'] ?? 0) === $homeworkId) {
                $staffHomework = $item;
                break;
            }
        }
        self::assertNotNull($staffHomework);
        self::assertSame(1, (int)($staffHomework['assigned_count'] ?? 0));
    }

    public function testTutorCanManageLessonsAndHomeworkOnlyForAssignedGroups(): void
    {
        $assignedTutor = $this->createAdmin('tutor');
        $unassignedTutor = $this->createAdmin('tutor');
        $group = $this->createGroup('TutorScope');
        $this->linkTutorToGroup($assignedTutor, $group);

        $module = new Module(['name' => 'Tutor Scope Module ' . bin2hex(random_bytes(3)), 'lessons_count' => 4]);
        self::assertTrue($module->save(false), json_encode($module->getErrors()));
        $groupModule = new GroupModule([
            'group_id' => (int)$group->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors()));

        $staffService = new StaffApiService();
        $deniedCreate = $staffService->createLesson($unassignedTutor, [
            'group_module_id' => (int)$groupModule->id,
            'starts_at' => '2026-11-01 10:00:00',
        ]);
        self::assertFalse($deniedCreate['success']);

        $lessonCreate = $staffService->createLesson($assignedTutor, [
            'group_module_id' => (int)$groupModule->id,
            'starts_at' => '2026-11-01 10:00:00',
            'ends_at' => '2026-11-01 11:00:00',
        ]);
        self::assertTrue($lessonCreate['success'], json_encode($lessonCreate, JSON_UNESCAPED_UNICODE));
        $lessonId = (int)($lessonCreate['data']['id'] ?? 0);
        self::assertGreaterThan(0, $lessonId);

        $deniedUpdate = $staffService->updateLesson($unassignedTutor, $lessonId, [
            'starts_at' => '2026-11-03 10:00:00',
        ]);
        self::assertFalse($deniedUpdate['success']);

        $allowedUpdate = $staffService->updateLesson($assignedTutor, $lessonId, [
            'starts_at' => '2026-11-02 10:00:00',
        ]);
        self::assertTrue($allowedUpdate['success'], json_encode($allowedUpdate, JSON_UNESCAPED_UNICODE));
        $lesson = Lesson::findOne($lessonId);
        self::assertSame('2026-11-02 10:00:00', $lesson->starts_at);

        $homeworkService = new HomeworkService();
        $deniedHomework = $homeworkService->createForStaff($unassignedTutor, [
            'lesson_id' => $lessonId,
            'title' => 'Denied homework',
        ], []);
        self::assertFalse($deniedHomework['success']);

        $allowedHomework = $homeworkService->createForStaff($assignedTutor, [
            'lesson_id' => $lessonId,
            'title' => 'Assigned tutor homework',
            'description' => 'Allowed for assigned group',
        ], []);
        self::assertTrue($allowedHomework['success'], json_encode($allowedHomework, JSON_UNESCAPED_UNICODE));
        $homework = Homework::findOne((int)($allowedHomework['homework']['id'] ?? 0));
        self::assertNotNull($homework);
        self::assertSame((int)$assignedTutor->id, (int)$homework->author_id);
        self::assertSame((int)$lessonId, (int)$homework->lesson_id);
    }
}
