<?php

namespace backend\tests\unit;

use backend\controllers\AdminsController;
use backend\controllers\ParentsController;
use backend\controllers\trait\CredentialActionsTrait;
use backend\controllers\UsersController as WebUsersController;
use backend\controllers\api\v1\media\MediaController;
use backend\controllers\api\v1\staff\GroupsController as ApiGroupsController;
use backend\controllers\api\v1\staff\UsersController as ApiUsersController;
use backend\services\staff\StaffApiService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\NotFoundHttpException;
use yii\web\UnauthorizedHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

/**
 * Инварианты унификации credential-действий админ-панели:
 *  (a) AdminsController, ParentsController и UsersController берут действия
 *      смены пароля, выдачи временного пароля и массового удаления из общего
 *      CredentialActionsTrait, а различия заданы hook-методами;
 *  (b) поведение действий: мутации POST-only (GET → 405), гость без сессии
 *      → 401, не-администраторский состав → 403;
 *  (c) мёртвые api-маршруты (assign-students, transfer-student, transfer)
 *      удалены из конфигурации и контроллеров, сервисный слой сохранён.
 */
final class CredentialActionsUnificationTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    private const CREDENTIAL_CONTROLLERS = [
        'admins' => AdminsController::class,
        'parents' => ParentsController::class,
        'users' => WebUsersController::class,
    ];

    private const CREDENTIAL_ACTIONS = ['change-password', 'issue-temporary-password', 'delete-multiple'];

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

    // ------------------------------------------------------------------
    // (a) общее подключение trait'а
    // ------------------------------------------------------------------

    public function testEveryCredentialControllerImplementsActionsFromTheSharedTrait(): void
    {
        $traitFile = realpath(dirname(__DIR__, 2) . '/controllers/trait/CredentialActionsTrait.php');
        self::assertIsString($traitFile);

        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            self::assertContains(CredentialActionsTrait::class, class_uses($class) ?: [], "$class must use CredentialActionsTrait");

            foreach (['actionChangePassword', 'actionIssueTemporaryPassword', 'actionDeleteMultiple'] as $method) {
                self::assertTrue(method_exists($class, $method), "$class::$method must exist");
                $reflection = new ReflectionMethod($class, $method);
                self::assertSame(
                    $traitFile,
                    realpath($reflection->getFileName()),
                    "$class::$method must be provided by the shared trait, not a controller-local copy"
                );
            }
        }
    }

    public function testControllersDoNotDuplicateCredentialActionBodies(): void
    {
        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            $source = file_get_contents((new ReflectionClass($class))->getFileName());
            self::assertIsString($source);
            self::assertStringNotContainsString('function actionIssueTemporaryPassword', $source, "$class must not re-declare the issue action");
            self::assertStringNotContainsString('function actionDeleteMultiple', $source, "$class must not re-declare the bulk delete action");
        }
    }

    public function testParentsControllerKeepsItsDeliberateDivergenceHooks(): void
    {
        $source = $this->repoFile('backend/controllers/ParentsController.php');

        // Parents намеренно расходится flash-логикой и редиректом на referrer.
        self::assertStringContainsString('credentialFlashTemporaryPasswordIssued', $source);
        self::assertStringContainsString('credentialIssuedRedirect', $source);
        self::assertStringContainsString('Передайте его родителю вручную.', $source);

        // Остальные контроллеры используют значения hook'ов по умолчанию:
        // иная flash-/редирект-логика успешной выдачи — только намеренное
        // расхождение ParentsController.
        foreach ([AdminsController::class, WebUsersController::class] as $class) {
            $source = (string)file_get_contents((new ReflectionClass($class))->getFileName());
            self::assertStringNotContainsString('credentialFlashTemporaryPasswordIssued', $source, "$class must use the default issue flash hook");
            self::assertStringNotContainsString('credentialIssuedRedirect', $source, "$class must use the default issue redirect hook");
        }
    }

    // ------------------------------------------------------------------
    // (b) поведение действий
    // ------------------------------------------------------------------

    public function testCredentialActionsRejectGuestsWithoutSession(): void
    {
        Yii::$app->request->headers->set('Accept', 'application/json');
        Yii::$app->user->setIdentity(null);
        $_SERVER['REQUEST_METHOD'] = 'POST';

        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            foreach (self::CREDENTIAL_ACTIONS as $action) {
                try {
                    (new $class($route, Yii::$app))->runAction($action);
                    self::fail("$route/$action must reject a guest without a session.");
                } catch (UnauthorizedHttpException $exception) {
                    self::assertSame(401, $exception->statusCode, "$route/$action guest status code");
                }
            }
        }
    }

    public function testPostOnlyMutationsReturnMethodNotAllowedForGet(): void
    {
        $admin = $this->createAdmin('admin');
        Yii::$app->user->setIdentity($admin);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Yii::$app->request->headers->set('Accept', 'application/json');

        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            foreach (['issue-temporary-password', 'delete-multiple'] as $action) {
                try {
                    (new $class($route, Yii::$app))->runAction($action);
                    self::fail("$route/$action must reject GET.");
                } catch (MethodNotAllowedHttpException $exception) {
                    self::assertSame(405, $exception->statusCode, "$route/$action GET status code");
                }
            }
        }
    }

    public function testChangePasswordStaysAvailableForGetButRequiresAnExistingRecord(): void
    {
        $admin = $this->createAdmin('admin');
        Yii::$app->user->setIdentity($admin);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            try {
                (new $class($route, Yii::$app))->runAction('change-password', ['id' => 999999999]);
                self::fail("$route/change-password must not render for a missing record.");
            } catch (NotFoundHttpException $exception) {
                self::assertSame(404, $exception->statusCode, "$route/change-password missing record status code");
            }
        }
    }

    public function testNonAdminStaffIsForbiddenFromCredentialMutations(): void
    {
        $tutor = $this->createAdmin('tutor');
        Yii::$app->user->setIdentity($tutor);
        $_SERVER['REQUEST_METHOD'] = 'POST';

        foreach (self::CREDENTIAL_CONTROLLERS as $route => $class) {
            foreach (['issue-temporary-password', 'delete-multiple'] as $action) {
                try {
                    (new $class($route, Yii::$app))->runAction($action);
                    self::fail("$route/$action must reject non-admin staff.");
                } catch (ForbiddenHttpException $exception) {
                    self::assertSame(403, $exception->statusCode, "$route/$action tutor status code");
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // (c) удаление мёртвых маршрутов
    // ------------------------------------------------------------------

    public function testDeadTransferAndAssignRoutesAreRemovedFromConfig(): void
    {
        $config = $this->repoFile('backend/config/main.php');

        foreach ([
            'api/v1/staff/groups/assign-students',
            'api/v1/staff/groups/transfer-student',
            'api/v1/staff/students/transfer',
            'api/v1/staff/students/<id:\d+>/transfer',
            'api/v1/staff/users/transfer',
        ] as $deadFragment) {
            self::assertStringNotContainsString($deadFragment, $config, "Мёртвый маршрут должен остаться удалённым: $deadFragment");
        }
    }

    public function testDeadApiActionsAndVerbEntriesAreRemoved(): void
    {
        $groups = new ReflectionClass(ApiGroupsController::class);
        self::assertFalse($groups->hasMethod('actionAssignStudents'));
        self::assertFalse($groups->hasMethod('actionTransferStudent'));

        $users = new ReflectionClass(ApiUsersController::class);
        self::assertFalse($users->hasMethod('actionTransfer'));

        $groupsVerbs = (new ApiGroupsController('groups', Yii::$app))->verbs();
        self::assertArrayNotHasKey('assign-students', $groupsVerbs);
        self::assertArrayNotHasKey('transfer-student', $groupsVerbs);

        $usersVerbs = (new ApiUsersController('users', Yii::$app))->verbs();
        self::assertArrayNotHasKey('transfer', $usersVerbs);
    }

    public function testTransferServiceMethodsRemainForDirectScenarioTests(): void
    {
        // Сценарные тесты (CrudScenariosTest и др.) вызывают сервис напрямую,
        // поэтому сервисный слой сохраняется даже после удаления HTTP-маршрутов.
        self::assertTrue(method_exists(StaffApiService::class, 'assignStudents'));
        self::assertTrue(method_exists(StaffApiService::class, 'transferStudent'));
    }

    public function testRemovedRoutesAreAbsentFromGeneratedOpenApiSpec(): void
    {
        $specFile = dirname(__DIR__, 2) . '/web/openapi.yaml';
        self::assertFileExists($specFile);
        $spec = (string)file_get_contents($specFile);

        foreach ([
            '/staff/groups/assign-students',
            '/staff/groups/transfer-student',
            '/staff/students/transfer',
            '/staff/students/{id}/transfer',
            '/auth/logout-all',
            '/chats/update',
            '/chats/{id}',
            '/staff/attendance/by-date',
        ] as $deadPath) {
            self::assertStringNotContainsString($deadPath, $spec, "Мёртвый путь не должен попадать в openapi: $deadPath");
        }
    }

    /**
     * Маршрут выдачи медиа восстановлен как аутентифицированный (ранее числился
     * мёртвым): он присутствует в конфигурации и openapi, а экшен download не
     * входит в публичные действия контроллера.
     */
    public function testMediaDownloadRouteIsAliveAndAuthenticated(): void
    {
        $config = $this->repoFile('backend/config/main.php');
        self::assertStringContainsString('api/v1/media/assets/', $config, "Маршрут загрузки медиа должен быть в конфигурации");

        $specFile = dirname(__DIR__, 2) . '/web/openapi.yaml';
        self::assertFileExists($specFile);
        $spec = (string)file_get_contents($specFile);
        self::assertStringContainsString('/media/assets/{id}/download', $spec, "Маршрут загрузки медиа должен быть в openapi");

        $controller = new MediaController('media', Yii::$app);
        $publicActions = new ReflectionMethod($controller, 'publicActions');
        $publicActions->setAccessible(true);
        self::assertNotContains('download', $publicActions->invoke($controller), "Экшен download не должен быть публичным");
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}