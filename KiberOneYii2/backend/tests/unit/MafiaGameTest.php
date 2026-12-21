<?php

namespace backend\tests\unit;

use backend\services\mafia\MafiaGame;
use PHPUnit\Framework\TestCase;
use yii\web\ForbiddenHttpException;

final class MafiaGameTest extends TestCase
{
    public function testNightDecisionsStaySecretUntilEveryoneWakes(): void
    {
        [$game, $roster, $roles] = $this->startedGame();
        $mafia = $roles['mafia'][0];
        $doctor = $roles['doctor'][0];
        $sheriff = $roles['sheriff'][0];
        $citizen = $roles['citizen'][0];

        $public = $game->view($citizen, false, $roster);
        self::assertSame('citizen', $public['my_role']);
        self::assertCount(1, array_filter(array_column($public['players'], 'role')));
        self::assertArrayNotHasKey('ballots', $public);
        self::assertArrayNotHasKey('night_actions', $public);
        self::assertFalse($public['can_vote']);

        $game->vote($mafia, $citizen);
        $game->advance();
        self::assertTrue($game->view($citizen, false, $roster)['my_alive']);
        self::assertNull($game->view($citizen, false, $roster)['event']);
        self::assertSame($citizen, $game->view(null, true, $roster)['night_actions']['attack']);
        $game->vote($doctor, $citizen);
        $game->advance();
        $game->vote($sheriff, $mafia);
        $game->advance();
        self::assertSame('night_end', $game->phase());
        self::assertNull($game->view($sheriff, false, $roster)['check_result']);
        self::assertNull($game->view($citizen, false, $roster)['event']);

        $game->advance();
        self::assertSame('day_discussion', $game->phase());
        self::assertTrue($game->view($citizen, false, $roster)['my_alive']);
        self::assertNull($game->view($citizen, false, $roster)['event']['eliminated']);
        self::assertSame('saved', $game->view($citizen, false, $roster)['event']['reason']);
        self::assertTrue($game->view($sheriff, false, $roster)['check_result']['mafia']);
        self::assertNull($game->view($citizen, false, $roster)['check_result']);

        $game->advance();
        foreach (array_keys($roster) as $player) {
            $game->vote($player, $player === $mafia ? $citizen : $mafia);
        }
        $game->advance();
        $ended = $game->view($citizen, false, $roster);
        self::assertSame('ended', $ended['phase']);
        self::assertSame('citizens', $ended['winner']);
        self::assertSame($mafia, $ended['event']['eliminated']['id']);
        self::assertCount(6, array_filter(array_column($ended['players'], 'role')));
    }

    public function testNightEliminationAndTiedDayVote(): void
    {
        [$game, $roster, $roles] = $this->startedGame();
        $victim = $roles['citizen'][0];
        $game->vote($roles['mafia'][0], $victim);
        $game->advance();
        $game->vote($roles['doctor'][0], 0);
        $game->advance();
        $game->vote($roles['sheriff'][0], 0);
        $game->advance();
        self::assertTrue($game->view($victim, false, $roster)['my_alive']);

        $game->advance();
        self::assertFalse($game->view($victim, false, $roster)['my_alive']);
        self::assertSame($victim, $game->view($victim, false, $roster)['event']['eliminated']['id']);
        $game->advance();
        $game->vote($roles['mafia'][0], $roles['doctor'][0]);
        $game->vote($roles['doctor'][0], $roles['mafia'][0]);
        $game->advance();
        $view = $game->view($victim, false, $roster);
        self::assertSame('day_result', $view['phase']);
        self::assertSame('tie', $view['event']['reason']);
        self::assertNull($view['event']['eliminated']);
        $game->advance();
        self::assertSame('night_mafia', $game->phase());
        self::assertNull($game->view($victim, false, $roster)['event']);
    }

    public function testSleepingPlayerCannotVote(): void
    {
        [$game, , $roles] = $this->startedGame();
        $this->expectException(ForbiddenHttpException::class);
        $game->vote($roles['citizen'][0], $roles['mafia'][0]);
    }

    public function testHostedGameSupportsGuestsAndOptionalNightRoles(): void
    {
        $roster = [];
        for ($id = 1; $id <= 4; $id++) {
            $roster[$id] = ['id' => $id, 'name' => 'Guest ' . $id];
        }
        $game = MafiaGame::lobby();
        $game->startHosted($roster, ['mafia' => 1, 'doctor' => 0, 'sheriff' => 0]);
        $view = $game->view(null, true, $roster);
        self::assertTrue($view['hosted']);
        self::assertSame(['mafia' => 1, 'doctor' => 0, 'sheriff' => 0, 'citizen' => 3], $view['role_plan']);
        self::assertCount(1, $view['host_voters']);
        $mafia = $view['host_voters'][0]['id'];
        $citizen = $view['host_voters'][0]['targets'][0];
        $game->vote($mafia, $citizen);
        $game->advance();
        self::assertSame('night_end', $game->phase());
        $game->advance();
        $game->advance();
        foreach ($game->view(null, true, $roster)['host_voters'] as $voter) {
            $game->vote($voter['id'], $voter['id'] === $mafia ? 0 : $mafia);
        }
        $game->advance();
        self::assertSame('citizens', $game->view(null, true, $roster)['winner']);
    }

    private function startedGame(): array
    {
        $roster = [];
        for ($id = 1; $id <= 6; $id++) {
            $roster[$id] = ['id' => $id, 'name' => 'Player ' . $id];
        }
        $game = MafiaGame::lobby();
        foreach (array_keys($roster) as $id) {
            $game->setReady($id, true, $roster);
        }
        $game->start($roster);
        $roles = [];
        foreach ($game->view(null, true, $roster)['players'] as $player) {
            $roles[$player['role']][] = $player['id'];
        }
        return [$game, $roster, $roles];
    }
}
