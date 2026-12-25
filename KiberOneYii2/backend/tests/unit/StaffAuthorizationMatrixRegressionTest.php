<?php

namespace backend\tests\unit;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\ApiSession;
use app\models\Attendance;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Lesson;
use app\models\Module;
use app\models\Tasks;
use app\models\Users;
use backend\components\auth\AuthContext;
use backend\components\auth\CurrentAuthContext;
use backend\components\auth\PrincipalResolver;
use backend\controllers\AdminGroupController;
use backend\controllers\api\v1\staff\AttendanceController;
use backend\controllers\api\v1\staff\UsersController;
use backend\services\auth\PasswordService;
use backend\services\profile\ProfileService;
use backend\services\staff\StaffApiService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Yii;
use yii\db\Transaction;
use yii\web\Application;
use yii\web\ForbiddenHttpException;

final class StaffAuthorizationMatrixRegressionTest extends TestCase
{
    private ?Transaction $transaction = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index-test.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $root = dirname(__DIR__, 3);
        $common = require $root . '/common/config/main.php';
        $local = require $root . '/common/config/main-local.php';
        $config = array_replace_recursive($common, $local, [
            'id' => 'staff-matrix-integration-test',
            'basePath' => $root . '/backend',
            'components' => [
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'staff-matrix-integration-test-key-32',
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
                'apiAuthContext' => [
                    'class' => CurrentAuthContext::class,
                ],
            ],
        ]);

