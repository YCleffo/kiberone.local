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

    public function testAdminCanTakeOverActiveGameButOrdinaryStaffCannot(): void
    {
        $group = $this->createGroup('MafiaTakeHost');
        $host = $this->createAdmin('tutor');
        $this->linkTutorToGroup($host, $group);
        $admin = $this->createAdmin('admin');
        $service = new MafiaService();

        $game = $service->action($this->staffContextFor($host), ['action' => 'create', 'group_id' => (int)$group->id])['game'];
        self::assertNotNull($game);
        $guard = ['game_key' => $game['game_key'], 'step' => $game['step'], 'revision' => $game['revision']];

        $taken = $service->action($this->staffContextFor($admin), ['action' => 'take_host', 'group_id' => (int)$group->id] + $guard)['game'];
        self::assertSame(
            (int)$admin->id,
            (int)Yii::$app->db->createCommand('SELECT host_id FROM mafia_games WHERE group_id = :g', [':g' => $group->id])->queryScalar()
        );
        self::assertTrue((bool)($taken['is_host'] ?? false));

        try {
            $fresh = $service->state($this->staffContextFor($admin), (int)$group->id)['game'];
            $service->action($this->staffContextFor($host), [
                'action' => 'take_host',
                'group_id' => (int)$group->id,
                'game_key' => $fresh['game_key'],
                'step' => $fresh['step'],
                'revision' => $fresh['revision'],
            ]);
            self::fail('Only administrators may take over a game.');
        } catch (ForbiddenHttpException $error) {
            self::assertSame(403, $error->statusCode);
        }
    }

    public function testHostedPartyBelongsToItsHost(): void
    {
        $host = $this->staffContextFor($this->createAdmin('tutor'));
        $other = $this->staffContextFor($this->createAdmin('tutor'));
        $service = new MafiaService();
        $game = $service->hostedAction($host, [
            'action' => 'create',
            'players' => ['Guest A', 'Guest B', 'Guest C', 'Guest D'],
            'role_plan' => ['mafia' => 1, 'doctor' => 0, 'sheriff' => 0],
        ])['game'];
        self::assertSame('night_mafia', $game['phase']);
        self::assertNull($service->hostedState($other)['game']);
        self::assertSame($game['game_key'], $service->hostedState($host)['game']['game_key']);
        $voter = $game['host_voters'][0];
        $request = ['game_key' => $game['game_key'], 'step' => $game['step'], 'revision' => $game['revision']];
        $vote = $service->hostedAction($host, $request + [
            'action' => 'vote', 'voter_id' => $voter['id'], 'target_id' => $voter['targets'][0]
        ])['game'];
        self::assertSame(1, $vote['progress']['submitted']);
        $this->expectException(ConflictHttpException::class);
        $service->hostedAction($host, $request + ['action' => 'advance']);
    }
}
