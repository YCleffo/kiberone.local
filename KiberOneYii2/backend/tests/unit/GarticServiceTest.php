<?php

namespace backend\tests\unit;

use backend\services\games\gartic\GarticMode;
use backend\services\games\gartic\GarticService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class GarticServiceTest extends TestCase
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

    /**
     * @return array<int, \backend\components\auth\AuthContext>
     */
    private function players(int $count): array
    {
        $contexts = [];
        for ($i = 0; $i < $count; $i++) {
            $student = $this->createStudent('GarticPlayer' . $i . uniqid());
            $contexts[] = $this->studentContextFor($student);
        }
        return $contexts;
    }

    /**
     * @param array<int, \backend\components\auth\AuthContext> $contexts
     * @return array<string, mixed>
     */
    private function create(array $contexts, string $mode = GarticMode::NORMAL, bool $open = false): array
    {
        return (new GarticService())->action($contexts[0], [
            'action' => 'create',
            'mode' => $mode,
            'is_open' => $open,
            'players' => array_map(static fn($ctx): array => [
                'actor_type' => $ctx->actorType,
                'actor_id' => $ctx->actorId,
            ], array_slice($contexts, 1)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadFor(string $type): array
    {
        if ($type === GarticMode::STEP_DRAW) {
            return ['drawing' => [['color' => '#ff0000', 'size' => 6, 'opacity' => 0.8, 'points' => [[1, 2], [3, 4]]]]];
        }
        return ['text' => 'Кот в шапке'];
    }

    /**
     * Проводит игру до конца: на каждом шаге сдают все pending-задания.
     *
     * @param array<int, \backend\components\auth\AuthContext> $contexts
     * @return array<string, mixed>
     */
    private function playToFinish(array $contexts, array $game): array
    {
        $service = new GarticService();
        $gameId = (int)$game['id'];
        $snapshot = $service->action($contexts[0], ['action' => 'start', 'game_id' => $gameId]);
        $guard = 0;
        while ($snapshot['status'] === 'playing' && $guard++ < 50) {
            $current = array_values(array_filter(
                $snapshot['tasks'],
                static fn(array $task): bool => $task['status'] === 'pending' && $task['step_no'] === $snapshot['current_step']
            ));
            self::assertNotSame([], $current, 'На текущем шаге нет заданий.');
            foreach ($current as $task) {
                $owner = null;
                foreach ($contexts as $context) {
                    $view = $service->state($context, $gameId)['game'];
                    foreach ($view['tasks'] as $candidate) {
                        if ((int)$candidate['id'] === (int)$task['id'] && $candidate['assignee_is_me']) {
                            $owner = $context;
                            break 2;
                        }
                    }
                }
                $snapshot = $service->action($owner, [
                    'action' => 'submit',
                    'game_id' => $gameId,
                    'task_id' => (int)$task['id'],
                ] + $this->payloadFor($task['type']));
            }
        }
        return $snapshot;
    }

    public function testNormalModeRunsFullChainAndRevealsResults(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts);
        self::assertSame('lobby', $game['status']);
        self::assertCount(3, $game['players']);
        self::assertTrue($game['can_start']);

        $finished = $this->playToFinish($contexts, $game);
        self::assertSame('finished', $finished['status']);
        self::assertCount(3, $finished['reveal']);
        foreach ($finished['reveal'] as $chain) {
            self::assertCount(3, $chain);
            self::assertSame('write', $chain[0]['type']);
            self::assertSame('draw', $chain[1]['type']);
            self::assertSame('guess', $chain[2]['type']);
            self::assertSame('Кот в шапке', $chain[0]['output_text']);
            self::assertNotNull($chain[1]['output_drawing']);
        }
        foreach ($finished['players'] as $player) {
            self::assertSame(6, (int)$player['score'], 'Каждый игрок сдал все свои задания в срок (по одному на раунд).');
        }
    }

    public function testOutsiderCannotSubmitAndParentIsForbidden(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts);
        $started = $service->action($contexts[0], ['action' => 'start', 'game_id' => (int)$game['id']]);

        $outsider = $this->createStudent('GarticOutsider' . uniqid());
        $this->expectException(ForbiddenHttpException::class);
        $service->action($this->studentContextFor($outsider), [
            'action' => 'submit',
            'game_id' => (int)$started['id'],
            'task_id' => (int)$started['tasks'][0]['id'],
            'text' => 'чужое',
        ]);
    }

    public function testActiveGameIsReturnedForRejoin(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts);
        $service->action($contexts[0], ['action' => 'start', 'game_id' => (int)$game['id']]);

        $state = $service->state($contexts[1]);
        self::assertNotNull($state['my_game']);
        self::assertSame((int)$game['id'], (int)$state['my_game']['id']);
        self::assertSame('playing', $state['my_game']['status']);
    }

    public function testOpenLobbyIsJoinableByAnyone(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts, GarticMode::NORMAL, true);

        $joiner = $this->createStudent('GarticJoiner' . uniqid());
        $joined = $service->action($this->studentContextFor($joiner), ['action' => 'join', 'game_id' => (int)$game['id']]);
        self::assertCount(4, $joined['players']);

        $closed = $this->create($contexts);
        $this->expectException(ConflictHttpException::class);
        $service->action($this->studentContextFor($joiner), ['action' => 'join', 'game_id' => (int)$closed['id']]);
    }

    public function testSecretModeHidesOwnCompletedTaskUntilFinish(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts, GarticMode::SECRET);
        $started = $service->action($contexts[0], ['action' => 'start', 'game_id' => (int)$game['id']]);

        $first = $started['tasks'][0];
        $owner = $contexts[0];
        foreach ($contexts as $context) {
            $view = $service->state($context, (int)$started['id'])['game'];
            foreach ($view['tasks'] as $task) {
                if ((int)$task['id'] === (int)$first['id'] && $task['assignee_is_me']) {
                    $owner = $context;
                    break;
                }
            }
        }
        $after = $service->action($owner, [
            'action' => 'submit',
            'game_id' => (int)$started['id'],
            'task_id' => (int)$first['id'],
            'text' => 'секретный текст',
        ]);
        foreach ($after['tasks'] as $task) {
            if ((int)$task['id'] === (int)$first['id']) {
                self::assertSame('done', $task['status']);
                self::assertNull($task['output_text'], 'В секретном режиме свой сданный текст скрыт.');
            }
        }
    }

    public function testSkipRequiresExpiredDeadline(): void
    {
        $contexts = $this->players(3);
        $service = new GarticService();
        $game = $this->create($contexts);
        $started = $service->action($contexts[0], ['action' => 'start', 'game_id' => (int)$game['id']]);
        $task = $started['tasks'][0];

        $this->expectException(ConflictHttpException::class);
        $service->action($contexts[0], ['action' => 'skip', 'game_id' => (int)$started['id'], 'task_id' => (int)$task['id']]);
    }

    public function testMasterpieceAllowsSinglePlayerAndFinishesImmediately(): void
    {
        $contexts = $this->players(1);
        $service = new GarticService();
        $game = $this->create($contexts, GarticMode::MASTERPIECE);
        self::assertSame(1, GarticMode::minPlayers(GarticMode::MASTERPIECE));

        $finished = $this->playToFinish($contexts, $game);
        self::assertSame('finished', $finished['status']);
        self::assertCount(1, $finished['reveal']);
    }
}