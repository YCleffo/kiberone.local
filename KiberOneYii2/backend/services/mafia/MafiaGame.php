<?php

namespace backend\services\mafia;

use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;

final class MafiaGame
{
    public const MIN_PLAYERS = 6;
    public const MAX_PLAYERS = 25;

    private const NIGHT_ROLES = [
        'night_mafia' => 'mafia',
        'night_doctor' => 'doctor',
        'night_sheriff' => 'sheriff',
    ];

    public function __construct(private array $state)
    {
    }

    public static function lobby(): self
    {
        return new self([
            'phase' => 'lobby',
            'step' => 0,
            'night' => 0,
            'day' => 0,
            'ready' => [],
            'players' => [],
            'votes' => [],
            'attack' => null,
            'protect' => null,
            'checks' => [],
            'event' => null,
            'winner' => null,
        ]);
    }

    public function state(): array
    {
        return $this->state;
    }

    public function phase(): string
    {
        return $this->state['phase'];
    }

    public function isFinished(): bool
    {
        return in_array($this->phase(), ['ended', 'cancelled'], true);
    }

    public static function rolePlan(int $count): array
    {
        if ($count < self::MIN_PLAYERS || $count > self::MAX_PLAYERS) {
            return [];
        }
        // The automatic composition from the newer Mafia project.
        $mafia = match (true) {
            $count <= 10 => 1,
            $count <= 14 => 2,
            $count <= 18 => 3,
            $count <= 22 => 4,
            default => 5,
        };
        return ['mafia' => $mafia, 'doctor' => 1, 'sheriff' => 1, 'citizen' => $count - $mafia - 2];
    }

    public function setReady(int $studentId, bool $ready, array $roster): void
    {
        $this->requirePhase('lobby');
        if (!isset($roster[$studentId])) {
            throw new ForbiddenHttpException('Вы не состоите в этой группе.');
        }
        $ids = $this->readyIds($roster);
        $ids = array_values(array_diff($ids, [$studentId]));
        if ($ready) {
            if (count($ids) >= self::MAX_PLAYERS) {
                throw new ConflictHttpException('В лобби уже 25 игроков.');
            }
            $ids[] = $studentId;
        }
        $this->state['ready'] = $ids;
    }

    public function start(array $roster): void
    {
        $this->requirePhase('lobby');
        $ids = $this->readyIds($roster);
        $plan = self::rolePlan(count($ids));
        if ($plan === []) {
            throw new ConflictHttpException('Для начала нужны от 6 до 25 готовых игроков.');
        }
        $this->deal($roster, $ids, $plan);
    }

    public function startHosted(array $roster, array $plan): void
    {
        $this->requirePhase('lobby');
        $count = count($roster);
        $mafia = $plan['mafia'] ?? 0;
        $doctor = $plan['doctor'] ?? 0;
        $sheriff = $plan['sheriff'] ?? 0;
        if ($count < 4 || $count > self::MAX_PLAYERS
            || !is_int($mafia) || $mafia < 1 || $mafia * 2 >= $count
            || !in_array($doctor, [0, 1], true) || !in_array($sheriff, [0, 1], true)
            || $mafia + $doctor + $sheriff >= $count) {
            throw new BadRequestHttpException('Проверьте состав игроков и ролей.');
        }
        $plan = ['mafia' => $mafia, 'doctor' => $doctor, 'sheriff' => $sheriff,
            'citizen' => $count - $mafia - $doctor - $sheriff];
        $this->state['hosted'] = true;
        $this->state['role_plan'] = $plan;
        $this->deal($roster, array_keys($roster), $plan);
    }

