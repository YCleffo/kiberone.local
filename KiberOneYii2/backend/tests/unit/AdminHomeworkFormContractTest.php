<?php

namespace backend\tests\unit;

use app\models\Homework;
use app\models\HomeworkSubmission;
use backend\controllers\HomeworksController;
use backend\controllers\HomeworkSubmissionsController;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class AdminHomeworkFormContractTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void
    {
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
    }

    public function testAdminHomeworkFormsOnlyExposePersistedEditableAttributes(): void
    {
        foreach ([
            HomeworksController::class => Homework::class,
            HomeworkSubmissionsController::class => HomeworkSubmission::class,
        ] as $controllerClass => $modelClass) {
            $controller = (new ReflectionClass($controllerClass))->newInstanceWithoutConstructor();
            $model = new $modelClass();
            $fields = (new ReflectionMethod($controllerClass, 'crudFields'))->invoke($controller);
            foreach (array_keys($fields) as $attribute) {
                self::assertTrue($model->hasAttribute($attribute), "$modelClass::$attribute");
                self::assertTrue($model->isAttributeSafe($attribute), "$modelClass::$attribute");
            }
            $attributes = (new ReflectionMethod($controllerClass, 'crudViewAttributes'))->invoke($controller, $model);
            foreach ($attributes as $attribute) {
                if (is_string($attribute)) {
                    self::assertTrue($model->hasAttribute(explode(':', $attribute)[0]));
                } elseif (isset($attribute['attribute'])) {
                    self::assertTrue($model->hasAttribute($attribute['attribute']));
                }
            }
        }
    }
}