        new Application($config);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (Yii::$app !== null) {
            if (!Yii::$app->has('apiAuthContext')) {
                Yii::$app->set('apiAuthContext', [
                    'class' => CurrentAuthContext::class,
                ]);
            }
            Yii::$app->get('apiAuthContext')->set(null);

            if (Yii::$app->db !== null) {
                Yii::$app->db->open();
                $this->transaction = Yii::$app->db->beginTransaction();
            }
        }
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_SERVER['HTTP_AUTHORIZATION'] = '';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        if (Yii::$app !== null) {
            if (Yii::$app->has('request')) {
                Yii::$app->request->headers->remove('Authorization');
            }
            if (Yii::$app->has('apiAuthContext')) {
                Yii::$app->get('apiAuthContext')->set(null);
            }
            if (Yii::$app->has('user')) {
                Yii::$app->user->setIdentity(null);
            }
        }
        if ($this->transaction !== null && $this->transaction->isActive) {
            $this->transaction->rollBack();
        }
        parent::tearDown();
    }

    public function testGuestReceives401OnStaffEndpoints(): void
    {
        Yii::$app->user->setIdentity(null);
        Yii::$app->get('apiAuthContext')->set(null);
        $_SERVER['HTTP_AUTHORIZATION'] = '';

        $controller = new UsersController('users', Yii::$app);
        Yii::$app->response->statusCode = 200;
        Yii::$app->response->data = null;

        $controller->runAction('index');

        self::assertSame(401, Yii::$app->response->statusCode);
        self::assertFalse(Yii::$app->response->data['success'] ?? true);
        self::assertSame('unauthorized', Yii::$app->response->data['error']['code'] ?? null);
    }

    public function testTutorAndAssistantCanReadPermittedDataAndAreScopedByAssignedGroups(): void
    {
        $tutor = $this->createAdmin(200001, 'tutor');
        $assistant = $this->createAdmin(200002, 'assistant');

        $groupA = $this->createGroup('Группа Тьютора А');
        $groupB = $this->createGroup('Группа Другая Б');

        $this->linkAdminGroup((int)$tutor->id, (int)$groupA->id);
        $this->linkAdminGroup((int)$assistant->id, (int)$groupA->id);

        $studentA = $this->createStudent('StudentInGroupA', (int)$groupA->id);
        $studentB = $this->createStudent('StudentInGroupB', (int)$groupB->id);

        $service = new StaffApiService();

        // 1. Groups listing for tutor: only assigned group A
        $tutorGroups = $service->groups($tutor);
        self::assertTrue($tutorGroups['success']);
        $tutorGroupIds = array_map('intval', array_column($tutorGroups['data'], 'id'));
        self::assertContains((int)$groupA->id, $tutorGroupIds);
        self::assertNotContains((int)$groupB->id, $tutorGroupIds);

        // 2. Groups listing for assistant: only assigned group A
        $assistantGroups = $service->groups($assistant);
        self::assertTrue($assistantGroups['success']);
        $assistantGroupIds = array_map('intval', array_column($assistantGroups['data'], 'id'));
        self::assertContains((int)$groupA->id, $assistantGroupIds);
        self::assertNotContains((int)$groupB->id, $assistantGroupIds);

        // 3. Students listing for tutor: only students from assigned group A
        $tutorStudents = $service->students($tutor, []);
        self::assertTrue($tutorStudents['success']);
        $tutorStudentIds = array_map('intval', array_column($tutorStudents['students'], 'id'));
        self::assertContains((int)$studentA->id, $tutorStudentIds);
        self::assertNotContains((int)$studentB->id, $tutorStudentIds);

        // 4. Students listing for assistant: only students from assigned group A
        $assistantStudents = $service->students($assistant, []);
        self::assertTrue($assistantStudents['success']);
        $assistantStudentIds = array_map('intval', array_column($assistantStudents['students'], 'id'));
        self::assertContains((int)$studentA->id, $assistantStudentIds);
        self::assertNotContains((int)$studentB->id, $assistantStudentIds);

        // 5. Attendance reading succeeds
        $tutorAttendance = $service->attendance($tutor);
        self::assertTrue($tutorAttendance['success']);
    }

    public function testAttendanceListIsScopedByGroupsAndSaveValidatesRecords(): void
    {
        $tutor = $this->createAdmin(200030, 'tutor');
        $groupA = $this->createGroup('Группа Посещаемости А');
        $groupB = $this->createGroup('Группа Посещаемости Б');
        $this->linkAdminGroup((int)$tutor->id, (int)$groupA->id);

        $studentA = $this->createStudent('AttendanceStudentA', (int)$groupA->id);
        $studentB = $this->createStudent('AttendanceStudentB', (int)$groupB->id);

        $module = new Module();
        $module->name = 'Модуль Посещаемости ' . uniqid();
        $module->lessons_count = 2;
        $module->save(false);

        $moduleA = $this->createGroupModule((int)$groupA->id, (int)$module->id);
        $moduleB = $this->createGroupModule((int)$groupB->id, (int)$module->id);
        $lessonA = $this->createLesson((int)$moduleA->id);
        $lessonB = $this->createLesson((int)$moduleB->id);

        $attendanceA = $this->createAttendance((int)$lessonA->id, (int)$studentA->id, Attendance::STATUS_PRESENT);
        $attendanceB = $this->createAttendance((int)$lessonB->id, (int)$studentB->id, Attendance::STATUS_PRESENT);

        $service = new StaffApiService();

        // 1. Список скоупится по группам: тьютор видит записи только своей группы.
        $list = $service->attendance($tutor);
        self::assertTrue($list['success']);
        $listedIds = array_map('intval', array_column($list['data'], 'id'));
        self::assertContains((int)$attendanceA->id, $listedIds);
        self::assertNotContains((int)$attendanceB->id, $listedIds);

        // 2. Сохранение валидирует запись через AttendanceRecordForm.
        $missingStudent = $service->saveAttendance($tutor, [['status' => Attendance::STATUS_PRESENT]]);
        self::assertFalse($missingStudent['success']);
        self::assertArrayHasKey('errors', $missingStudent);

        $invalidStatus = $service->saveAttendance($tutor, [
            ['student_id' => (int)$studentA->id, 'lesson_id' => (int)$lessonA->id, 'status' => 'не-статус'],
        ]);
        self::assertFalse($invalidStatus['success']);

        // 3. Сохранение на занятие чужой группы запрещено.
        $forbidden = $service->saveAttendance($tutor, [
            ['student_id' => (int)$studentB->id, 'lesson_id' => (int)$lessonB->id, 'status' => Attendance::STATUS_PRESENT],
        ]);
        self::assertFalse($forbidden['success']);
        self::assertSame(403, $forbidden['status'] ?? 0);

        // 4. Корректное сохранение обновляет запись в разрешённой группе.
        $saved = $service->saveAttendance($tutor, [
            ['student_id' => (int)$studentA->id, 'lesson_id' => (int)$lessonA->id, 'status' => Attendance::STATUS_ABSENT],
        ]);
        self::assertTrue($saved['success']);
        $refreshed = Attendance::findOne((int)$attendanceA->id);
        self::assertNotNull($refreshed);
        self::assertSame(Attendance::STATUS_ABSENT, $refreshed->status);
    }

    public function testAttendanceControllerVerbsAreSplitPerAction(): void
    {
        // Один экшен на глагол: index accepts only GET, save accepts only POST.
        $verbs = (new AttendanceController('attendance', Yii::$app))->verbs();

        self::assertSame(['GET', 'OPTIONS'], $verbs['index'] ?? null);
        self::assertSame(['POST', 'OPTIONS'], $verbs['save'] ?? null);
    }

    public function testTutorAndAssistantReceive403OnAdministrativeMutations(): void
    {
        $tutor = $this->createAdmin(200003, 'tutor');
        $assistant = $this->createAdmin(200004, 'assistant');
        $group = $this->createGroup('Группа Для Мутаций');
        $targetStaff = $this->createAdmin(200005, 'tutor');

        $service = new StaffApiService();

        // 1. Group creation blocked
        $resCreate = $service->createGroup($tutor, ['name' => 'Запретная Группа']);
        self::assertFalse($resCreate['success']);
        self::assertSame('Доступ запрещён.', $resCreate['message']);

        // 2. Group update blocked
        $resUpdate = $service->updateGroup($tutor, (int)$group->id, ['name' => 'Новое Имя']);
        self::assertFalse($resUpdate['success']);
        self::assertSame('Доступ запрещён.', $resUpdate['message']);

        // 3. Group delete blocked
        $resDelete = $service->deleteGroup($assistant, (int)$group->id);
        self::assertFalse($resDelete['success']);
        self::assertSame('Доступ запрещён.', $resDelete['message']);

        // 4. Staff role update blocked
        $resRole = $service->updateStaffRole($tutor, ['id' => (int)$targetStaff->id, 'role' => 'admin']);
        self::assertFalse($resRole['success']);
        self::assertSame('Доступ запрещён.', $resRole['message']);

        // 5. Staff groups update blocked
        $resGroups = $service->updateStaffGroups($assistant, ['id' => (int)$targetStaff->id, 'groups' => [(int)$group->id]]);
        self::assertFalse($resGroups['success']);
        self::assertSame('Доступ запрещён.', $resGroups['message']);

        // 6. Controller endpoints: runAction('staff-list') & runAction('update-staff') return 403 for non-admin
        $this->authenticateAs($tutor);
        $controller = new UsersController('users', Yii::$app);

        Yii::$app->response->statusCode = 200;
        Yii::$app->response->data = null;
        $staffList = $controller->runAction('staff-list');
        self::assertFalse($staffList['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
        self::assertSame('forbidden', $staffList['error']['code'] ?? null);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['id'] = (int)$targetStaff->id;
        Yii::$app->response->statusCode = 200;
        Yii::$app->response->data = null;
        $updateStaff = $controller->runAction('update-staff');
        self::assertFalse($updateStaff['success']);
        self::assertSame(403, Yii::$app->response->statusCode);
        self::assertSame('forbidden', $updateStaff['error']['code'] ?? null);
    }

    public function testAdminCannotModifySuperadminProfileRoleGroupsPasswordOrDelete(): void
    {
        $superadmin = Admins::findOne(1);
        if ($superadmin === null) {
            $superadmin = new Admins();
            $superadmin->id = 1;
            $superadmin->email = 'superadmin@kiberone.local';
            $superadmin->first_name = 'Super';
            $superadmin->last_name = 'Admin';
            $superadmin->role = 'superadmin';
            $superadmin->password = Yii::$app->security->generatePasswordHash('SecretPassword123!');
            $superadmin->save(false);
        }

        $admin = $this->createAdmin(200006, 'admin');
        $group = $this->createGroup('Группа Суперадмина');

        $staffService = new StaffApiService();
        $profileService = new ProfileService();
        $passwordService = new PasswordService();

        // 1. Role modification blocked
        $resRole = $staffService->updateStaffRole($admin, ['id' => 1, 'role' => 'tutor']);
        self::assertFalse($resRole['success']);
        self::assertSame('Суперадмина может менять только суперадмин.', $resRole['message']);

        // 2. Groups update blocked
        $resGroups = $staffService->updateStaffGroups($admin, ['id' => 1, 'groups' => [(int)$group->id]]);
        self::assertFalse($resGroups['success']);
        self::assertSame('Суперадмина может менять только суперадмин.', $resGroups['message']);

        // 3. Profile update blocked
        $resProfile = $profileService->adminUpdateStaff($admin, 1, ['first_name' => 'Взломан']);
        self::assertFalse($resProfile['success']);
        self::assertSame('Суперадмин изменяет личные данные только в собственном профиле.', $resProfile['message']);

        // 4. Temporary password issue blocked
        $resPass = $passwordService->issueTemporaryPassword($admin, PrincipalResolver::ACTOR_STAFF, 1);
        self::assertFalse($resPass['success']);
        self::assertSame(403, $resPass['status']);
        self::assertSame('Пароль суперадмина меняется только им самим в личном кабинете.', $resPass['message']);

        // 5. Deletion of superadmin blocked
        $superadmin->clearErrors();
        self::assertTrue($superadmin->isSuperAdmin());
        $deleteResult = $superadmin->delete();
        self::assertFalse($deleteResult);
        self::assertTrue($superadmin->hasErrors('id'));
        self::assertStringContainsString('Системный суперадмин не может быть удалён.', (string)$superadmin->getFirstError('id'));

        // 6. AdminGroupController blocks assigning groups to superadmin by another admin
        $this->setAuth($admin, ['admin']);
        $adminGroupController = new AdminGroupController('admin-group', Yii::$app);
        $link = new AdminGroup();
        $link->admin_id = 1;
        $link->group_id = (int)$group->id;

        $caughtException = null;
        try {
            $reflection = new ReflectionMethod($adminGroupController, 'beforeValidateCrudCreate');
            $reflection->setAccessible(true);
            $reflection->invoke($adminGroupController, $link);
        } catch (ForbiddenHttpException $exception) {
            $caughtException = $exception;
        }
        self::assertInstanceOf(ForbiddenHttpException::class, $caughtException);
        self::assertSame('Группы суперадмина нельзя изменять из другого аккаунта.', $caughtException->getMessage());
    }

    public function testAdminCannotAssignSuperadminRole(): void
    {
        $admin = $this->createAdmin(200007, 'admin');
        $target = $this->createAdmin(200008, 'tutor');

        $staffService = new StaffApiService();
        $profileService = new ProfileService();

        // 1. Via StaffApiService::updateStaffRole
        $resRole = $staffService->updateStaffRole($admin, ['id' => (int)$target->id, 'role' => 'superadmin']);
        self::assertFalse($resRole['success']);
        self::assertSame('Суперадмин задаётся только системной настройкой.', $resRole['message']);

        // 2. Via ProfileService::adminUpdateStaff
        $resProfile = $profileService->adminUpdateStaff($admin, (int)$target->id, ['role' => 'superadmin']);
        self::assertFalse($resProfile['success']);
        self::assertSame('Superadmin is controlled by system settings.', $resProfile['message']);

        // 3. Via direct model beforeSave validation
        $target->role = 'superadmin';
        self::assertFalse($target->save());
        self::assertTrue($target->hasErrors('role'));
        self::assertStringContainsString('Суперадмин задаётся только системной настройкой.', (string)$target->getFirstError('role'));
    }

    public function testActorCannotBeSpoofedViaQueryBodyOrId(): void
    {
        $tutor = $this->createAdmin(200009, 'tutor');
        $this->authenticateAs($tutor);

        $_GET['id'] = 1;
        $_GET['actor_id'] = 1;
        $_GET['admin_id'] = 1;
        $_POST['id'] = 1;
        $_POST['actor_id'] = 1;
        $_POST['admin_id'] = 1;

        $controller = new UsersController('users', Yii::$app);

        $action = new \yii\base\Action('index', $controller);
        self::assertTrue($controller->beforeAction($action));

        $reflection = new ReflectionMethod($controller, 'getActor');
        $reflection->setAccessible(true);
        /** @var Admins $resolvedActor */
        $resolvedActor = $reflection->invoke($controller);

        self::assertSame((int)$tutor->id, (int)$resolvedActor->id);
        self::assertNotSame(1, (int)$resolvedActor->id);
    }

    /**
     * @dataProvider staffControllerProvider
     */
    public function testControllerExtendsBaseStaffApiController(string $relativePath): void
    {
        $source = $this->repoFile($relativePath);

        $this->assertStringContainsString('extends BaseStaffApiController', $source);
        $this->assertStringNotContainsString('extends BaseApiController', $source);
    }

    public function testBaseStaffApiControllerEnforcesActorAndRoleMatrix(): void
    {
        $source = $this->repoFile('backend/controllers/api/v1/staff/BaseStaffApiController.php');
        $resolver = $this->repoFile('backend/components/auth/PrincipalResolver.php');
        $service = $this->repoFile('backend/services/staff/StaffApiService.php');

        $this->assertStringContainsString('class BaseStaffApiController extends BaseApiController', $source);
        $this->assertStringContainsString('requireStaff()', $source);
        $this->assertStringContainsString('$this->staffContext', $source);
        $this->assertStringContainsString("'actor-type-denied'", $source);
        $this->assertStringContainsString("'role-denied'", $source);
        $this->assertStringContainsString("'superadmin'", $source);
        $this->assertStringContainsString("'admin'", $source);
        $this->assertStringContainsString("'tutor'", $source);
        $this->assertStringContainsString("'assistant'", $source);
        $this->assertStringContainsString('$roles[] = \'admin\';', $resolver);
        $this->assertStringContainsString('canReadAssignedGroups', $service);
        $this->assertStringContainsString("['tutor', 'assistant']", $service);
    }

    public function testUsersAndAttendanceAreStaffRoutesNotAdminOnly(): void
    {
        $config = $this->repoFile('backend/config/main.php');
        $users = $this->repoFile('backend/controllers/api/v1/staff/UsersController.php');
        $attendance = $this->repoFile('backend/controllers/api/v1/staff/AttendanceController.php');

        $this->assertStringContainsString("'GET api/v1/staff/users' => 'api/v1/staff/users/index'", $config);
        $this->assertStringContainsString("'GET api/v1/staff/attendance' => 'api/v1/staff/attendance/index'", $config);
        $this->assertStringContainsString('class UsersController extends BaseStaffApiController', $users);
        $this->assertStringContainsString('class AttendanceController extends BaseStaffApiController', $attendance);
        $this->assertStringContainsString('return $this->serviceResult((new StaffApiService())->students($this->getActor(), Yii::$app->request->get()));', $users);
        $this->assertStringContainsString('return $this->serviceResult((new StaffApiService())->attendance($this->getActor()));', $attendance);
    }

    public function testFrontendAdminOnlyRoutesAreGuarded(): void
    {
        $guard = $this->frontendFile('src/features/auth/lib/authGuard.js');
        $router = $this->frontendFile('src/app/router/index.js');

        $this->assertStringContainsString("to.name === 'administration'", $guard);
        $this->assertStringNotContainsString("'files-analytics'", $guard);
        $this->assertStringNotContainsString('DiskAnalyticsView', $router);
        $this->assertStringNotContainsString('DevicesView', $router);
        $this->assertStringNotContainsString('FilesView', $router);
    }

    /**
     * @dataProvider staffControllerProvider
     */
    public function testNoScatteredRequireStaffCalls(string $relativePath): void
    {
        $source = $this->repoFile($relativePath);
        $this->assertStringNotContainsString('$this->requireStaff()', $source);
    }

    public function testRoleUpdateAndSuperadminProtectionsExist(): void
    {
        $staffService = $this->repoFile('backend/services/staff/StaffApiService.php');
        $profileService = $this->repoFile('backend/services/profile/ProfileService.php');
        $passwordService = $this->repoFile('backend/services/auth/PasswordService.php');
        $admins = $this->repoFile('backend/models/Admins.php');
        $usersController = $this->repoFile('backend/controllers/api/v1/staff/UsersController.php');
        $staffSerializer = $this->repoFile('backend/serializers/StaffDomainSerializer.php');
        $accountSerializer = $this->repoFile('backend/serializers/AccountSerializer.php');

        $this->assertStringContainsString('public function isSuperAdmin(): bool', $admins);
        $this->assertStringContainsString('KIBERONE_SUPERADMIN_IDS', $admins);
        $this->assertStringContainsString('currentIdentityIsSuperAdmin', $admins);
        $this->assertStringContainsString('hasProtectedProfileChanges', $admins);
        $this->assertStringContainsString("Yii::\$app->has('apiAuthContext')", $admins);
        $this->assertStringContainsString('isSuperAdminRoleValue', $admins);
        $this->assertStringContainsString('canManageStaffTarget', $staffService);
        $this->assertStringContainsString('isSuperAdmin()', $staffService);
        $this->assertStringContainsString('Cannot demote the last administrator', $profileService);
        $this->assertStringContainsString('canUpdateStaff', $profileService);
        $this->assertStringContainsString('$actor instanceof Admins && $actor->isSuperAdmin()', $passwordService);
        $this->assertStringContainsString('Пароль суперадмина меняется только им самим', $passwordService);
        $this->assertStringContainsString('public function beforeDelete()', $admins);
        $this->assertStringContainsString('Системный суперадмин не может быть удалён', $admins);
        $this->assertStringContainsString('public function viewStaff(Admins $actor, int $id): array', $profileService);
        $this->assertStringContainsString("'can_edit' => \$actor->isAdmin() && (\$isSelf || !\$admin->isSuperAdmin())", $profileService);
        // Список сотрудников сериализуется StaffDomainSerializer; контроллер делегирует сервису.
        $this->assertStringContainsString('StaffApiService())->staffList(', $usersController);
        $this->assertStringContainsString('$isSuperAdmin = $admin instanceof Admins ? $admin->isSuperAdmin()', $staffSerializer);
        $this->assertStringContainsString("'isSuperAdmin' => \$isSuperAdmin", $staffSerializer);
        $this->assertStringContainsString('$isSuperAdmin = $actor instanceof Admins && $actor->isSuperAdmin();', $accountSerializer);
        $this->assertStringContainsString("Role::normalize(\$actor->role ?? null)", $accountSerializer);
        $this->assertStringContainsString("\$account['isSuperAdmin'] = \$isSuperAdmin;", $accountSerializer);
    }

    public function testAdminFormsRejectUnrenderedSafeAttributes(): void
    {
        $crud = $this->repoFile('backend/controllers/AdminCrudController.php');
        $admins = $this->repoFile('backend/controllers/AdminsController.php');
        $users = $this->repoFile('backend/controllers/UsersController.php');
        $parents = $this->repoFile('backend/controllers/ParentsController.php');

        $this->assertStringContainsString('protected function loadCrudModel(ActiveRecord $model): bool', $crud);
        $this->assertStringContainsString('array_intersect_key($payload, $allowed)', $crud);
        $this->assertStringContainsString('$this->loadCrudModel($model)', $crud);
        $this->assertStringNotContainsString('$model->load($this->request->post())', $crud);

        $this->assertStringContainsString('private function loadAdminForm(Admins $model): bool', $admins);
        $this->assertStringContainsString('private function loadUserForm(Users $model): bool', $users);
        $this->assertStringContainsString('private function loadParentForm(Parents $model): bool', $parents);
        $this->assertStringContainsString('$identity = $this->currentStaff();', $users);
        $this->assertStringContainsString('$isAdmin = $identity->isAdmin();', $users);
        $this->assertStringContainsString('return $identity->isAdmin();', $users);

        foreach ([$admins, $users, $parents] as $source) {
            $this->assertStringContainsString('array_intersect_key(', $source);
        }
    }

    public function testLegacyStaffApiControllersAreDeleted(): void
    {
        foreach ([
            'backend/controllers/ApiController.php',
            'backend/controllers/ApiUserController.php',
            'backend/controllers/ApiParentController.php',
            'backend/components/auth/LegacyApiSessionBridgeAuth.php',
        ] as $path) {
            $this->assertFileDoesNotExist($this->repoPath($path), "{$path} must stay deleted.");
        }
    }

    public function testAdminGroupControllerCannotMutateSuperadminLinksWithoutSuperadminActor(): void
    {
        $source = $this->repoFile('backend/controllers/AdminGroupController.php');

        $this->assertStringContainsString('private function assertCanManageAdminGroup(AdminGroup $model): void', $source);
        $this->assertStringContainsString('$this->assertCanManageAdminGroup($model);', $source);
        $this->assertStringContainsString('beforeValidateCrudCreate', $source);
        $this->assertStringContainsString('(int)$admin->id === (int)Yii::$app->user->id', $source);
        $this->assertStringContainsString('!$admin->isSuperAdmin()', $source);
    }

    public function testGroupsApiHasExplicitUpdateEndpoint(): void
    {
        $config = $this->repoFile('backend/config/main.php');
        $controller = $this->repoFile('backend/controllers/api/v1/staff/GroupsController.php');
        $service = $this->repoFile('backend/services/staff/StaffApiService.php');
        $serializer = $this->repoFile('backend/serializers/StaffDomainSerializer.php');
        $frontendStore = $this->frontendFile('src/features/staff/stores/groupsStore.js');
        $frontendPage = $this->frontendFile('src/features/staff/views/GroupView.vue');

        $this->assertStringContainsString("'POST api/v1/staff/groups/update' => 'api/v1/staff/groups/update'", $config);
        $this->assertStringContainsString("'PATCH api/v1/staff/groups/<id:\\d+>' => 'api/v1/staff/groups/update'", $config);
        $this->assertStringContainsString("'update' => ['PATCH', 'POST', 'OPTIONS']", $controller);
        $this->assertStringContainsString('public function actionUpdate(): array', $controller);
        $this->assertStringContainsString('public function updateGroup(Admins $actor, int $id, array $data): array', $service);
        $this->assertStringContainsString("'day' => \$group['day'] ?? \$group->day ?? null", $serializer);
        $this->assertStringContainsString("'time' => \$group['time'] ?? \$group->time ?? null", $serializer);
        $this->assertStringContainsString('api.patch(apiConfig.updateGroup(id), groupData)', $frontendStore);
        $this->assertStringContainsString('selectGroupFromPicker', $frontendPage);
        $this->assertStringContainsString('openEditGroupForm(selectedGroup)', $frontendPage);
        $this->assertStringContainsString('removeGroup(selectedGroup)', $frontendPage);
    }

    public function testMeProfileControllersForceActorId(): void
    {
        $staff = $this->repoFile('backend/controllers/api/v1/staff/ProfileController.php');
        $student = $this->repoFile('backend/controllers/api/v1/student/ProfileController.php');
        $parent = $this->repoFile('backend/controllers/api/v1/parent/ProfileController.php');

        $this->assertStringNotContainsString("request->get('id'", $staff);
        $this->assertStringNotContainsString("request->post('id'", $staff);
        $this->assertStringContainsString('staffContext->actor->id', $staff);
        $this->assertStringNotContainsString("request->get('id'", $student);
        $this->assertStringContainsString('context->actor->id', $student);
        $this->assertStringNotContainsString("request->get('id'", $parent);
        $this->assertStringContainsString('context->actor->id', $parent);
    }

    public function testAdminCanDeleteStaffAndCleanupRelatedRecords(): void
    {
        $actor = $this->createAdmin(200020, 'admin');
        $target = $this->createAdmin(200021, 'assistant');
        $group = $this->createGroup('Группа Удаляемого');
        $this->linkAdminGroup((int)$target->id, (int)$group->id);

        $task = new Tasks();
        $task->title = 'Задача удаляемого сотрудника';
        $task->admin_id = (int)$target->id;
        $task->direction = 'task';
        $task->save(false);

        $this->authenticateAs($target);

        $service = new StaffApiService();
        $result = $service->deleteStaff($actor, (int)$target->id);

        self::assertTrue($result['success']);
        self::assertNull(Admins::findOne((int)$target->id));
        self::assertSame(0, (int)AdminGroup::find()->where(['admin_id' => (int)$target->id])->count());
        self::assertSame(0, (int)Tasks::find()->where(['admin_id' => (int)$target->id])->count());
        self::assertSame(
            0,
            (int)ApiSession::find()
                ->where(['actor_type' => PrincipalResolver::ACTOR_STAFF, 'actor_id' => (int)$target->id])
                ->andWhere(['revoked_at' => null])
                ->count()
        );

        self::assertFalse($service->deleteStaff($actor, (int)$actor->id)['success']);
        self::assertFalse($service->deleteStaff($target, (int)$actor->id)['success']);
        self::assertFalse($service->deleteStaff($actor, 999999)['success']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function staffControllerProvider(): array
    {
        return [
            'AttendanceController' => ['backend/controllers/api/v1/staff/AttendanceController.php'],
            'GroupsController' => ['backend/controllers/api/v1/staff/GroupsController.php'],
            'HomeworkController' => ['backend/controllers/api/v1/staff/HomeworkController.php'],
            'ModulesController' => ['backend/controllers/api/v1/staff/ModulesController.php'],
            'ProfileController' => ['backend/controllers/api/v1/staff/ProfileController.php'],
            'TasksController' => ['backend/controllers/api/v1/staff/TasksController.php'],
            'UsersController' => ['backend/controllers/api/v1/staff/UsersController.php'],
        ];
    }

    private function createAdmin(int $id, string $role): Admins
    {
        $admin = Admins::findOne($id) ?: new Admins();
        $admin->id = $id;
        $admin->email = "staff_{$id}_" . uniqid() . "@test.local";
        $admin->first_name = 'StaffFirst' . $id;
        $admin->last_name = 'StaffLast' . $id;
        $admin->role = $role;
        $admin->password = Yii::$app->security->generatePasswordHash('SecretPassword123!');
        $admin->save(false);

        return $admin;
    }

    private function createGroup(string $name): Groups
    {
        $group = new Groups();
        $group->name = $name;
        $group->day = 'Суббота';
        $group->time = '10:00';
        $group->save(false);

        return $group;
    }

    private function linkAdminGroup(int $adminId, int $groupId): AdminGroup
    {
        $link = new AdminGroup();
        $link->admin_id = $adminId;
        $link->group_id = $groupId;
        $link->save(false);

        return $link;
    }

    private function createStudent(string $name, int $groupId): Users
    {
        $user = new Users();
        $user->first_name = $name;
        $user->last_name = 'TestStudent';
        $user->email = strtolower($name) . '_' . uniqid() . '@student.local';
        $user->password = Yii::$app->security->generatePasswordHash('SecretPassword123!');
        $user->save(false);

        if ($groupId > 0) {
            $m = new \app\models\StudentGroupMembership([
                'student_id' => $user->id,
                'group_id' => $groupId,
                'joined_at' => date('Y-m-d H:i:s'),
                'status' => \app\models\StudentGroupMembership::STATUS_ACTIVE,
            ]);
            $m->save(false);
        }

        return $user;
    }

    private function createGroupModule(int $groupId, int $moduleId): GroupModule
    {
        $module = new GroupModule();
        $module->group_id = $groupId;
        $module->module_id = $moduleId;
        $module->status = GroupModule::STATUS_PLANNED;
        $module->save(false);

        return $module;
    }

    private function createLesson(int $groupModuleId): Lesson
    {
        $lesson = new Lesson();
        $lesson->group_module_id = $groupModuleId;
        $lesson->starts_at = date('Y-m-d H:i:s');
        $lesson->status = Lesson::STATUS_SCHEDULED;
        $lesson->save(false);

        return $lesson;
    }

    private function createAttendance(int $lessonId, int $studentId, string $status): Attendance
    {
        $attendance = new Attendance();
        $attendance->lesson_id = $lessonId;
        $attendance->student_id = $studentId;
        $attendance->status = $status;
        $attendance->save(false);

        return $attendance;
    }

    private function authenticateAs(Admins $actor): string
    {
        $token = bin2hex(random_bytes(32));
        $session = new ApiSession();
        $session->actor_type = PrincipalResolver::ACTOR_STAFF;
        $session->actor_id = (int)$actor->id;
        $session->token_hash = hash('sha256', $token);
        $session->created_at = date('Y-m-d H:i:s');
        $session->last_used_at = date('Y-m-d H:i:s');
        $session->expires_at = date('Y-m-d H:i:s', time() + 3600);
        $session->save(false);

        Yii::$app->request->headers->set('Authorization', 'Bearer ' . $token);
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

        $this->setAuth($actor, [$actor->role]);

        return $token;
    }

    /**
     * @param string[] $roles
     */
    private function setAuth(Admins $actor, array $roles): void
    {
        Yii::$app->user->setIdentity($actor);
        $context = new AuthContext(
            PrincipalResolver::ACTOR_STAFF,
            (int)$actor->id,
            $actor,
            $roles
        );
        Yii::$app->get('apiAuthContext')->set($context);
    }

    private function repoFile(string $path): string
    {
        $contents = file_get_contents($this->repoPath($path));
        self::assertIsString($contents);

        return $contents;
    }

    private function frontendFile(string $path): string
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'KiberOne' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        self::assertIsString($contents);

        return $contents;
    }

    private function repoPath(string $path): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}

