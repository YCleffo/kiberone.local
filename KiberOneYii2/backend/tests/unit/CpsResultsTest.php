<?php

namespace backend\tests\unit;

use backend\controllers\api\v1\CpsResultsController;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class CpsResultsTest extends TestCase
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

    public function testRecordsAreAccountScopedAndRetrySafe(): void
    {
        $student = $this->createStudent('cps');
        $staff = $this->createAdmin('admin');
        $controller = new CpsResultsController('functional', Yii::$app);
        $this->setApiAuthContext($this->studentContextFor($student));
        $attempt = [
            'attempt_id' => bin2hex(random_bytes(16)),
            'mode' => 'time',
            'target' => 5,
            'clicks' => 40,
            'elapsed_ms' => 5000,
        ];
        Yii::$app->request->setBodyParams($attempt);
        $first = $controller->actionSave();
        self::assertTrue($first['success']);
        self::assertSame(8.0, $first['data']['record']['cps']);

        $retry = $controller->actionSave();
        self::assertSame($first['data']['record']['id'], $retry['data']['record']['id']);
        self::assertCount(1, $retry['data']['records']);

        Yii::$app->request->setBodyParams([
            'attempt_id' => bin2hex(random_bytes(16)), 'mode' => 'clicks',
            'target' => 10, 'clicks' => 9, 'elapsed_ms' => 800,
        ]);
        self::assertFalse($controller->actionSave()['success']);

        Yii::$app->request->setBodyParams([
            'attempt_id' => bin2hex(random_bytes(16)), 'mode' => 'clicks',
            'target' => 10, 'clicks' => 10, 'elapsed_ms' => 2000,
        ]);
        self::assertTrue($controller->actionSave()['success']);
        Yii::$app->request->setBodyParams([
            'attempt_id' => bin2hex(random_bytes(16)), 'mode' => 'clicks',
            'target' => 10, 'clicks' => 10, 'elapsed_ms' => 1000,
        ]);
        $fastest = $controller->actionSave();
        $clickBest = array_values(array_filter($fastest['data']['best'], static fn (array $row): bool => $row['mode'] === 'clicks'))[0];
        self::assertSame(1000, $clickBest['elapsed_ms']);

        $this->setApiAuthContext($this->staffContextFor($staff));
        self::assertSame([], $controller->actionIndex()['data']['records']);
        self::assertFalse($controller->actionDelete($first['data']['record']['id'])['success']);
        Yii::$app->request->setBodyParams($attempt);
        self::assertFalse($controller->actionSave()['success']);
        Yii::$app->request->setBodyParams(array_merge($attempt, ['attempt_id' => bin2hex(random_bytes(16))]));
        self::assertTrue($controller->actionSave()['success']);
        self::assertCount(1, $controller->actionIndex()['data']['records']);

        $this->setApiAuthContext($this->studentContextFor($student));
        $afterDelete = $controller->actionDelete($fastest['data']['record']['id']);
        $clickBest = array_values(array_filter($afterDelete['data']['best'], static fn (array $row): bool => $row['mode'] === 'clicks'))[0];
        self::assertSame(2000, $clickBest['elapsed_ms']);
        self::assertSame([], $controller->actionClear()['data']['records']);

        $this->setApiAuthContext($this->staffContextFor($staff));
        self::assertCount(1, $controller->actionIndex()['data']['records']);
    }
}