    private function deal(array $roster, array $ids, array $plan): void
    {
        $roles = [];
        foreach ($plan as $role => $count) {
            $roles = array_merge($roles, array_fill(0, $count, $role));
        }
        // Fisher–Yates with server-side randomness; no role is accepted from a client.
        for ($i = count($roles) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$roles[$i], $roles[$j]] = [$roles[$j], $roles[$i]];
        }
        $this->state['ready'] = $ids;
        foreach ($ids as $index => $id) {
            $this->state['players'][$id] = [
                'id' => $id,
                'name' => $roster[$id]['name'],
                'role' => $roles[$index],
                'alive' => true,
            ];
        }
        $this->startNight();
    }

    public function vote(int $studentId, int $targetId): void
    {
        if (!in_array($studentId, $this->eligibleVoters(), true)) {
            throw new ForbiddenHttpException('Сейчас вы не можете голосовать.');
        }
        if ($targetId !== 0 && !in_array($targetId, $this->targetsFor($studentId), true)) {
            throw new BadRequestHttpException('Этот игрок недоступен для выбора.');
        }
        $this->state['votes'][$studentId] = $targetId;
    }

    public function advance(): void
    {
        switch ($this->phase()) {
            case 'night_mafia':
                $this->state['attack'] = $this->choice()['target'];
                $this->nextNightRole('night_doctor');
                break;
            case 'night_doctor':
                $this->state['protect'] = $this->choice()['target'];
                $this->nextNightRole('night_sheriff');
                break;
            case 'night_sheriff':
                $this->recordCheck();
                $this->setPhase('night_end');
                break;
            case 'night_end':
                $this->wakeCity();
                break;
            case 'day_discussion':
                $this->setPhase('day_vote');
                break;
            case 'day_vote':
                $this->finishDayVote();
                break;
            case 'day_result':
                $this->startNight();
                break;
            default:
                throw new ConflictHttpException('В этой фазе нельзя перейти к следующему ходу.');
        }
    }

    public function cancel(): void
    {
        if ($this->isFinished()) {
            throw new ConflictHttpException('Игра уже завершена.');
        }
        $this->state['attack'] = $this->state['protect'] = null;
        $this->state['checks'] = [];
        $this->state['event'] = null;
        $this->setPhase('cancelled');
    }

    public function view(?int $studentId, bool $host, array $roster): array
    {
        $phase = $this->phase();
        $ready = $this->readyIds($roster);
        $me = $this->state['players'][$studentId] ?? null;
        $myRole = $me['role'] ?? null;
        $eligible = $this->eligibleVoters();
        $canVote = $studentId !== null && in_array($studentId, $eligible, true);
        $players = [];
        if ($phase === 'lobby') {
            foreach ($roster as $id => $person) {
                if ($host || $id === $studentId || in_array($id, $ready, true)) {
                    $players[] = $person + ['ready' => in_array($id, $ready, true)];
                }
            }
        } else {
            foreach ($this->state['players'] as $player) {
                $visibleRole = $host || $phase === 'ended' || !$player['alive']
                    || $player['id'] === $studentId
                    || ($myRole === 'mafia' && $player['role'] === 'mafia');
                $players[] = [
                    'id' => $player['id'],
                    'name' => $player['name'],
                    'alive' => $player['alive'],
                    'role' => $visibleRole ? $player['role'] : null,
                ];
            }
        }
        $check = $this->state['checks'][$studentId] ?? null;
        if ($check !== null && $check['night'] === $this->state['night'] && str_starts_with($phase, 'night_')) {
            $check = null;
        }
        $progress = null;
        if ($host || $canVote) {
            $progress = [
                'submitted' => count($this->state['votes']),
                'total' => count($eligible),
            ];
        }
        $view = [
            'phase' => $phase,
            'step' => $this->state['step'],
            'night' => $this->state['night'],
            'day' => $this->state['day'],
            'players' => $players,
            'ready_count' => count($ready),
            'roster_count' => count($roster),
            'ready' => $studentId !== null && in_array($studentId, $ready, true),
            'min_players' => self::MIN_PLAYERS,
            'max_players' => self::MAX_PLAYERS,
            'role_plan' => self::rolePlan($phase === 'lobby' ? count($ready) : count($this->state['players'])),
            'my_role' => $myRole,
            'my_alive' => $me['alive'] ?? false,
            'can_vote' => $canVote,
            'targets' => $canVote ? $this->targetsFor($studentId) : [],
            'my_vote' => $canVote ? ($this->state['votes'][$studentId] ?? null) : null,
            'progress' => $progress,
            'check_result' => $check,
            'event' => $this->state['event'],
            'winner' => $this->state['winner'],
        ];
        if ($host) {
            $view['ballots'] = [];
            foreach ($this->state['votes'] as $voter => $target) {
                $view['ballots'][] = ['voter' => $voter, 'target' => $target];
            }
            $view['night_actions'] = [
                'attack' => $this->state['attack'],
                'protect' => $this->state['protect'],
            ];
            if (!empty($this->state['hosted'])) {
                $view['hosted'] = true;
                $view['min_players'] = 4;
                $view['role_plan'] = $this->state['role_plan'];
                $view['host_voters'] = [];
                foreach ($eligible as $voter) {
                    $view['host_voters'][] = ['id' => $voter, 'targets' => $this->targetsFor($voter)];
                }
                $view['host_checks'] = array_values($this->state['checks']);
            }
        }
        return $view;
    }

    private function readyIds(array $roster): array
    {
        return array_values(array_intersect($this->state['ready'], array_keys($roster)));
    }

    private function requirePhase(string $phase): void
    {
        if ($this->phase() !== $phase) {
            throw new ConflictHttpException('Фаза игры уже изменилась.');
        }
    }

    private function setPhase(string $phase): void
    {
        $this->state['phase'] = $phase;
        $this->state['step']++;
        $this->state['votes'] = [];
    }

    private function startNight(): void
    {
        $this->state['night']++;
        $this->state['event'] = null;
        $this->state['attack'] = $this->state['protect'] = null;
        $this->setPhase('night_mafia');
    }

    private function nextNightRole(string $next): void
    {
        if ($next === 'night_doctor' && $this->aliveRole('doctor') !== []) {
            $this->setPhase($next);
        } elseif ($this->aliveRole('sheriff') !== []) {
            $this->setPhase('night_sheriff');
        } else {
            $this->setPhase('night_end');
        }
    }

    private function aliveRole(?string $role = null): array
    {
        $ids = [];
        foreach ($this->state['players'] as $player) {
            if ($player['alive'] && ($role === null || $player['role'] === $role)) {
                $ids[] = $player['id'];
            }
        }
        return $ids;
    }

    private function eligibleVoters(): array
    {
        $phase = $this->phase();
        if ($phase === 'day_vote') {
            return $this->aliveRole();
        }
        return isset(self::NIGHT_ROLES[$phase]) ? $this->aliveRole(self::NIGHT_ROLES[$phase]) : [];
    }

    private function targetsFor(int $student): array
    {
        $phase = $this->phase();
        return array_values(array_filter($this->aliveRole(), function (int $id) use ($phase, $student): bool {
            return match ($phase) {
                'night_mafia' => $this->state['players'][$id]['role'] !== 'mafia',
                'night_doctor' => true,
                default => $id !== $student,
            };
        }));
    }

    private function choice(): array
    {
        $counts = array_count_values($this->state['votes']);
        if ($counts === []) {
            return ['target' => null, 'reason' => 'none', 'count' => 0];
        }
        $max = max($counts);
        $leaders = array_keys($counts, $max, true);
        if (count($leaders) !== 1) {
            return ['target' => null, 'reason' => 'tie', 'count' => $max];
        }
        $target = (int)$leaders[0];
        return ['target' => $target > 0 ? $target : null, 'reason' => $target > 0 ? 'chosen' : 'skip', 'count' => $max];
    }

    private function recordCheck(): void
    {
        foreach ($this->state['votes'] as $sheriff => $target) {
            if ($target > 0) {
                $player = $this->state['players'][$target];
                $this->state['checks'][$sheriff] = [
                    'night' => $this->state['night'],
                    'name' => $player['name'],
                    'mafia' => $player['role'] === 'mafia',
                ];
            }
        }
    }

    private function eliminate(?int $id): ?array
    {
        if ($id === null || empty($this->state['players'][$id]['alive'])) {
            return null;
        }
        $this->state['players'][$id]['alive'] = false;
        return $this->state['players'][$id];
    }

    private function wakeCity(): void
    {
        $attack = $this->state['attack'];
        $saved = $attack !== null && $attack === $this->state['protect'];
        $victim = !$saved ? $this->eliminate($attack) : null;
        $this->state['day']++;
        $this->state['event'] = [
            'kind' => 'night',
            'eliminated' => $victim,
            'reason' => $saved ? 'saved' : ($victim !== null ? 'eliminated' : 'none'),
        ];
        $this->state['attack'] = $this->state['protect'] = null;
        $this->setPhase('day_discussion');
        $this->checkWinner();
    }

    private function finishDayVote(): void
    {
        $choice = $this->choice();
        $this->state['event'] = [
            'kind' => 'vote',
            'eliminated' => $this->eliminate($choice['target']),
            'reason' => $choice['reason'],
            'count' => $choice['count'],
        ];
        $this->setPhase('day_result');
        $this->checkWinner();
    }

    private function checkWinner(): void
    {
        $mafia = count($this->aliveRole('mafia'));
        $others = count($this->aliveRole()) - $mafia;
        $winner = $mafia === 0 ? 'citizens' : ($mafia >= $others ? 'mafia' : null);
        if ($winner !== null) {
            $this->state['winner'] = $winner;
            $this->setPhase('ended');
        }
    }
}
