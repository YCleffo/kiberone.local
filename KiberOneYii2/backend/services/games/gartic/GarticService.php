<?php

namespace backend\services\games\gartic;

use app\models\Admins;
use app\models\Users;
use backend\components\LockedQuery;
use backend\components\auth\AuthContext;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * Движок Gartic Phone: комнаты-лобби, сетка заданий (раунд × шаг), ходы по
 * очереди текущего шага, реплей-цепочки в финале. Состояние отдаётся снапшотом
 * для поллинга; игрок может вернуться в активную комнату после перезахода.
 */
final class GarticService
{
    private const TABLE = '{{%gartic_games}}';
    private const PLAYERS_TABLE = '{{%gartic_players}}';
    private const TASKS_TABLE = '{{%gartic_tasks}}';

    private const STATUS_LOBBY = 'lobby';
    private const STATUS_PLAYING = 'playing';
    private const STATUS_FINISHED = 'finished';

    private const MAX_TEXT_LENGTH = 500;
    private const MAX_STROKES = 600;
    private const MAX_POINTS_PER_STROKE = 1000;
    private const MAX_DRAWING_LENGTH = 400000;

    /**
     * @return array{server_time: string, lobbies: array<int, array<string, mixed>>, my_game: ?array<string, mixed>, game: ?array<string, mixed>}
     */
    public function state(AuthContext $context, int $requestedGame = 0): array
    {
        $this->assertActor($context);

        $myGameRow = $this->myActiveGameRow($context);
        $gameRow = null;
        if ($requestedGame > 0) {
            $gameRow = (new Query())->from(self::TABLE)->where(['id' => $requestedGame])->one();
            if (!is_array($gameRow)) {
                throw new NotFoundHttpException('Игра не найдена.');
            }
        }

        return [
            'server_time' => $this->now(),
            'lobbies' => $this->lobbySummaries($context),
            'recent_games' => $this->recentGames($context),
            'my_game' => $myGameRow === null ? null : $this->snapshot($context, $myGameRow),
            'game' => $gameRow === null ? null : $this->snapshot($context, $gameRow),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function action(AuthContext $context, array $body): array
    {
        $this->assertActor($context);

        $action = $body['action'] ?? null;
        if (!is_string($action)) {
            throw new BadRequestHttpException('Укажите действие.');
        }

        if ($action === 'create') {
            return Yii::$app->db->transaction(function () use ($context, $body): array {
                return $this->snapshot($context, $this->createGame($context, $body));
            });
        }

        $gameId = (int)($body['game_id'] ?? 0);
        if ($gameId <= 0) {
            throw new BadRequestHttpException('Укажите игру.');
        }

        return Yii::$app->db->transaction(function () use ($context, $gameId, $action, $body): array {
            $locked = LockedQuery::all(
                (new Query())->select('id')->from(self::TABLE)->where(['id' => $gameId]),
                Yii::$app->db
            );
            if ($locked === []) {
                throw new NotFoundHttpException('Игра не найдена.');
            }
            $row = (new Query())->from(self::TABLE)->where(['id' => $gameId])->one();

            switch ($action) {
                case 'join':
                    $this->joinGame($context, $row);
                    break;
                case 'leave':
                    $this->leaveGame($context, $row);
                    break;
                case 'start':
                    $this->startGame($context, $row);
                    break;
                case 'submit':
                    $this->submitTask($context, $row, $body);
                    break;
                case 'skip':
                    $this->skipTask($context, $row, $body);
                    break;
                case 'play_again':
                    $this->playAgain($context, $row);
                    break;
                default:
                    throw new BadRequestHttpException('Неизвестное действие.');
            }

            $fresh = (new Query())->from(self::TABLE)->where(['id' => $gameId])->one();
            return $this->snapshot($context, $fresh);
        });
    }

    private function assertActor(AuthContext $context): void
    {
        if (!$context->isStudent() && !$context->isStaff()) {
            throw new ForbiddenHttpException('Игра доступна ученикам и сотрудникам.');
        }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function myActiveGameRow(AuthContext $context): ?array
    {
        $row = (new Query())
            ->from(self::PLAYERS_TABLE . ' p')
            ->innerJoin(self::TABLE . ' g', 'g.id = p.game_id')
            ->where(['p.actor_type' => $context->actorType, 'p.actor_id' => $context->actorId, 'p.left_at' => null])
            ->andWhere(['g.status' => [self::STATUS_LOBBY, self::STATUS_PLAYING]])
            ->orderBy(['p.id' => SORT_DESC])
            ->one();
        if (!is_array($row)) {
            return null;
        }
        return (new Query())->from(self::TABLE)->where(['id' => $row['game_id']])->one();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lobbySummaries(AuthContext $context): array
    {
        $rows = (new Query())
            ->from(self::TABLE)
            ->where(['status' => self::STATUS_LOBBY])
            ->orderBy(['created_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(30)
            ->all();

        $summaries = [];
        foreach ($rows as $row) {
            $players = $this->players((int)$row['id']);
            $summaries[] = [
                'id' => (int)$row['id'],
                'mode' => (string)$row['mode'],
                'mode_label' => GarticMode::label((string)$row['mode']),
                'is_open' => (bool)$row['is_open'],
                'players_count' => count($players),
                'min_players' => GarticMode::minPlayers((string)$row['mode']),
                'max_players' => GarticMode::MAX_PLAYERS,
                'can_join' => $this->canJoin($context, $row, $players),
                'is_mine' => $this->isPlayer($context, $players),
            ];
        }
        return $summaries;
    }

    /**
     * Последние завершённые игры, в которых участвовал актёр, с финальным рисунком.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentGames(AuthContext $context): array
    {
        $gameIds = (new Query())
            ->select('game_id')
            ->from(self::PLAYERS_TABLE)
            ->where(['actor_type' => $context->actorType, 'actor_id' => $context->actorId])
            ->column();
        if ($gameIds === []) {
            return [];
        }

        $rows = (new Query())
            ->from(self::TABLE)
            ->where(['status' => self::STATUS_FINISHED, 'id' => $gameIds])
            ->orderBy(['finished_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(6)
            ->all();

        $games = [];
        foreach ($rows as $row) {
            $gameId = (int)$row['id'];
            $task = (new Query())
                ->from(self::TASKS_TABLE)
                ->where(['game_id' => $gameId])
                ->andWhere([
                    'or',
                    ['not', ['input_drawing' => null]],
                    ['not', ['output_drawing' => null]],
                ])
                ->orderBy(['step_no' => SORT_DESC, 'id' => SORT_DESC])
                ->one();
            $drawing = $task === null ? null : ($task['output_drawing'] ?? $task['input_drawing']);
            $games[] = [
                'id' => $gameId,
                'mode' => (string)$row['mode'],
                'mode_label' => GarticMode::label((string)$row['mode']),
                'players_count' => count($this->players($gameId)),
                'finished_at' => $row['finished_at'],
                'drawing' => $drawing === null ? null : (string)$drawing,
            ];
        }
        return $games;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function players(int $gameId): array
    {
        $rows = (new Query())
            ->from(self::PLAYERS_TABLE)
            ->where(['game_id' => $gameId, 'left_at' => null])
            ->orderBy(['seat' => SORT_ASC])
            ->all();
        foreach ($rows as &$row) {
            $row['name'] = $this->actorName((string)$row['actor_type'], (int)$row['actor_id']);
        }
        return $rows;
    }

    private function actorName(string $actorType, int $actorId): string
    {
        if ($actorType === 'student') {
            $student = Users::findOne($actorId);
            return $student === null ? 'Ученик' : trim($student->first_name . ' ' . $student->last_name);
        }
        $admin = Admins::findOne($actorId);
        return $admin === null ? 'Сотрудник' : trim($admin->first_name . ' ' . $admin->last_name);
    }

    /**
     * @param array<string, mixed> $players
     */
    private function isPlayer(AuthContext $context, array $players): bool
    {
        foreach ($players as $player) {
            if ($player['actor_type'] === $context->actorType && (int)$player['actor_id'] === $context->actorId) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $players
     */
    private function canJoin(AuthContext $context, array $row, array $players): bool
    {
        if ((string)$row['status'] !== self::STATUS_LOBBY) {
            return false;
        }
        if ($this->isPlayer($context, $players)) {
            return false;
        }
        if (!(bool)$row['is_open']) {
            return false;
        }
        return count($players) < GarticMode::MAX_PLAYERS;
    }

    /**
     * @return array<string, mixed>
     */
    private function createGame(AuthContext $context, array $body): array
    {
        $mode = (string)($body['mode'] ?? '');
        if (!GarticMode::exists($mode)) {
            throw new BadRequestHttpException('Неизвестный режим игры.');
        }

        $requested = $body['players'] ?? [];
        if (!is_array($requested)) {
            throw new BadRequestHttpException('Некорректный список игроков.');
        }

        $seats = [
            ['actor_type' => $context->actorType, 'actor_id' => $context->actorId],
        ];
        foreach ($requested as $item) {
            if (!is_array($item)) {
                continue;
            }
            $actorType = (string)($item['actor_type'] ?? '');
            $actorId = (int)($item['actor_id'] ?? 0);
            if ($actorId <= 0 || !in_array($actorType, ['student', 'staff'], true)) {
                continue;
            }
            $duplicate = false;
            foreach ($seats as $seat) {
                if ($seat['actor_type'] === $actorType && $seat['actor_id'] === $actorId) {
                    $duplicate = true;
                    break;
                }
            }
            if ($duplicate) {
                continue;
            }
            $seats[] = ['actor_type' => $actorType, 'actor_id' => $actorId];
        }

        $min = GarticMode::minPlayers($mode);
        if (count($seats) < $min || count($seats) > GarticMode::MAX_PLAYERS) {
            throw new BadRequestHttpException(sprintf(
                'Игроков должно быть от %d до %d.',
                $min,
                GarticMode::MAX_PLAYERS
            ));
        }
        foreach ($seats as $seat) {
            $exists = $seat['actor_type'] === 'student'
                ? Users::find()->where(['id' => $seat['actor_id']])->exists()
                : Admins::find()->where(['id' => $seat['actor_id']])->exists();
            if (!$exists) {
                throw new BadRequestHttpException('Игрок не найден.');
            }
        }

        $now = $this->now();
        Yii::$app->db->createCommand()->insert(self::TABLE, [
            'mode' => $mode,
            'status' => self::STATUS_LOBBY,
            'is_open' => !empty($body['is_open']) ? 1 : 0,
            'host_actor_type' => $context->actorType,
            'host_actor_id' => $context->actorId,
            'current_step' => 0,
            'created_at' => $now,
            'started_at' => null,
            'finished_at' => null,
            'updated_at' => $now,
        ])->execute();
        $gameId = (int)Yii::$app->db->getLastInsertID();

        foreach ($seats as $index => $seat) {
            Yii::$app->db->createCommand()->insert(self::PLAYERS_TABLE, [
                'game_id' => $gameId,
                'actor_type' => $seat['actor_type'],
                'actor_id' => $seat['actor_id'],
                'seat' => $index,
                'score' => 0,
                'joined_at' => $now,
                'left_at' => null,
            ])->execute();
        }

        return (new Query())->from(self::TABLE)->where(['id' => $gameId])->one();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function joinGame(AuthContext $context, array $row): void
    {
        $players = $this->players((int)$row['id']);
        if (!$this->canJoin($context, $row, $players)) {
            throw new ConflictHttpException('Комната не принимает новых игроков.');
        }
        Yii::$app->db->createCommand()->insert(self::PLAYERS_TABLE, [
            'game_id' => (int)$row['id'],
            'actor_type' => $context->actorType,
            'actor_id' => $context->actorId,
            'seat' => count($players),
            'score' => 0,
            'joined_at' => $this->now(),
            'left_at' => null,
        ])->execute();
        $this->touch((int)$row['id']);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function leaveGame(AuthContext $context, array $row): void
    {
        $player = $this->myPlayer($context, (int)$row['id']);
        if ($player === null) {
            throw new NotFoundHttpException('Вы не состоите в игре.');
        }

        if ((string)$row['status'] === self::STATUS_PLAYING) {
            Yii::$app->db->createCommand()->update(self::TASKS_TABLE, [
                'status' => 'skipped',
                'completed_at' => $this->now(),
            ], ['game_id' => (int)$row['id'], 'actor_type' => $context->actorType, 'actor_id' => $context->actorId, 'status' => 'pending'])->execute();
            Yii::$app->db->createCommand()->update(self::PLAYERS_TABLE, ['left_at' => $this->now()], ['id' => (int)$player['id']])->execute();
        } else {
            Yii::$app->db->createCommand()->delete(self::PLAYERS_TABLE, ['id' => (int)$player['id']])->execute();
        }

        $remaining = $this->players((int)$row['id']);
        if ($remaining === []) {
            Yii::$app->db->createCommand()->delete(self::TABLE, ['id' => (int)$row['id']])->execute();
            return;
        }
        if ((string)$row['host_actor_type'] === $context->actorType && (int)$row['host_actor_id'] === $context->actorId) {
            $newHost = $remaining[0];
            Yii::$app->db->createCommand()->update(self::TABLE, [
                'host_actor_type' => $newHost['actor_type'],
                'host_actor_id' => (int)$newHost['actor_id'],
                'updated_at' => $this->now(),
            ], ['id' => (int)$row['id']])->execute();
        }
        $this->touch((int)$row['id']);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function startGame(AuthContext $context, array $row): void
    {
        $this->assertHost($context, $row);
        if ((string)$row['status'] !== self::STATUS_LOBBY) {
            throw new ConflictHttpException('Игра уже началась.');
        }
        $players = $this->players((int)$row['id']);
        if (count($players) < GarticMode::minPlayers((string)$row['mode'])) {
            throw new ConflictHttpException('Недостаточно игроков для старта.');
        }

        Yii::$app->db->createCommand()->delete(self::TASKS_TABLE, ['game_id' => (int)$row['id']])->execute();
        $this->generateTasks((int)$row['id'], (string)$row['mode'], $players);
        $this->activateStep((int)$row['id'], 0);
        Yii::$app->db->createCommand()->update(self::TABLE, [
            'status' => self::STATUS_PLAYING,
            'current_step' => 0,
            'started_at' => $this->now(),
            'updated_at' => $this->now(),
        ], ['id' => (int)$row['id']])->execute();
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, array<string, mixed>> $players
     */
    private function generateTasks(int $gameId, string $mode, array $players): void
    {
        $now = $this->now();
        $count = count($players);
        $steps = GarticMode::steps($mode);

        if (!GarticMode::chain($mode)) {
            foreach ($players as $index => $player) {
                Yii::$app->db->createCommand()->insert(self::TASKS_TABLE, [
                    'game_id' => $gameId,
                    'round_no' => $index,
                    'step_no' => 0,
                    'type' => $steps[0],
                    'actor_type' => $player['actor_type'],
                    'actor_id' => (int)$player['actor_id'],
                    'status' => 'pending',
                    'created_at' => $now,
                ])->execute();
            }
            return;
        }

        foreach ($players as $round => $player) {
            foreach ($steps as $step => $type) {
                $assignee = $players[($round + $step) % $count];
                Yii::$app->db->createCommand()->insert(self::TASKS_TABLE, [
                    'game_id' => $gameId,
                    'round_no' => $round,
                    'step_no' => $step,
                    'type' => $type,
                    'actor_type' => $assignee['actor_type'],
                    'actor_id' => (int)$assignee['actor_id'],
                    'status' => 'pending',
                    'created_at' => $now,
                ])->execute();
            }
        }
    }

    private function activateStep(int $gameId, int $step): void
    {
        $row = (new Query())->from(self::TABLE)->where(['id' => $gameId])->one();
        $steps = GarticMode::steps((string)$row['mode']);
        $limit = GarticMode::timeLimit((string)$row['mode'], $steps[$step]);
        $now = $this->now();
        $updates = ['step_started_at' => $now, 'deadline_at' => $limit > 0 ? date('Y-m-d H:i:s', time() + $limit) : null];
        Yii::$app->db->createCommand()->update(self::TASKS_TABLE, $updates, ['game_id' => $gameId, 'step_no' => $step])->execute();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function submitTask(AuthContext $context, array $row, array $body): void
    {
        $task = $this->activeTask($context, $row, $body);
        $type = (string)$task['type'];

        if ($type === GarticMode::STEP_DRAW) {
            $drawing = $this->normalizeDrawing($body['drawing'] ?? null);
            if ($drawing === null) {
                throw new BadRequestHttpException('Некорректный рисунок.');
            }
            $updates = ['output_drawing' => $drawing];
        } else {
            $text = trim((string)($body['text'] ?? ''));
            if ($text === '' || mb_strlen($text) > self::MAX_TEXT_LENGTH) {
                throw new BadRequestHttpException(sprintf('Текст обязателен и не длиннее %d символов.', self::MAX_TEXT_LENGTH));
            }
            $updates = ['output_text' => $text];
        }

        $onTime = $task['deadline_at'] === null || $task['deadline_at'] === '' || $task['deadline_at'] >= $this->now();
        $updates['status'] = 'done';
        $updates['completed_at'] = $this->now();

        Yii::$app->db->createCommand()->update(self::TASKS_TABLE, $updates, ['id' => (int)$task['id']])->execute();
        Yii::$app->db->createCommand()->update(
            self::PLAYERS_TABLE,
            ['score' => new Expression('score + ' . ($onTime ? 2 : 1))],
            ['game_id' => (int)$row['id'], 'actor_type' => $context->actorType, 'actor_id' => $context->actorId]
        )->execute();

        $this->advanceStep((int)$row['id']);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function skipTask(AuthContext $context, array $row, array $body): void
    {
        $task = $this->activeTask($context, $row, $body);
        if ($task['deadline_at'] === null || $task['deadline_at'] === '') {
            throw new BadRequestHttpException('Для этого шага нет ограничения времени, пропуск невозможен.');
        }
        if ($task['deadline_at'] > $this->now()) {
            throw new ConflictHttpException('Время ещё не вышло.');
        }
        Yii::$app->db->createCommand()->update(self::TASKS_TABLE, [
            'status' => 'skipped',
            'completed_at' => $this->now(),
        ], ['id' => (int)$task['id']])->execute();
        $this->advanceStep((int)$row['id']);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function activeTask(AuthContext $context, array $row, array $body): array
    {
        if ((string)$row['status'] !== self::STATUS_PLAYING) {
            throw new ConflictHttpException('Игра не идёт.');
        }
        $task = (new Query())->from(self::TASKS_TABLE)->where(['id' => (int)($body['task_id'] ?? 0)])->one();
        if (!is_array($task) || (int)$task['game_id'] !== (int)$row['id']) {
            throw new NotFoundHttpException('Задание не найдено.');
        }
        if ($task['actor_type'] !== $context->actorType || (int)$task['actor_id'] !== $context->actorId) {
            throw new ForbiddenHttpException('Задание назначено другому игроку.');
        }
        if ((string)$task['status'] !== 'pending') {
            throw new ConflictHttpException('Задание уже обработано.');
        }
        if ((int)$task['step_no'] !== (int)$row['current_step']) {
            throw new ConflictHttpException('Сейчас не ваш ход этого шага.');
        }
        return $task;
    }

    private function advanceStep(int $gameId): void
    {
        $row = (new Query())->from(self::TABLE)->where(['id' => $gameId])->one();
        $steps = GarticMode::steps((string)$row['mode']);
        $current = (int)$row['current_step'];

        $pending = (int)(new Query())->from(self::TASKS_TABLE)
            ->where(['game_id' => $gameId, 'step_no' => $current, 'status' => 'pending'])
            ->count();
        if ($pending > 0) {
            return;
        }

        $current++;
        if ($current >= count($steps)) {
            Yii::$app->db->createCommand()->update(self::TABLE, [
                'status' => self::STATUS_FINISHED,
                'current_step' => $current,
                'finished_at' => $this->now(),
                'updated_at' => $this->now(),
            ], ['id' => $gameId])->execute();
            return;
        }

        Yii::$app->db->createCommand()->update(self::TABLE, [
            'current_step' => $current,
            'updated_at' => $this->now(),
        ], ['id' => $gameId])->execute();
        $this->activateStep($gameId, $current);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function playAgain(AuthContext $context, array $row): void
    {
        $this->assertHost($context, $row);
        if ((string)$row['status'] !== self::STATUS_FINISHED) {
            throw new ConflictHttpException('Игра ещё не завершена.');
        }
        Yii::$app->db->createCommand()->delete(self::TASKS_TABLE, ['game_id' => (int)$row['id']])->execute();
        Yii::$app->db->createCommand()->update(self::PLAYERS_TABLE, [
            'score' => 0,
            'left_at' => null,
        ], ['game_id' => (int)$row['id']])->execute();
        Yii::$app->db->createCommand()->update(self::TABLE, [
            'status' => self::STATUS_LOBBY,
            'current_step' => 0,
            'started_at' => null,
            'finished_at' => null,
            'updated_at' => $this->now(),
        ], ['id' => (int)$row['id']])->execute();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function assertHost(AuthContext $context, array $row): void
    {
        if ((string)$row['host_actor_type'] !== $context->actorType || (int)$row['host_actor_id'] !== $context->actorId) {
            throw new ForbiddenHttpException('Действие доступно только ведущему.');
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function myPlayer(AuthContext $context, int $gameId): ?array
    {
        return (new Query())->from(self::PLAYERS_TABLE)
            ->where(['game_id' => $gameId, 'actor_type' => $context->actorType, 'actor_id' => $context->actorId, 'left_at' => null])
            ->one() ?: null;
    }

    private function touch(int $gameId): void
    {
        Yii::$app->db->createCommand()->update(self::TABLE, ['updated_at' => $this->now()], ['id' => $gameId])->execute();
    }

    /**
     * @return string|null
     */
    private function normalizeDrawing(mixed $drawing): ?string
    {
        if (is_string($drawing)) {
            $drawing = json_decode($drawing, true);
        }
        if (!is_array($drawing) || $drawing === [] || count($drawing) > self::MAX_STROKES) {
            return null;
        }
        $normalized = [];
        foreach ($drawing as $stroke) {
            if (!is_array($stroke)) {
                return null;
            }
            $points = $stroke['points'] ?? null;
            if (!is_array($points) || $points === [] || count($points) > self::MAX_POINTS_PER_STROKE) {
                return null;
            }
            $cleanPoints = [];
            foreach ($points as $point) {
                if (!is_array($point) || count($point) < 2 || !is_numeric($point[0]) || !is_numeric($point[1])) {
                    return null;
                }
                $cleanPoints[] = [round((float)$point[0], 1), round((float)$point[1], 1)];
            }
            $normalized[] = [
                'color' => substr((string)($stroke['color'] ?? '#111111'), 0, 32),
                'size' => max(1, min(200, (int)($stroke['size'] ?? 4))),
                'opacity' => max(0.05, min(1.0, (float)($stroke['opacity'] ?? 1))),
                'points' => $cleanPoints,
            ];
        }
        $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || strlen($encoded) > self::MAX_DRAWING_LENGTH) {
            return null;
        }
        return $encoded;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function snapshot(AuthContext $context, array $row): array
    {
        $gameId = (int)$row['id'];
        $mode = (string)$row['mode'];
        $status = (string)$row['status'];
        $hidden = GarticMode::hidden($mode);
        $finished = $status === self::STATUS_FINISHED;
        $steps = GarticMode::steps($mode);

        $players = $this->players($gameId);
        $myPlayer = $this->myPlayer($context, $gameId);

        $taskRows = (new Query())->from(self::TASKS_TABLE)
            ->where(['game_id' => $gameId])
            ->orderBy(['round_no' => SORT_ASC, 'step_no' => SORT_ASC, 'id' => SORT_ASC])
            ->all();

        $myActiveTask = null;
        $taskViews = [];
        foreach ($taskRows as $task) {
            $isMine = $task['actor_type'] === $context->actorType && (int)$task['actor_id'] === $context->actorId;
            $contentVisible = $finished
                || ($isMine && ((string)$task['status'] !== 'done' || !$hidden));
            if ($isMine && (string)$task['status'] === 'pending' && (int)$task['step_no'] === (int)$row['current_step'] && $status === self::STATUS_PLAYING) {
                $myActiveTask = (int)$task['id'];
            }
            $taskViews[] = [
                'id' => (int)$task['id'],
                'round_no' => (int)$task['round_no'],
                'step_no' => (int)$task['step_no'],
                'type' => (string)$task['type'],
                'type_label' => GarticMode::stepLabel((string)$task['type']),
                'assignee_name' => $this->actorName((string)$task['actor_type'], (int)$task['actor_id']),
                'assignee_is_me' => $isMine,
                'status' => (string)$task['status'],
                'deadline_at' => $task['deadline_at'],
                'input_text' => $contentVisible ? $task['input_text'] : null,
                'input_drawing' => $contentVisible ? $task['input_drawing'] : null,
                'output_text' => $contentVisible ? $task['output_text'] : null,
                'output_drawing' => $contentVisible ? $task['output_drawing'] : null,
                'locked' => !$contentVisible && (string)$task['status'] !== 'pending',
            ];
        }

        $reveal = null;
        if ($finished) {
            $rows = [];
            foreach ($taskViews as $task) {
                $rows[$task['round_no']][] = $task;
            }
            $ordered = array_values($rows);
            if ($hidden) {
                mt_srand($gameId * 7919);
                shuffle($ordered);
                mt_srand();
            }
            $reveal = $ordered;
        }

        return [
            'id' => $gameId,
            'mode' => $mode,
            'mode_label' => GarticMode::label($mode),
            'status' => $status,
            'is_open' => (bool)$row['is_open'],
            'current_step' => (int)$row['current_step'],
            'server_time' => $this->now(),
            'host' => ['actor_type' => (string)$row['host_actor_type'], 'actor_id' => (int)$row['host_actor_id']],
            'players' => array_map(static function (array $player) use ($context, $row): array {
                return [
                    'actor_type' => (string)$player['actor_type'],
                    'actor_id' => (int)$player['actor_id'],
                    'name' => (string)$player['name'],
                    'seat' => (int)$player['seat'],
                    'score' => (int)$player['score'],
                    'is_me' => $player['actor_type'] === $context->actorType && (int)$player['actor_id'] === $context->actorId,
                    'is_host' => (string)$player['actor_type'] === (string)$row['host_actor_type']
                        && (int)$player['actor_id'] === (int)$row['host_actor_id'],
                ];
            }, $players),
            'steps' => array_map(static function (string $type) use ($mode): array {
                return [
                    'type' => $type,
                    'label' => GarticMode::stepLabel($type),
                    'time_limit' => GarticMode::timeLimit($mode, $type),
                ];
            }, $steps),
            'is_host' => (string)$row['host_actor_type'] === $context->actorType && (int)$row['host_actor_id'] === $context->actorId,
            'my_active_task' => $myActiveTask,
            'can_start' => (string)$row['status'] === self::STATUS_LOBBY
                && (string)$row['host_actor_type'] === $context->actorType
                && (int)$row['host_actor_id'] === $context->actorId
                && count($players) >= GarticMode::minPlayers($mode),
            'tasks' => $taskViews,
            'reveal' => $reveal,
        ];
    }
}