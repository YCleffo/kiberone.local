<?php

namespace backend\tests\unit;

use backend\services\mafia\MafiaService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class MafiaServiceTest extends TestCase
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
        parent::tearDown();
    }

    public function testGameIsPersistentAndScopedToTheCurrentGroup(): void
    {
        $group = $this->createGroup('Mafia');
        $otherGroup = $this->createGroup('MafiaOther');
        $tutor = $this->createAdmin('tutor');
        $this->linkTutorToGroup($tutor, $group);
        $host = $this->staffContextFor($tutor);
        $student = $this->createStudent('MafiaPlayer');
        $this->attachStudentToGroup($student, $group);
        $player = $this->studentContextFor($student);
        $outsider = $this->createStudent('MafiaOutsider');
        $this->attachStudentToGroup($outsider, $otherGroup);

        $service = new MafiaService();
        $game = $service->action($host, ['action' => 'create', 'group_id' => (int)$group->id])['game'];
        self::assertSame('lobby', $game['phase']);
        self::assertTrue($game['is_host']);
        self::assertSame('OBJECT', Yii::$app->db->createCommand(
            'SELECT JSON_TYPE(state_json) FROM mafia_games WHERE group_id = :group',
            [':group' => $group->id]
        )->queryScalar());
        self::assertSame($game['game_key'], (new MafiaService())->state($player)['game']['game_key']);
        self::assertNull($service->state($this->studentContextFor($outsider))['game']);

        $request = ['group_id' => (int)$group->id, 'game_key' => $game['game_key'], 'step' => 0];
        $joined = $service->action($player, $request + ['action' => 'ready', 'ready' => true])['game'];
        self::assertTrue($joined['ready']);
        self::assertSame(1, $joined['ready_count']);
        self::assertArrayNotHasKey('night_actions', $joined);
        self::assertArrayNotHasKey('ballots', $joined);

        $service->action($host, $request + ['action' => 'cancel']);
        $new = $service->action($host, $request + ['action' => 'create'])['game'];
        self::assertNotSame($game['game_key'], $new['game_key']);
        self::assertSame(0, $new['ready_count']);
        try {
            $service->action($player, $request + ['action' => 'ready', 'ready' => true]);
            self::fail('An old game key must be rejected.');
        } catch (ConflictHttpException $error) {
            self::assertSame(409, $error->statusCode);
        }

        $this->expectException(ForbiddenHttpException::class);
        $service->state($this->studentContextFor($outsider), (int)$group->id);
    }
}
