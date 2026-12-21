<?php

namespace backend\tests\unit\Support;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Groups;
use app\models\ParentStudent;
use app\models\Parents;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\auth\AuthContext;
use backend\components\auth\CurrentAuthContext;
use backend\components\auth\PrincipalResolver;
use backend\controllers\api\v1\staff\BaseStaffApiController;
use PHPUnit\Framework\Assert;
use ReflectionProperty;
use Yii;
use yii\db\Transaction;
use yii\web\Application;

trait FunctionalDbTestSupport
{
    private static ?\yii\base\Application $functionalPreviousApplication = null;
    private static int $functionalNextAdminId = 500000;
    private ?Transaction $functionalTransaction = null;

    protected static function bootFunctionalApplication(): void
    {
        self::$functionalPreviousApplication = Yii::$app;

        $_SERVER['SCRIPT_FILENAME'] = __FILE__;
        $_SERVER['SCRIPT_NAME'] = '/index-test.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $root = dirname(__DIR__, 4);
        $common = require $root . '/common/config/main.php';
        $local = require $root . '/common/config/main-local.php';

        $config = array_replace_recursive($common, $local, [
            'id' => 'functional-db-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'enableLogging' => false,
                    'enableProfiling' => false,
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'cookieValidationKey' => 'functional-db-test-cookie-validation-key',
                    'scriptFile' => __FILE__,
                    'scriptUrl' => '/index-test.php',
                    'enableCsrfValidation' => false,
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
        Yii::$app->db->open();

        $maxAdminId = (int)Admins::find()->max('id');
        self::$functionalNextAdminId = max(500000, $maxAdminId + 1000);
    }

    protected static function restoreFunctionalApplication(): void
    {
        if (Yii::$app !== null && Yii::$app->has('db') && Yii::$app->db->isActive) {
            Yii::$app->db->close();
        }
        Yii::$app = self::$functionalPreviousApplication;
        self::$functionalPreviousApplication = null;
    }

    protected function beginFunctionalTransaction(): void
    {
        Yii::$app->db->open();
        $this->functionalTransaction = Yii::$app->db->beginTransaction();
    }

    protected function rollbackFunctionalTransaction(): void
    {
        if ($this->functionalTransaction !== null && $this->functionalTransaction->isActive) {
            $this->functionalTransaction->rollBack();
        }
        $this->functionalTransaction = null;
    }

    protected function resetFunctionalState(): void
    {
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_AUTHORIZATION'] = '';

        if (Yii::$app === null) {
            return;
        }

        if (Yii::$app->has('request')) {
            Yii::$app->request->headers->remove('Authorization');
            Yii::$app->request->setQueryParams([]);
            Yii::$app->request->setBodyParams([]);
        }
        if (Yii::$app->has('apiAuthContext')) {
            Yii::$app->get('apiAuthContext')->set(null);
        }
        if (Yii::$app->has('user')) {
            Yii::$app->user->setIdentity(null);
        }
        if (Yii::$app->has('response')) {
            Yii::$app->response->statusCode = 200;
            Yii::$app->response->data = null;
        }
    }

    protected function createAdmin(string $role, string $password = 'SecretPassword123!'): Admins
    {
        $admin = new Admins();
        $admin->id = self::$functionalNextAdminId++;
        $email = strtolower($role) . '_' . bin2hex(random_bytes(6)) . '@functional.test';
        $admin->email = $email;
        $admin->email_normalized = $email;
        $admin->first_name = 'Functional';
        $admin->last_name = 'Staff' . ucfirst($role);
        $admin->role = $role;
        $admin->password = Yii::$app->security->generatePasswordHash($password);
        $admin->must_change = 0;
        $admin->online = 0;

        Assert::assertTrue($admin->save(false), json_encode($admin->getErrors(), JSON_UNESCAPED_UNICODE));

        return $admin;
    }

    protected function createStudent(string $prefix, string $password = 'SecretPassword123!'): Users
    {
        $student = new Users();
        $email = strtolower($prefix) . '_' . bin2hex(random_bytes(6)) . '@functional.test';
        $student->first_name = 'Functional';
        $student->last_name = ucfirst($prefix);
        $student->email = $email;
        $student->email_normalized = $email;
        $student->password = Yii::$app->security->generatePasswordHash($password);
        $student->status = 'active';
        $student->contract = 'yes';

        Assert::assertTrue($student->save(false), json_encode($student->getErrors(), JSON_UNESCAPED_UNICODE));

        return $student;
    }

    protected function createParent(string $prefix): Parents
    {
        $parent = new Parents();
        $email = strtolower($prefix) . '_' . bin2hex(random_bytes(6)) . '@functional.test';
        $parent->first_name = 'Functional';
        $parent->last_name = 'Parent' . ucfirst($prefix);
        $parent->email = $email;
        $parent->email_normalized = $email;
        $parent->password = Yii::$app->security->generatePasswordHash('SecretPassword123!');
        $parent->status = 'active';

        Assert::assertTrue($parent->save(false), json_encode($parent->getErrors(), JSON_UNESCAPED_UNICODE));

        return $parent;
    }

    protected function createGroup(string $label): Groups
    {
        $group = new Groups();
        $group->name = $label . '-' . bin2hex(random_bytes(4));
        $group->day = 'Понедельник';
        $group->time = '10:00';

        Assert::assertTrue($group->save(false), json_encode($group->getErrors(), JSON_UNESCAPED_UNICODE));

        return $group;
    }

    protected function attachStudentToGroup(Users $student, Groups $group, string $joinedAt = '2026-01-01 00:00:00'): StudentGroupMembership
    {
        $membership = new StudentGroupMembership([
            'student_id' => (int)$student->id,
            'group_id' => (int)$group->id,
            'joined_at' => $joinedAt,
            'status' => StudentGroupMembership::STATUS_ACTIVE,
            'left_at' => null,
        ]);

        Assert::assertTrue($membership->save(false), json_encode($membership->getErrors(), JSON_UNESCAPED_UNICODE));

        return $membership;
    }

    protected function linkParentToStudent(Parents $parent, Users $student): ParentStudent
    {
        $link = new ParentStudent([
            'parent_id' => (int)$parent->id,
            'student_id' => (int)$student->id,
        ]);

        Assert::assertTrue($link->save(false), json_encode($link->getErrors(), JSON_UNESCAPED_UNICODE));

        return $link;
    }

    protected function linkTutorToGroup(Admins $tutor, Groups $group): AdminGroup
    {
        $link = new AdminGroup([
            'admin_id' => (int)$tutor->id,
            'group_id' => (int)$group->id,
        ]);

        Assert::assertTrue($link->save(false), json_encode($link->getErrors(), JSON_UNESCAPED_UNICODE));

        return $link;
    }

    protected function buildStaffAuthContext(Admins $actor): AuthContext
    {
        $roles = (new PrincipalResolver())->rolesFor(PrincipalResolver::ACTOR_STAFF, $actor);

        return new AuthContext(
            PrincipalResolver::ACTOR_STAFF,
            (int)$actor->id,
            $actor,
            $roles
        );
    }

    protected function makeStaffController(string $controllerClass, Admins $actor): object
    {
        $context = $this->buildStaffAuthContext($actor);
        Yii::$app->get('apiAuthContext')->set($context);

        $controller = new $controllerClass('functional', Yii::$app);
        $property = new ReflectionProperty(BaseStaffApiController::class, 'staffContext');
        $property->setAccessible(true);
        $property->setValue($controller, $context);

        return $controller;
    }

    protected function setApiAuthContext(AuthContext $context): void
    {
        Yii::$app->get('apiAuthContext')->set($context);
    }

    protected function staffContextFor(Admins $actor): AuthContext
    {
        return $this->buildStaffAuthContext($actor);
    }

    protected function studentContextFor(Users $student): AuthContext
    {
        return new AuthContext(
            PrincipalResolver::ACTOR_STUDENT,
            (int)$student->id,
            $student,
            [PrincipalResolver::ACTOR_STUDENT]
        );
    }

    protected function parentContextFor(Parents $parent): AuthContext
    {
        return new AuthContext(
            PrincipalResolver::ACTOR_PARENT,
            (int)$parent->id,
            $parent,
            [PrincipalResolver::ACTOR_PARENT]
        );
    }

    /**
     * @param array<string,string> $values
     * @return array<string,string|false>
     */
    protected function setEnvValues(array $values): array
    {
        $previous = [];
        foreach ($values as $name => $value) {
            $previous[$name] = getenv($name);
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }

        return $previous;
    }

    /**
     * @param array<string,string|false> $previous
     */
    protected function restoreEnvValues(array $previous): void
    {
        foreach ($previous as $name => $value) {
            if ($value === false) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                putenv($name . '=' . $value);
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }
}
