<?php

namespace backend\tests\unit;

use backend\controllers\api\v1\CpsResultsController;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Query;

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

    public function testDeletedAndClearedAttemptsCannotBeRestoredByRetry(): void
    {
        $student = $this->createStudent('cps-receipts');
        $controller = new CpsResultsController('functional', Yii::$app);
        $this->setApiAuthContext($this->studentContextFor($student));
        $attempt = [
            'attempt_id' => bin2hex(random_bytes(16)), 'mode' => 'time', 'target' => 5,
            'clicks' => 40, 'elapsed_ms' => 5000,
        ];
        Yii::$app->request->setBodyParams($attempt);
        $first = $controller->actionSave();
        self::assertTrue($first['success']);
        self::assertSame($first['data']['record']['id'], $controller->actionSave()['data']['record']['id']);
        $events = (new Query())->from('outbox_event')->where([
            'actor_type' => 'student', 'actor_id' => (int)$student->id, 'event_type' => 'cps.result.save',
        ]);
        self::assertSame(1, (int)$events->count());
        Yii::$app->request->setBodyParams(array_merge($attempt, ['clicks' => 41]));
        self::assertFalse($controller->actionSave()['success']);
        self::assertSame(409, Yii::$app->response->statusCode);
        Yii::$app->request->setBodyParams($attempt);
        self::assertTrue($controller->actionDelete($first['data']['record']['id'])['success']);
        self::assertFalse($controller->actionSave()['success']);
        self::assertSame(409, Yii::$app->response->statusCode);
        self::assertSame([], $controller->actionIndex()['data']['records']);
        self::assertSame(1, (int)$events->count());

        $second = array_merge($attempt, ['attempt_id' => bin2hex(random_bytes(16))]);
        Yii::$app->request->setBodyParams($second);
        self::assertTrue($controller->actionSave()['success']);
        $legacy = array_merge($attempt, ['attempt_id' => bin2hex(random_bytes(16))]);
        Yii::$app->db->createCommand()->insert('cps_results', $legacy + [
            'student_id' => (int)$student->id, 'created_at' => date('Y-m-d H:i:s'),
        ])->execute();
        self::assertSame([], $controller->actionClear()['data']['records']);
        foreach ([$second, $legacy] as $request) {
            Yii::$app->request->setBodyParams($request);
            self::assertFalse($controller->actionSave()['success']);
            self::assertSame(409, Yii::$app->response->statusCode);
        }
        self::assertSame([], $controller->actionIndex()['data']['records']);
        self::assertSame(2, (int)$events->count());
    }
}
