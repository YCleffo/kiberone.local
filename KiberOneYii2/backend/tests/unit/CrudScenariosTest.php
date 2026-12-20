<?php

namespace backend\tests\unit;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\ApiSession;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\HomeworkAssignment;
use app\models\HomeworkMediaAttachment;
use app\models\HomeworkSubmission;
use app\models\HomeworkSubmissionAttachment;
use app\models\Lesson;
use app\models\MediaAsset;
use app\models\Module;
use app\models\StudentGroupMembership;
use app\models\StudentTypingResult;
use app\models\Tasks;
use app\models\TrainerNotes;
use app\models\Trainers;
use app\models\TypingRecords;
use app\models\Users;
use backend\controllers\api\v1\staff\AttendanceController;
use backend\controllers\api\v1\staff\GroupModulesController;
use backend\controllers\api\v1\staff\HomeworkController as StaffHomeworkController;
use backend\controllers\api\v1\staff\ParentsController;
use backend\controllers\api\v1\staff\TrainersController;
use backend\controllers\api\v1\staff\UsersController;
use backend\serializers\StaffDomainSerializer;
use backend\services\auth\PasswordService;
use backend\services\auth\SessionService;
use backend\services\homework\HomeworkService;
use backend\services\profile\ProfileService;
use backend\services\settings\SettingsService;
use backend\services\staff\StaffApiService;
use backend\services\typing\StudentTypingResultService;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\UploadedFile;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class CrudScenariosTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    /** @var string[] */
    private array $tempFiles = [];
    /** @var array<string,string|false> */
    private array $envBackup = [];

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
        if ($this->envBackup !== []) {
            $this->restoreEnvValues($this->envBackup);
            $this->envBackup = [];
        }
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testGroupModuleCrudAndDeleteBlockedByLesson(): void
    {
        $admin = $this->createAdmin('admin');
        $service = new StaffApiService();

        $created = $service->createGroup($admin, [
            'name' => 'CRUD Group ' . bin2hex(random_bytes(4)),
            'day' => 'Понедельник',
            'time' => '10:00',
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $groupId = (int)$created['group_id'];
        $group = Groups::findOne($groupId);
        self::assertNotNull($group);

        $listed = $service->groups($admin);
        self::assertTrue($listed['success']);
        self::assertContains($groupId, array_column($listed['data'], 'id'));

        $updated = $service->updateGroup($admin, $groupId, ['day' => 'Вторник', 'time' => '11:30']);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        $updatedGroup = Groups::findOne($groupId);
        self::assertSame('Вторник', $updatedGroup->day);
        self::assertSame('11:30', $updatedGroup->time);

        $moduleCreated = $service->createModule($admin, [
            'name' => 'CRUD Module ' . bin2hex(random_bytes(4)),
            'description' => 'desc',
            'lessons_count' => 4,
        ]);
        self::assertTrue($moduleCreated['success']);
        $moduleId = (int)$moduleCreated['module']['id'];
        $moduleUpdated = $service->updateModule($admin, $moduleId, ['name' => 'CRUD Module Updated', 'lessons_count' => 6]);
        self::assertTrue($moduleUpdated['success']);
        self::assertSame('CRUD Module Updated', Module::findOne($moduleId)->name);
        self::assertContains($moduleId, array_column($service->modules($admin)['data'], 'id'));

        $assign = $service->assignGroupModule($admin, $groupId, $moduleId);
        self::assertTrue($assign['success'], json_encode($assign, JSON_UNESCAPED_UNICODE));
        $groupModuleId = (int)$assign['data']['id'];
        self::assertGreaterThan(0, $groupModuleId);

        $updatedGm = $service->updateGroupModule($admin, $groupModuleId, ['position' => 3]);
        self::assertTrue($updatedGm['success'], json_encode($updatedGm, JSON_UNESCAPED_UNICODE));
        self::assertSame(3, (int)GroupModule::findOne($groupModuleId)->position);

        self::assertTrue($service->activateGroupModule($admin, $groupModuleId)['success']);
        self::assertSame(GroupModule::STATUS_ACTIVE, GroupModule::findOne($groupModuleId)->status);
        self::assertTrue($service->completeGroupModule($admin, $groupModuleId)['success']);
        self::assertSame(GroupModule::STATUS_COMPLETED, GroupModule::findOne($groupModuleId)->status);

        self::assertTrue($service->deleteGroupModule($admin, $groupModuleId)['success']);
        self::assertNull(GroupModule::findOne($groupModuleId));

        $groupModule = new GroupModule([
            'group_id' => $groupId,
            'module_id' => $moduleId,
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

        $blocked = $service->deleteGroupModule($admin, (int)$groupModule->id);
        self::assertFalse($blocked['success']);
        self::assertSame(409, (int)($blocked['status'] ?? 0));
        self::assertNotNull(GroupModule::findOne((int)$groupModule->id));

        self::assertTrue($service->deleteLesson($admin, (int)$lesson->id)['success']);
        self::assertTrue($service->deleteGroupModule($admin, (int)$groupModule->id)['success']);
        self::assertNull(GroupModule::findOne((int)$groupModule->id));

        self::assertTrue($service->deleteModule($admin, $moduleId)['success']);
        self::assertNull(Module::findOne($moduleId));
        self::assertTrue($service->deleteGroup($admin, $groupId)['success']);
        self::assertNull(Groups::findOne($groupId));
    }

    public function testLessonsAndAttendanceCrudAndDelete(): void
    {
        $admin = $this->createAdmin('admin');
        $group = $this->createGroup('AttendanceCrud');
        $student = $this->createStudent('attcrud');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');

        [$module, $groupModule] = $this->fixtureModule($group);
        $service = new StaffApiService();

        $lessonCreate = $service->createLesson($admin, [
            'group_module_id' => (int)$groupModule->id,
            'starts_at' => '2026-12-01T10:00:00',
            'ends_at' => '2026-12-01T11:00:00',
            'tutor_id' => (int)$admin->id,
        ]);
        self::assertTrue($lessonCreate['success'], json_encode($lessonCreate, JSON_UNESCAPED_UNICODE));
        $lessonId = (int)$lessonCreate['data']['id'];

        $lessonView = $service->lesson($admin, $lessonId);
        self::assertTrue($lessonView['success']);
        self::assertSame($lessonId, (int)$lessonView['lesson']['id']);

        $lessonUpdated = $service->updateLesson($admin, $lessonId, ['status' => Lesson::STATUS_SCHEDULED]);
        self::assertTrue($lessonUpdated['success']);

        $rescheduled = (new \backend\services\staff\LessonScheduleService())->reschedule($admin, $lessonId, [
            'starts_at' => '2026-12-02 12:00:00',
            'ends_at' => '2026-12-02 13:00:00',
        ]);
        self::assertTrue($rescheduled['success'], json_encode($rescheduled, JSON_UNESCAPED_UNICODE));
        self::assertSame('2026-12-02 12:00:00', Lesson::findOne($lessonId)->starts_at);

        $saved = $service->saveAttendance($admin, [[
            'lesson_id' => $lessonId,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => 3,
        ]]);
        self::assertTrue($saved['success'], json_encode($saved, JSON_UNESCAPED_UNICODE));
        $attendance = Attendance::findOne(['lesson_id' => $lessonId, 'student_id' => (int)$student->id]);
        self::assertNotNull($attendance);
        self::assertSame(3, (int)$attendance->cyberon);

        $updated = $service->saveAttendance($admin, [[
            'lesson_id' => $lessonId,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_LATE,
            'cyberon' => 7,
        ]]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        $attendance->refresh();
        self::assertSame(Attendance::STATUS_LATE, $attendance->status);
        self::assertSame(7, (int)$attendance->cyberon);

        $trainer = new Trainers([
            'name' => 'Attendance Trainer ' . bin2hex(random_bytes(3)),
            'value' => 'att-trainer-' . bin2hex(random_bytes(4)),
            'is_active' => 1,
        ]);
        self::assertTrue($trainer->save(false), json_encode($trainer->getErrors()));
        $typing = new TypingRecords([
            'attendance_id' => (int)$attendance->id,
            'trainer_id' => (int)$trainer->id,
            'typing_time' => '30',
            'typing_speed' => '120',
        ]);
        self::assertTrue($typing->save(false), json_encode($typing->getErrors()));

        $deleted = $service->deleteAttendance($admin, (int)$attendance->id);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertNull(Attendance::findOne((int)$attendance->id));
        self::assertNull(TypingRecords::findOne((int)$typing->id));

        $missing = $service->deleteAttendance($admin, 999999999);
        self::assertFalse($missing['success']);
        self::assertSame(404, (int)($missing['status'] ?? 0));

        self::assertTrue($service->deleteLesson($admin, $lessonId)['success']);
        self::assertNull(Lesson::findOne($lessonId));
    }

    public function testHomeworkViewUpdateDeleteWithMediaAndSubmissionCleanup(): void
    {
        $admin = $this->createAdmin('admin');
        $assignedTutor = $this->createAdmin('tutor');
        $unassignedTutor = $this->createAdmin('tutor');
        $group = $this->createGroup('HomeworkCrud');
        $this->linkTutorToGroup($assignedTutor, $group);
        $student = $this->createStudent('hwcrud');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');
        $this->fixtureModule($group);

        $service = new StaffApiService();
        $groupModule = GroupModule::find()->where(['group_id' => (int)$group->id])->one();
        $lessonCreate = $service->createLesson($admin, [
            'group_module_id' => (int)$groupModule->id,
            'starts_at' => '2026-12-05 10:00:00',
        ]);
        self::assertTrue($lessonCreate['success'], json_encode($lessonCreate, JSON_UNESCAPED_UNICODE));
        $lessonId = (int)$lessonCreate['data']['id'];

        $homeworkService = new HomeworkService();
        $created = $homeworkService->createForStaff($admin, [
            'lesson_id' => $lessonId,
            'title' => 'CRUD Homework',
            'description' => 'Initial',
            'deadline_at' => '2026-12-12T10:00:00',
        ], []);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $homeworkId = (int)$created['homework']['id'];
        $assignmentBefore = HomeworkAssignment::findOne(['homework_id' => $homeworkId, 'student_id' => (int)$student->id]);
        self::assertNotNull($assignmentBefore);

        self::assertTrue($homeworkService->viewForStaff($admin, $homeworkId)['success']);
        self::assertTrue($homeworkService->viewForStaff($assignedTutor, $homeworkId)['success']);
        $deniedView = $homeworkService->viewForStaff($unassignedTutor, $homeworkId);
        self::assertFalse($deniedView['success']);
        self::assertSame(403, (int)($deniedView['status'] ?? 0));

        $updated = $homeworkService->updateForStaff($admin, $homeworkId, [
            'title' => 'CRUD Homework Updated',
            'description' => 'Updated description',
            'deadline_at' => '2026-12-13T15:30:00',
        ], []);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        $homework = Homework::findOne($homeworkId);
        self::assertSame('CRUD Homework Updated', $homework->title);
        self::assertSame('Updated description', $homework->description);
        self::assertSame('2026-12-13 15:30:00', $homework->deadline_at);
        self::assertNotNull(HomeworkAssignment::findOne(['homework_id' => $homeworkId, 'student_id' => (int)$student->id]));

        $badLesson = $homeworkService->updateForStaff($admin, $homeworkId, ['lesson_id' => (int)$lessonId + 1], []);
        self::assertFalse($badLesson['success']);

        $uploadTemp = tempnam(sys_get_temp_dir(), 'hwup_');
        file_put_contents($uploadTemp, 'homework attachment content');
        $this->tempFiles[] = $uploadTemp;
        $upload = new UploadedFile([
            'name' => 'answer.txt',
            'tempName' => $uploadTemp,
            'type' => 'text/plain',
            'size' => filesize($uploadTemp),
            'error' => UPLOAD_ERR_OK,
            'tempResource' => fopen($uploadTemp, 'rb'),
        ]);
        $withAttachment = $homeworkService->updateForStaff($assignedTutor, $homeworkId, [
            'title' => 'CRUD Homework With File',
        ], [$upload]);
        self::assertTrue($withAttachment['success'], json_encode($withAttachment, JSON_UNESCAPED_UNICODE));
        $hwAsset = MediaAsset::find()->where(['purpose' => MediaAsset::PURPOSE_HOMEWORK, 'owner_type' => MediaAsset::OWNER_STAFF, 'owner_id' => (int)$assignedTutor->id])->orderBy(['id' => SORT_DESC])->one();
        self::assertNotNull($hwAsset);
        $hwAssetPath = (string)$hwAsset->storage_key;
        self::assertTrue(HomeworkMediaAttachment::find()->where(['homework_id' => $homeworkId, 'media_asset_id' => (int)$hwAsset->id])->exists());

        $submitted = $homeworkService->submitForStudent($student, [
            'homework_assignment_id' => (int)$assignmentBefore->id,
            'content' => 'My answer',
        ], null);
        self::assertTrue($submitted['success'], json_encode($submitted, JSON_UNESCAPED_UNICODE));
        $submissionId = (int)$submitted['submission']['id'];

        $graded = $homeworkService->gradeSubmission($submissionId, HomeworkSubmission::STATUS_ACCEPTED, 'Accepted by admin');
        self::assertTrue($graded['success'], json_encode($graded, JSON_UNESCAPED_UNICODE));
        self::assertSame(HomeworkSubmission::STATUS_ACCEPTED, HomeworkSubmission::findOne($submissionId)->status);
        self::assertSame('Accepted by admin', HomeworkSubmission::findOne($submissionId)->tutor_comment);

        [$subAsset, $subAbsolutePath] = $this->createMediaAssetFixture($admin, MediaAsset::PURPOSE_HOMEWORK_SUBMISSION, 'homework-submissions');
        Yii::$app->db->createCommand()->insert('homework_submission_attachment', [
            'submission_id' => $submissionId,
            'media_asset_id' => (int)$subAsset->id,
            'sort_order' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ])->execute();

        $deletedSubmission = $homeworkService->deleteSubmissionForStaff($assignedTutor, $submissionId);
        self::assertTrue($deletedSubmission['success'], json_encode($deletedSubmission, JSON_UNESCAPED_UNICODE));
        self::assertNull(HomeworkSubmission::findOne($submissionId));
        self::assertFalse(HomeworkSubmissionAttachment::find()->where(['submission_id' => $submissionId])->exists());
        self::assertNull(MediaAsset::findOne((int)$subAsset->id));
        self::assertFileDoesNotExist($subAbsolutePath);
        self::assertNotNull(HomeworkAssignment::findOne((int)$assignmentBefore->id));

        $forbiddenDelete = $homeworkService->deleteSubmissionForStaff($unassignedTutor, 999999999);
        self::assertFalse($forbiddenDelete['success']);

        $resubmitted = $homeworkService->submitForStudent($student, [
            'homework_assignment_id' => (int)$assignmentBefore->id,
            'content' => 'Second answer',
        ], null);
        self::assertTrue($resubmitted['success'], json_encode($resubmitted, JSON_UNESCAPED_UNICODE));
        $secondSubmissionId = (int)$resubmitted['submission']['id'];
        [$subAsset2, $subAbsolutePath2] = $this->createMediaAssetFixture($admin, MediaAsset::PURPOSE_HOMEWORK_SUBMISSION, 'homework-submissions');
        Yii::$app->db->createCommand()->insert('homework_submission_attachment', [
            'submission_id' => $secondSubmissionId,
            'media_asset_id' => (int)$subAsset2->id,
            'sort_order' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ])->execute();

        $deletedHomework = $homeworkService->deleteForStaff($admin, $homeworkId);
        self::assertTrue($deletedHomework['success'], json_encode($deletedHomework, JSON_UNESCAPED_UNICODE));
        self::assertNull(Homework::findOne($homeworkId));
        self::assertFalse(HomeworkAssignment::find()->where(['homework_id' => $homeworkId])->exists());
        self::assertNull(HomeworkSubmission::findOne($secondSubmissionId));
        self::assertNull(MediaAsset::findOne((int)$hwAsset->id));
        self::assertNull(MediaAsset::findOne((int)$subAsset2->id));
        self::assertFalse(HomeworkMediaAttachment::find()->where(['homework_id' => $homeworkId])->exists());
        self::assertFileDoesNotExist(Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $hwAssetPath));
        self::assertFileDoesNotExist($subAbsolutePath2);
    }

    public function testAdminWebHomeworkCreationAssignsTheLessonStudents(): void
    {
        $admin = $this->createAdmin('admin');
        $author = $this->createAdmin('tutor');
        $group = $this->createGroup('AdminWebHomework');
        $student = $this->createStudent('webhomework');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');
        $this->fixtureModule($group);
        $groupModule = GroupModule::find()->where(['group_id' => (int)$group->id])->one();
        $lesson = (new StaffApiService())->createLesson($admin, [
            'group_module_id' => (int)$groupModule->id,
            'starts_at' => '2026-12-05 10:00:00',
        ]);
        self::assertTrue($lesson['success']);

        Yii::$app->user->setIdentity($admin);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        Yii::$app->request->setBodyParams([
            'Homework' => [
                'lesson_id' => (int)$lesson['data']['id'],
                'author_id' => (int)$author->id,
                'title' => 'Admin web homework',
                'description' => 'Assigned through the admin panel',
            ],
        ]);
        $controller = new \backend\controllers\HomeworksController('homeworks', Yii::$app);
        $previousController = Yii::$app->controller;
        $previousSession = Yii::$app->get('session');
        $session = $this->createMock(\yii\web\Session::class);
        $session->expects(self::once())
            ->method('setFlash')
            ->with('success', 'Домашнее задание создано.');
        Yii::$app->set('session', $session);
        Yii::$app->controller = $controller;
        try {
            $response = $controller->actionCreate();
        } finally {
            Yii::$app->controller = $previousController;
            Yii::$app->set('session', $previousSession);
        }
        self::assertInstanceOf(\yii\web\Response::class, $response);
        $homework = Homework::findOne(['title' => 'Admin web homework']);
        self::assertNotNull($homework);
        self::assertSame((int)$author->id, (int)$homework->author_id);
        self::assertTrue(HomeworkAssignment::find()->where([
            'homework_id' => (int)$homework->id,
            'student_id' => (int)$student->id,
        ])->exists());
    }

    public function testStudentAdminServiceTransfersMembershipAndRollsBackOnFailure(): void
    {
        $student = $this->createStudent('admin-service');
        $groupA = $this->createGroup('AdminServiceA');
        $groupB = $this->createGroup('AdminServiceB');
        $this->attachStudentToGroup($student, $groupA, '2026-01-01 00:00:00');
        $service = new \backend\services\admin\StudentAdminService();
        $student->first_name = 'Updated';
        self::assertTrue($service->save($student, null, (int)$groupB->id));
        self::assertTrue($student->refresh());
        self::assertSame((int)$groupB->id, (int)$student->activeMembership->group_id);
        self::assertSame('Updated', $student->first_name);
        self::assertTrue($service->save($student, null, (int)$groupB->id));
        self::assertSame(1, (int)StudentGroupMembership::find()->where([
            'student_id' => (int)$student->id, 'status' => StudentGroupMembership::STATUS_ACTIVE,
        ])->count());

        $student->first_name = 'Rollback';
        try {
            $service->save($student, null, PHP_INT_MAX);
            self::fail('A transfer to a missing group must fail.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('членство', $exception->getMessage());
        }
        $student->refresh();
        self::assertSame('Updated', $student->first_name);
        self::assertSame((int)$groupB->id, (int)$student->activeMembership->group_id);
    }

    public function testStudentsCrudAndTransfer(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $assistant = $this->createAdmin('assistant');
        $groupA = $this->createGroup('StudentCrudA');
        $groupB = $this->createGroup('StudentCrudB');
        $this->linkTutorToGroup($tutor, $groupA);
        $this->linkTutorToGroup($tutor, $groupB);
        $service = new StaffApiService();

        $created = $service->createStudent($admin, [
            'first_name' => 'Ivan',
            'last_name' => 'Petrov',
            'email' => 'crud_student_' . bin2hex(random_bytes(5)) . '@functional.test',
            'password' => 'SecretPassword123!',
            'group_id' => (int)$groupA->id,
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $studentId = (int)$created['student']['id'];

        $list = $service->students($admin, ['search' => 'Ivan']);
        self::assertTrue($list['success']);
        self::assertContains($studentId, array_column($list['students'], 'id'));

        $updated = $service->updateStudent($admin, $studentId, [
            'first_name' => 'Ivan Updated',
            'last_name' => 'Petrov',
        ]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        self::assertSame('Ivan Updated', Users::findOne($studentId)->first_name);

        $transfer = $service->transferStudent($admin, $studentId, (int)$groupB->id);
        self::assertTrue($transfer['success'], json_encode($transfer, JSON_UNESCAPED_UNICODE));
        $active = StudentGroupMembership::find()->where([
            'student_id' => $studentId,
            'status' => StudentGroupMembership::STATUS_ACTIVE,
            'left_at' => null,
        ])->one();
        self::assertSame((int)$groupB->id, (int)$active->group_id);

        $assistantDenied = $service->createStudent($assistant, [
            'first_name' => 'No',
            'last_name' => 'Access',
            'email' => 'noaccess_' . bin2hex(random_bytes(4)) . '@functional.test',
        ]);
        self::assertFalse($assistantDenied['success']);
        self::assertSame(403, (int)($assistantDenied['status'] ?? 0));

        $deleted = $service->deleteStudent($admin, $studentId);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertNull(Users::findOne($studentId));
        self::assertFalse(StudentGroupMembership::find()->where(['student_id' => $studentId])->exists());
    }

    public function testNameOnlyStudentsAndGroupCrud(): void
    {
        $admin = $this->createAdmin('admin');
        $service = new StaffApiService();

        $missingName = $service->createStudent($admin, [
            'first_name' => '   ', 'last_name' => 'Student',
        ]);
        self::assertFalse($missingName['success']);
        self::assertArrayHasKey('first_name', $missingName['errors']);
        $missingSurname = $service->createStudent($admin, ['first_name' => 'Student']);
        self::assertFalse($missingSurname['success']);
        self::assertArrayHasKey('last_name', $missingSurname['errors']);

        $first = $service->createStudent($admin, [
            'first_name' => 'Minimal', 'last_name' => 'StudentOne',
        ]);
        self::assertTrue($first['success'], json_encode($first, JSON_UNESCAPED_UNICODE));
        $second = $service->createStudent($admin, [
            'first_name' => 'Minimal', 'last_name' => 'StudentTwo',
            'email' => '', 'birthdate' => '', 'contract' => '', 'status' => '',
        ]);
        self::assertTrue($second['success'], json_encode($second, JSON_UNESCAPED_UNICODE));

        $firstId = (int)$first['student']['id'];
        $secondId = (int)$second['student']['id'];
        foreach ([$firstId, $secondId] as $studentId) {
            $student = Users::findOne($studentId);
            self::assertNull($student->email);
            self::assertNull($student->email_normalized);
            self::assertNull($student->birthdate);
            self::assertSame('Нет', $student->contract);
            self::assertSame('Неактивный', $student->status);
        }

        $created = $service->createGroup($admin, [
            'day' => 'Пн', 'time' => '09:00', 'student_ids' => [$firstId],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $groupId = (int)$created['group_id'];
        self::assertSame($groupId, (int)Users::findOne($firstId)->activeMembership->group_id);

        $updated = $service->updateGroup($admin, $groupId, [
            'day' => 'Вт', 'time' => '10:00', 'student_ids' => [$firstId, $secondId],
        ]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        self::assertSame('Вт 10:00', Groups::findOne($groupId)->name);
        self::assertSame($groupId, (int)Users::findOne($secondId)->activeMembership->group_id);
        self::assertFalse($service->deleteGroup($admin, $groupId)['success']);

        $withOptionalFields = $service->updateStudent($admin, $firstId, [
            'email' => 'minimal_' . bin2hex(random_bytes(5)) . '@functional.test',
            'birthdate' => '2014-04-15',
        ]);
        self::assertTrue($withOptionalFields['success']);

        $changed = $service->updateStudent($admin, $firstId, [
            'first_name' => 'Changed', 'last_name' => 'StudentOne',
            'birthdate' => '', 'email' => '',
        ]);
        self::assertTrue($changed['success'], json_encode($changed, JSON_UNESCAPED_UNICODE));
        $student = Users::findOne($firstId);
        self::assertSame('Changed', $student->first_name);
        self::assertNull($student->email);
        self::assertNull($student->birthdate);
        self::assertSame('Нет', $student->contract);
        self::assertSame('Неактивный', $student->status);

        foreach ([$firstId, $secondId] as $studentId) {
            self::assertTrue($service->deleteStudent($admin, $studentId)['success']);
            self::assertNull(Users::findOne($studentId));
        }
        self::assertTrue($service->deleteGroup($admin, $groupId)['success']);
        self::assertNull(Groups::findOne($groupId));
    }

    public function testStaffCrudRoleGroupsResetAndDelete(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $group = $this->createGroup('StaffCrud');
        $service = new StaffApiService();

        $deniedTutor = $service->createStaff($tutor, [
            'first_name' => 'Denied',
            'last_name' => 'Staff',
            'email' => 'denied_staff_' . bin2hex(random_bytes(4)) . '@functional.test',
            'role' => 'tutor',
        ]);
        self::assertFalse($deniedTutor['success']);
        self::assertSame(403, (int)($deniedTutor['status'] ?? 0));

        $created = $service->createStaff($admin, [
            'first_name' => 'New',
            'last_name' => 'Employee',
            'email' => 'new_staff_' . bin2hex(random_bytes(5)) . '@functional.test',
            'role' => 'tutor',
            'group_ids' => [(int)$group->id],
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $staffId = (int)$created['staff']['id'];
        self::assertNotEmpty($created['tempPassword'] ?? null);
        self::assertSame(1, (int)Admins::findOne($staffId)->must_change);
        self::assertSame([(int)$group->id], array_column($created['staff']['groups'], 'id'));
        self::assertTrue(AdminGroup::find()->where(['admin_id' => $staffId, 'group_id' => (int)$group->id])->exists());
        self::assertSame('tutor', $created['staff']['role']);

        $duplicate = $service->createStaff($admin, [
            'first_name' => 'Dup',
            'last_name' => 'Email',
            'email' => Admins::findOne($staffId)->email,
            'role' => 'assistant',
        ]);
        self::assertFalse($duplicate['success']);

        $superadminDenied = $service->createStaff($admin, [
            'first_name' => 'Super',
            'last_name' => 'Attempt',
            'email' => 'super_attempt_' . bin2hex(random_bytes(4)) . '@functional.test',
            'role' => 'superadmin',
        ]);
        self::assertFalse($superadminDenied['success']);

        $roleChanged = $service->updateStaffRole($admin, ['id' => $staffId, 'role' => 'assistant']);
        self::assertTrue($roleChanged['success'], json_encode($roleChanged, JSON_UNESCAPED_UNICODE));
        self::assertSame('assistant', Admins::findOne($staffId)->role);

        $groupsChanged = $service->updateStaffGroups($admin, ['id' => $staffId, 'groups' => []]);
        self::assertTrue($groupsChanged['success'], json_encode($groupsChanged, JSON_UNESCAPED_UNICODE));
        self::assertFalse(AdminGroup::find()->where(['admin_id' => $staffId])->exists());

        $profile = (new ProfileService())->viewStaff($admin, $staffId);
        self::assertTrue($profile['success']);
        self::assertSame($staffId, (int)$profile['profile']['id']);

        $temp = (new PasswordService())->issueTemporaryPassword($admin, 'staff', $staffId);
        self::assertTrue($temp['success'], json_encode($temp, JSON_UNESCAPED_UNICODE));
        self::assertNotEmpty($temp['tempPassword']);
        $staffModel = Admins::findOne($staffId);
        self::assertSame(1, (int)$staffModel->must_change);
        self::assertTrue(Yii::$app->security->validatePassword($temp['tempPassword'], $staffModel->password));

        $controller = $this->makeStaffController(UsersController::class, $admin);
        $listResponse = $controller->actionStaffList();
        self::assertTrue($listResponse['success']);
        self::assertContains($staffId, array_column($listResponse['data'], 'id'));

        $deleted = $service->deleteStaff($admin, $staffId);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertNull(Admins::findOne($staffId));
    }

    public function testTasksCrud(): void
    {
        $admin = $this->createAdmin('admin');
        $service = new StaffApiService();

        $created = $service->createTask($admin, [
            'direction' => 'task',
            'title' => 'Crud task',
            'description' => 'Task description',
            'date' => '2026-12-20',
            'time' => '14:00',
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $taskId = (int)$created['task']['id'];
        self::assertSame((int)$admin->id, (int)Tasks::findOne($taskId)->admin_id);

        $loaded = $service->loadTasks($admin, []);
        self::assertTrue($loaded['success']);
        self::assertContains($taskId, array_column($loaded['tasks'], 'id'));

        $updated = $service->updateTask($admin, $taskId, [
            'title' => 'Crud task updated',
            'date' => '2026-12-21',
            'time' => '15:00',
        ]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        self::assertSame('Crud task updated', Tasks::findOne($taskId)->title);

        self::assertTrue($service->deleteTask($admin, $taskId)['success']);
        self::assertNull(Tasks::findOne($taskId));
    }

    public function testTrainersCrudAndDeleteBlockedWhenReferenced(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $service = new StaffApiService();

        $created = $service->createTrainer($admin, [
            'name' => 'Crud Trainer',
            'value' => 'crud-' . bin2hex(random_bytes(3)),
            'url' => 'https://example.test/trainer',
            'is_active' => 1,
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $trainerId = (int)$created['trainer']['id'];

        $listed = $service->trainers($admin);
        self::assertTrue($listed['success']);
        self::assertContains($trainerId, array_column($listed['data'], 'id'));

        $viewed = $service->trainer($admin, $trainerId);
        self::assertTrue($viewed['success']);
        self::assertSame('Crud Trainer', $viewed['trainer']['name']);

        $updated = $service->updateTrainer($admin, $trainerId, ['name' => 'Crud Trainer Updated', 'is_active' => 0]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        self::assertSame('Crud Trainer Updated', Trainers::findOne($trainerId)->name);
        self::assertSame(0, (int)Trainers::findOne($trainerId)->is_active);

        $denied = $service->createTrainer($tutor, ['name' => 'No', 'value' => 'no']);
        self::assertFalse($denied['success']);
        self::assertSame(403, (int)($denied['status'] ?? 0));

        $group = $this->createGroup('TrainerRef');
        $student = $this->createStudent('trainerref');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');
        [$module, $groupModule] = $this->fixtureModule($group);
        $lesson = new Lesson([
            'group_module_id' => (int)$groupModule->id,
            'lesson_number' => 1,
            'starts_at' => '2026-12-22 10:00:00',
            'tutor_id' => (int)$admin->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lesson->save(false));
        $attendance = new Attendance([
            'lesson_id' => (int)$lesson->id,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
        ]);
        self::assertTrue($attendance->save(false), json_encode($attendance->getErrors()));
        $typing = new TypingRecords([
            'attendance_id' => (int)$attendance->id,
            'trainer_id' => $trainerId,
        ]);
        self::assertTrue($typing->save(false), json_encode($typing->getErrors()));

        $blocked = $service->deleteTrainer($admin, $trainerId);
        self::assertFalse($blocked['success']);

        $typing->delete();
        self::assertTrue($service->deleteTrainer($admin, $trainerId)['success']);
        self::assertNull(Trainers::findOne($trainerId));
    }

    public function testTrainerNotesCrudAndGroupScoping(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $unassignedTutor = $this->createAdmin('tutor');
        $group = $this->createGroup('NotesCrud');
        $otherGroup = $this->createGroup('NotesOther');
        $this->linkTutorToGroup($tutor, $group);
        $student = $this->createStudent('notecrud');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');
        $oldMembership = new StudentGroupMembership([
            'student_id' => (int)$student->id,
            'group_id' => (int)$otherGroup->id,
            'joined_at' => '2025-01-01 00:00:00',
            'left_at' => '2025-06-01 00:00:00',
            'status' => StudentGroupMembership::STATUS_TRANSFERRED,
        ]);
        self::assertTrue($oldMembership->save(false), json_encode($oldMembership->getErrors()));
        $service = new StaffApiService();

        $created = $service->createTrainerNote($tutor, [
            'student_id' => (int)$student->id,
            'group_id' => (int)$group->id,
            'date' => '2026-12-22',
            'note' => 'Initial note',
            'admin_id' => 999999,
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $noteId = (int)$created['note']['id'];
        self::assertSame((int)$tutor->id, (int)$created['note']['admin_id']);
        self::assertSame((int)$tutor->id, (int)TrainerNotes::findOne($noteId)->admin_id);

        $listed = $service->trainerNotes($tutor, []);
        self::assertTrue($listed['success']);
        self::assertContains($noteId, array_column($listed['notes'], 'id'));

        $adminList = $service->trainerNotes($admin, ['student_id' => (int)$student->id, 'group_id' => (int)$group->id]);
        self::assertTrue($adminList['success']);
        self::assertContains($noteId, array_column($adminList['notes'], 'id'));

        $deniedCreate = $service->createTrainerNote($tutor, [
            'student_id' => (int)$student->id,
            'group_id' => (int)$otherGroup->id,
            'date' => '2026-12-23',
            'note' => 'Hidden',
        ]);
        self::assertFalse($deniedCreate['success']);
        self::assertSame(403, (int)($deniedCreate['status'] ?? 0));

        $inconsistent = $service->createTrainerNote($admin, [
            'student_id' => (int)$this->createStudent('notenomember')->id,
            'group_id' => (int)$group->id,
            'date' => '2026-12-23',
            'note' => 'No membership',
        ]);
        self::assertFalse($inconsistent['success']);

        $updated = $service->createTrainerNote($admin, [
            'student_id' => (int)$student->id,
            'group_id' => (int)$group->id,
            'date' => '2026-12-24',
            'note' => 'Second note',
        ]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        $secondId = (int)$updated['note']['id'];

        $updated = $service->updateTrainerNote($admin, $noteId, ['note' => 'Updated note', 'admin_id' => 1]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        self::assertSame('Updated note', TrainerNotes::findOne($noteId)->note);
        self::assertSame((int)$tutor->id, (int)TrainerNotes::findOne($noteId)->admin_id);

        $deniedUpdate = $service->updateTrainerNote($unassignedTutor, $noteId, ['note' => 'Nope']);
        self::assertFalse($deniedUpdate['success']);
        self::assertSame(403, (int)($deniedUpdate['status'] ?? 0));

        self::assertTrue($service->deleteTrainerNote($tutor, $noteId)['success']);
        self::assertNull(TrainerNotes::findOne($noteId));
        self::assertTrue($service->deleteTrainerNote($admin, $secondId)['success']);
        self::assertNull(TrainerNotes::findOne($secondId));
    }

    public function testTypingResultsCrudDeleteOneAndClear(): void
    {
        $student = $this->createStudent('typecrud');
        $otherStudent = $this->createStudent('typeother');
        $service = new StudentTypingResultService();

        $saved = $service->save($student, [
            'wpm' => 45.5,
            'raw_wpm' => 50,
            'accuracy' => 97.5,
            'consistency' => 80,
            'errors' => 3,
            'corrections' => 1,
            'elapsed_ms' => 60000,
            'mode' => 'time',
            'language' => 'en',
            'words' => 55,
            'chars' => 250,
            'wpm_samples' => [40, 45, 50],
        ]);
        self::assertTrue($saved['success'], json_encode($saved, JSON_UNESCAPED_UNICODE));
        $recordId = (int)$saved['record']['id'];

        $saved2 = $service->save($student, ['wpm' => 30, 'chars' => 120]);
        self::assertTrue($saved2['success']);

        $history = $service->history($student, 60);
        self::assertContains($recordId, array_column($history['records'], 'id'));

        $foreign = $service->deleteOne($otherStudent, $recordId);
        self::assertFalse($foreign['success']);
        self::assertSame(404, (int)($foreign['status'] ?? 0));
        self::assertNotNull(StudentTypingResult::findOne($recordId));

        $deleted = $service->deleteOne($student, $recordId);
        self::assertTrue($deleted['success']);
        self::assertSame(1, (int)$deleted['deleted']);
        self::assertNull(StudentTypingResult::findOne($recordId));

        $cleared = $service->clear($student);
        self::assertTrue($cleared['success']);
        self::assertSame(0, (int)StudentTypingResult::find()->where(['student_id' => (int)$student->id])->count());
    }

    public function testSettingsProfileAndAuthSessionRevoke(): void
    {
        $admin = $this->createAdmin('admin');
        $settingsService = new SettingsService();
        foreach (['webapp', 'admin_panel', 'audio_eq', 'notifications'] as $scope) {
            $saved = $settingsService->saveCanonical('staff', $admin, $scope, ['theme' => 'dark', 'scope' => $scope]);
            self::assertArrayHasKey('changed_keys', $saved);
            $loaded = $settingsService->load('staff', (int)$admin->id, $scope);
            self::assertSame('dark', $loaded['theme'] ?? null);
            self::assertSame($scope, $loaded['scope'] ?? null);
        }
        $privacy = $settingsService->saveCanonical('staff', $admin, 'privacy', ['hideOnline' => true]);
        self::assertArrayHasKey('payload', $privacy);

        $profileService = new ProfileService();
        $updatedProfile = $profileService->updateStaff($admin, (int)$admin->id, ['first_name' => 'UpdatedName']);
        self::assertTrue($updatedProfile['success'], json_encode($updatedProfile, JSON_UNESCAPED_UNICODE));
        $view = $profileService->viewStaff($admin, (int)$admin->id);
        self::assertSame('UpdatedName', $view['profile']['first_name']);

        $this->envBackup = $this->setEnvValues(['API_SESSION_HMAC_KEY' => 'functional-test-hmac-key-1234567890']);
        $sessionService = new SessionService();
        $first = $sessionService->create('staff', (int)$admin->id, 'FunctionalAgent/1.0', '127.0.0.1');
        $second = $sessionService->create('staff', (int)$admin->id, 'FunctionalAgent/2.0', '127.0.0.1');
        self::assertInstanceOf(ApiSession::class, $first['session']);
        self::assertTrue($sessionService->revoke($first['session']));
        self::assertNotNull(ApiSession::findOne((int)$first['session']->id)->revoked_at);
        self::assertNull(ApiSession::findOne((int)$second['session']->id)->revoked_at);
        $revokedCount = $sessionService->revokeAll('staff', (int)$admin->id);
        self::assertGreaterThanOrEqual(1, $revokedCount);
        self::assertNotNull(ApiSession::findOne((int)$second['session']->id)->revoked_at);
    }

    public function testRoleRestrictionsForNewEndpoints(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $assistant = $this->createAdmin('assistant');
        $group = $this->createGroup('RoleScope');
        $otherGroup = $this->createGroup('RoleScopeOther');
        $this->linkTutorToGroup($tutor, $group);

        Yii::$app->request->setBodyParams([
            'first_name' => 'Forbidden',
            'last_name' => 'Create',
            'email' => 'forbidden_' . bin2hex(random_bytes(4)) . '@functional.test',
            'role' => 'tutor',
        ]);
        $controller = $this->makeStaffController(UsersController::class, $tutor);
        $response = $controller->actionCreateStaff();
        self::assertFalse($response['success']);
        self::assertSame(403, Yii::$app->response->statusCode);

        Yii::$app->request->setBodyParams([]);
        $parentsController = $this->makeStaffController(ParentsController::class, $assistant);
        $parentsResponse = $parentsController->actionIndex();
        self::assertFalse($parentsResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);

        $parentsAdmin = $this->makeStaffController(ParentsController::class, $admin);
        $parentsAdminResponse = $parentsAdmin->actionIndex();
        self::assertTrue($parentsAdminResponse['success']);

        $trainerBody = ['name' => 'Forbidden Trainer', 'value' => 'forbidden'];
        Yii::$app->request->setBodyParams($trainerBody);
        $trainerController = $this->makeStaffController(TrainersController::class, $tutor);
        $trainerResponse = $trainerController->actionCreate();
        self::assertFalse($trainerResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
        Yii::$app->request->setBodyParams([]);

        [$module, $groupModule] = $this->fixtureModule($group);
        $unassignedTutor = $this->createAdmin('tutor');
        Yii::$app->request->setBodyParams([]);
        $gmController = $this->makeStaffController(GroupModulesController::class, $unassignedTutor);
        $gmResponse = $gmController->actionDelete((int)$groupModule->id);
        self::assertFalse($gmResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
        self::assertNotNull(GroupModule::findOne((int)$groupModule->id));

        $gmAssignedController = $this->makeStaffController(GroupModulesController::class, $tutor);
        $gmAssignedResponse = $gmAssignedController->actionDelete((int)$groupModule->id);
        self::assertTrue($gmAssignedResponse['success'], json_encode($gmAssignedResponse, JSON_UNESCAPED_UNICODE));
        self::assertNull(GroupModule::findOne((int)$groupModule->id));

        $student = $this->createStudent('rolescope');
        $this->attachStudentToGroup($student, $otherGroup, '2026-01-01 00:00:00');
        $lesson = new Lesson([
            'group_module_id' => (int)$this->fixtureModule($otherGroup)[1]->id,
            'lesson_number' => 1,
            'starts_at' => '2026-12-25 10:00:00',
            'tutor_id' => (int)$admin->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors()));
        $attendance = new Attendance([
            'lesson_id' => (int)$lesson->id,
            'student_id' => (int)$student->id,
            'status' => Attendance::STATUS_PRESENT,
        ]);
        self::assertTrue($attendance->save(false), json_encode($attendance->getErrors()));

        $attendanceController = $this->makeStaffController(AttendanceController::class, $tutor);
        $attendanceResponse = $attendanceController->actionDelete((int)$attendance->id);
        self::assertFalse($attendanceResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
        self::assertNotNull(Attendance::findOne((int)$attendance->id));

        $homework = new Homework([
            'lesson_id' => (int)$lesson->id,
            'author_id' => (int)$admin->id,
            'title' => 'Scoped homework',
            'description' => 'Scope check',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($homework->save(false), json_encode($homework->getErrors()));
        $homeworkController = $this->makeStaffController(StaffHomeworkController::class, $tutor);
        $homeworkResponse = $homeworkController->actionView((int)$homework->id);
        self::assertFalse($homeworkResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
    }

    private function fixtureModule(Groups $group): array
    {
        $module = new Module([
            'name' => 'Fixture Module ' . bin2hex(random_bytes(4)),
            'lessons_count' => 4,
        ]);
        self::assertTrue($module->save(false), json_encode($module->getErrors()));
        $groupModule = new GroupModule([
            'group_id' => (int)$group->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors()));

        return [$module, $groupModule];
    }

    private function createMediaAssetFixture(Admins $owner, string $purpose, string $prefix): array
    {
        $dir = Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . 'private-media' . DIRECTORY_SEPARATOR . $prefix;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            self::fail('Cannot create test media dir');
        }
        $filename = bin2hex(random_bytes(8)) . '.txt';
        $absolute = $dir . DIRECTORY_SEPARATOR . $filename;
        $content = 'test file ' . $filename;
        file_put_contents($absolute, $content);
        $this->tempFiles[] = $absolute;

        $asset = new MediaAsset();
        $asset->owner_type = MediaAsset::OWNER_STAFF;
        $asset->owner_id = (int)$owner->id;
        $asset->purpose = $purpose;
        $asset->storage_disk = 'private';
        $asset->storage_key = 'private-media/' . $prefix . '/' . $filename;
        $asset->original_name = $filename;
        $asset->mime_type = 'text/plain';
        $asset->size_bytes = strlen($content);
        $asset->checksum_sha256 = hash('sha256', $content);
        $asset->status = MediaAsset::STATUS_ATTACHED;
        $asset->created_at = date('Y-m-d H:i:s');
        $asset->attached_at = date('Y-m-d H:i:s');
        self::assertTrue($asset->save(false), json_encode($asset->getErrors()));

        return [$asset, $absolute];
    }
}
