<?php

namespace backend\tests\unit;

use app\models\Homework;
use backend\components\auth\AuthContext;
use backend\components\auth\PrincipalResolver;
use backend\policies\HomeworkAccessPolicy;
use backend\services\homework\HomeworkService;
use PHPUnit\Framework\TestCase;

final class HomeworkRegressionTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (\Yii::$app !== null) {
            return;
        }

        $root = dirname(__DIR__, 3);
        $common = require $root . '/common/config/main.php';
        $_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
        $_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index-test.php';
        $config = array_replace_recursive($common, [
            'id' => 'hw-regression-test',
            'basePath' => $root . '/backend',
            'components' => [
                'db' => [
                    'class' => \yii\db\Connection::class,
                    'dsn' => 'sqlite::memory:',
                ],
                'request' => [
                    'class' => \yii\web\Request::class,
                    'scriptFile' => __FILE__,
                    'scriptUrl' => '/index-test.php',
                ],
            ],
        ]);
        new \yii\web\Application($config);
        \Yii::$app->db->createCommand("CREATE TABLE homeworks (id INTEGER PRIMARY KEY, author_id INTEGER);")->execute();
    }
    public function testHomeworkModelRulesAndDefaults(): void
    {
        $model = new Homework();
        $rules = $model->rules();

        $hasRequiredFields = false;

        foreach ($rules as $rule) {
            if ($rule[1] === 'required') {
                $fields = (array)$rule[0];
                if (in_array('lesson_id', $fields, true) && in_array('author_id', $fields, true) && in_array('title', $fields, true)) {
                    $hasRequiredFields = true;
                }
                $this->assertFalse(in_array('description', $fields, true), 'Description should not be strictly required');
            }
        }

        $this->assertTrue($hasRequiredFields, 'Model must require lesson_id, author_id, and title');
    }

    public function testHomeworkAccessPolicyAllowsSuperadminAndAdmin(): void
    {
        $policy = new HomeworkAccessPolicy();

        $homework = new Homework();
        $homework->id = 999;
        $homework->author_id = 42;

        $adminContext = new AuthContext(
            PrincipalResolver::ACTOR_STAFF,
            1,
            (object)['id' => 1, 'role' => 'admin'],
            ['admin']
        );

        $superadminContext = new AuthContext(
            PrincipalResolver::ACTOR_STAFF,
            2,
            (object)['id' => 2, 'role' => 'superadmin'],
            ['superadmin']
        );

        // Neither admin nor superadmin should throw when managing another tutor's homework
        $policy->assertStaffCanManage($adminContext, $homework);
        $policy->assertStaffCanManage($superadminContext, $homework);
        $this->assertTrue(true);
    }

    public function testHomeworkAccessPolicyBlocksOtherTutors(): void
    {
        $policy = new HomeworkAccessPolicy();

        $homework = new Homework();
        $homework->id = 999;
        $homework->author_id = 42;

        $tutorContext = new AuthContext(
            PrincipalResolver::ACTOR_STAFF,
            99,
            (object)['id' => 99, 'role' => 'tutor'],
            ['tutor']
        );

        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $policy->assertStaffCanManage($tutorContext, $homework);
    }

    public function testRoutingMatrixHasSingularAndPluralHomeworkAliases(): void
    {
        $configFile = dirname(__DIR__, 2) . '/config/main.php';
        $content = file_get_contents($configFile);
        $this->assertIsString($content);

        $this->assertStringContainsString('api/v1/staff/homeworks', $content);
        $this->assertStringContainsString('api/v1/staff/homework', $content);
        $this->assertStringContainsString('api/v1/staff/homework/delete', $content);
        $this->assertStringContainsString('api/v1/staff/homeworks/delete', $content);
    }

    public function testFrontendAxiosAndStoreBoundaryPreservation(): void
    {
        $axiosFile = dirname(__DIR__, 4) . '/KiberOne/src/shared/lib/http/axios.js';
        $axiosContent = file_get_contents($axiosFile);
        $this->assertIsString($axiosContent);

        // Verify Axios interceptor clears Content-Type for FormData
        $this->assertStringContainsString('config.data instanceof FormData', $axiosContent);
        $this->assertStringContainsString("delete config.headers['Content-Type']", $axiosContent);

        $storeFile = dirname(__DIR__, 4) . '/KiberOne/src/features/homework/stores/homeworkStore.js';
        $storeContent = file_get_contents($storeFile);
        $this->assertIsString($storeContent);

        // Verify homeworkStore does not hardcode Content-Type without boundary
        $this->assertStringNotContainsString("'Content-Type': 'multipart/form-data'", $storeContent);
    }
}
