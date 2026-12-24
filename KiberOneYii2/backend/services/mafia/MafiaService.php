<?php

namespace backend\services\mafia;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\Groups;
use app\models\StudentGroupMembership;
use backend\components\auth\AuthContext;
use backend\components\auth\Role;
use backend\components\LockedQuery;
use Yii;
use yii\db\Expression;
use yii\db\JsonExpression;
use yii\db\Query;
use yii\helpers\Json;
use yii\web\BadRequestHttpException;
use yii\web\ConflictHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

final class MafiaService
{
    private const TABLE = '{{%mafia_games}}';
    private const HOST_TABLE = '{{%mafia_host_games}}';

    public function hostedState(AuthContext $context): array
    {
        $this->assertHostActor($context);
        return $this->hostedSnapshot($context, $this->findHostedGame($context->actorId));
    }

    public function hostedAction(AuthContext $context, array $body): array
    {
        $this->assertHostActor($context);
        return Yii::$app->db->transaction(function () use ($context, $body): array {
            $host = $context->actorId;
            LockedQuery::all((new Query())->select('id')->from(Admins::tableName())->where(['id' => $host]), Yii::$app->db);
            $row = $this->findHostedGame($host, true);
            $game = $row === null ? null : $this->decodeGame($row);
            $action = $body['action'] ?? null;
            if ($action === 'create') {
                if ($game !== null && !$game->isFinished()) {
                    throw new ConflictHttpException('Завершите текущую партию.');
                }
                if ($row !== null && ($body['game_key'] ?? null) !== $row['game_key']) {
                    throw new ConflictHttpException('Состояние игры изменилось. Обновите страницу.');
                }
                $names = $body['players'] ?? null;
                if (!is_array($names) || !array_is_list($names) || count($names) < 4 || count($names) > MafiaGame::MAX_PLAYERS) {
                    throw new BadRequestHttpException('Выберите от 4 до 25 игроков.');
                }
                $roster = [];
                foreach ($names as $index => $name) {
                    if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 160) {
                        throw new BadRequestHttpException('Введите имя каждого игрока.');
                    }
                    $id = $index + 1;
                    $roster[$id] = ['id' => $id, 'name' => trim($name)];
                }
                $plan = $body['role_plan'] ?? null;
                if (!is_array($plan)) {
                    throw new BadRequestHttpException('Укажите состав ролей.');
                }
                $game = MafiaGame::lobby();
                $game->startHosted($roster, $plan);
                $values = ['game_key' => bin2hex(random_bytes(16)), 'state_json' => new JsonExpression($game->state()),
                    'revision' => (int)($row['revision'] ?? 0) + 1, 'updated_at' => new Expression('CURRENT_TIMESTAMP')];
                $command = Yii::$app->db->createCommand();
                if ($row === null) {
                    $command->insert(self::HOST_TABLE, ['host_id' => $host] + $values)->execute();
                } else {
                    $command->update(self::HOST_TABLE, $values, ['host_id' => $host])->execute();
                }
            } else {
                $gameKey = (string)($body['game_key'] ?? '');
                if ($row === null || $game === null || !hash_equals((string)$row['game_key'], $gameKey)
                    || $this->integer($body['step'] ?? -1) !== $game->state()['step']
                    || $this->integer($body['revision'] ?? 0) !== (int)$row['revision']) {
                    throw new ConflictHttpException('Состояние игры изменилось. Обновите страницу.');
                }
                match ($action) {
                    'vote' => $game->vote($this->integer($body['voter_id'] ?? 0), $this->integer($body['target_id'] ?? -1)),
                    'advance' => $game->advance(),
                    'cancel' => $game->cancel(),
                    default => throw new BadRequestHttpException('Неизвестное действие игры.'),
                };
                Yii::$app->db->createCommand()->update(self::HOST_TABLE, [
                    'state_json' => new JsonExpression($game->state()),
                    'revision' => (int)$row['revision'] + 1,
                    'updated_at' => new Expression('CURRENT_TIMESTAMP'),
                ], ['host_id' => $host])->execute();
            }
            return $this->hostedSnapshot($context, $this->findHostedGame($host, true));
        });
    }

    private function assertHostActor(AuthContext $context): void
    {
        $this->assertActor($context);
        if (!$context->isStaff()) {
            throw new ForbiddenHttpException('Очная игра доступна ведущему.');
        }
    }

    private function findHostedGame(int $host, bool $lock = false): ?array
    {
        $query = (new Query())->from(self::HOST_TABLE)->where(['host_id' => $host]);
        $row = $lock ? (LockedQuery::all($query, Yii::$app->db)[0] ?? false) : $query->one();
        return $row === false ? null : $row;
    }

    private function hostedSnapshot(AuthContext $context, ?array $row): array
    {
        $view = null;
        if ($row !== null) {
            $game = $this->decodeGame($row);
            $view = $game->view(null, true, $game->state()['players']) + [
                'game_key' => $row['game_key'],
                'revision' => (int)$row['revision'],
                'host_name' => trim($context->actor->first_name . ' ' . $context->actor->last_name),
                'is_host' => true,
                'can_cancel' => !$game->isFinished(),
            ];
        }
        return ['group' => null, 'game' => $view, 'can_create' => true, 'hosted' => true];
    }

    public function state(AuthContext $context, int $requestedGroup = 0, bool $listOnly = false): array
    {
        $this->assertActor($context);
        $groupId = $listOnly && $context->isStaff() ? 0 : $this->resolveGroup($context, $requestedGroup);
        if ($groupId === 0) {
            return [
                'group' => null,
                'groups' => $context->isStaff() ? $this->availableGroups($context->actor) : [],
                'game' => null,
            ];
        }
        $group = Groups::findOne($groupId);
        return $this->snapshot($context, $group, $this->findGame($groupId));
    }

    public function action(AuthContext $context, array $body): array
    {
        $this->assertActor($context);
        $groupId = $this->resolveGroup($context, $this->integer($body['group_id'] ?? 0));
        if ($groupId === 0) {
            throw new BadRequestHttpException('Выберите группу для игры.');
        }
        $action = $body['action'] ?? null;
        if (!is_string($action)) {
            throw new BadRequestHttpException('Укажите действие.');
        }
        return Yii::$app->db->transaction(function () use ($context, $body, $groupId, $action): array {
            $lockedGroup = LockedQuery::all((new Query())->select('id')->from(Groups::tableName())
                ->where(['id' => $groupId]), Yii::$app->db);
            if ($lockedGroup === []) {
                throw new NotFoundHttpException('Группа не найдена.');
            }
            $group = Groups::findOne($groupId);
            if ($group === null) {
                throw new NotFoundHttpException('Группа не найдена.');
            }
            // Serialize transitions and ballots on a single group row and recheck access after locking it.
            if ($this->resolveGroup($context, $groupId, true) !== $groupId) {
                throw new ForbiddenHttpException('Группа недоступна.');
            }

            $row = $this->findGame($groupId, true);
            $game = $row === null ? null : $this->decodeGame($row);
            if ($action === 'create') {
                $this->createGame($context, $groupId, $row, $game, $body);
                return $this->snapshot($context, $group, $this->findGame($groupId, true));
            }
            if ($row === null || $game === null) {
                throw new ConflictHttpException('Игра ещё не создана.');
            }
            if (
                !is_string($body['game_key'] ?? null)
                || !hash_equals($row['game_key'], $body['game_key'])
                || $this->integer($body['step'] ?? -1) !== $game->state()['step']
            ) {
                throw new ConflictHttpException('Игра уже перешла к следующему ходу. Обновите состояние.');
            }

            $roster = $this->roster($groupId, $action === 'start');
            $this->applyAction($context, $row, $game, $roster, $action, $body);
            Yii::$app->db->createCommand()->update(self::TABLE, [
                'state_json' => new JsonExpression($game->state()),
                'revision' => (int)$row['revision'] + 1,
                'updated_at' => new Expression('CURRENT_TIMESTAMP'),
            ], ['id' => $row['id']])->execute();
            return $this->snapshot($context, $group, $this->findGame($groupId, true));
        });
    }

    private function applyAction(
        AuthContext $context, array $row, MafiaGame $game, array $roster, string $action, array $body
    ): void {
        if ($context->isStudent()) {
            if (!isset($roster[$context->actorId])) {
                throw new ForbiddenHttpException('Вы не состоите в этой группе.');
            }
            if ($action === 'ready') {
                if (!is_bool($body['ready'] ?? null)) {
                    throw new BadRequestHttpException('Укажите готовность.');
                }
                $game->setReady($context->actorId, $body['ready'], $roster);
                return;
            }
            if ($action === 'vote') {
                $game->vote($context->actorId, $this->integer($body['target_id'] ?? -1));
                return;
            }
            throw new ForbiddenHttpException('Управлять игрой может только ведущий.');
        }

        if ($action === 'take_host' && $context->isStaff() && $context->actor->isAdmin()) {
            $phase = (string)($game->state()['phase'] ?? '');
            if (in_array($phase, ['ended', 'cancelled'], true)) {
                throw new ConflictHttpException('Игра уже завершена.');
            }
            Yii::$app->db->createCommand()->update(self::TABLE, ['host_id' => $context->actorId], ['id' => (int)$row['id']])->execute();
            return;
        }

        if ($action === 'cancel' && $this->canCancel($context, $row)) {
            $game->cancel();
            return;
        }
        if (!$this->isHost($context, $row)) {
            throw new ForbiddenHttpException('Эту игру ведёт другой сотрудник.');
        }
        match ($action) {
            'start' => $game->start($roster),
            'advance' => $game->advance(),
            default => throw new BadRequestHttpException('Неизвестное действие игры.'),
        };
    }

    private function createGame(
        AuthContext $context, int $groupId, ?array $row, ?MafiaGame $game, array $body
    ): void {
        if (!$context->isStaff()) {
            throw new ForbiddenHttpException('Создавать игру может только сотрудник.');
        }
        if ($game !== null && !$game->isFinished()) {
            if ($this->isHost($context, $row)) {
                return;
            }
            throw new ConflictHttpException('В этой группе уже идёт игра.');
        }
        if ($row !== null && ($body['game_key'] ?? null) !== $row['game_key']) {
            throw new ConflictHttpException('Состояние игры изменилось. Обновите страницу.');
        }
        $values = [
            'group_id' => $groupId,
            'host_id' => $context->actorId,
            'game_key' => bin2hex(random_bytes(16)),
            'state_json' => new JsonExpression(MafiaGame::lobby()->state()),
            'revision' => (int)($row['revision'] ?? 0) + 1,
            'created_at' => new Expression('CURRENT_TIMESTAMP'),
            'updated_at' => new Expression('CURRENT_TIMESTAMP'),
        ];
        $command = Yii::$app->db->createCommand();
        if ($row === null) {
            $command->insert(self::TABLE, $values)->execute();
        } else {
            $command->update(self::TABLE, $values, ['id' => $row['id']])->execute();
        }
    }

    private function snapshot(AuthContext $context, ?Groups $group, ?array $row): array
    {
        if ($group === null) {
            throw new NotFoundHttpException('Группа не найдена.');
        }
        $view = null;
        if ($row !== null) {
            $game = $this->decodeGame($row);
            $host = $this->isHost($context, $row);
            $view = $game->view(
                $context->isStudent() ? $context->actorId : null,
                $host,
                $this->roster((int)$group->id)
            ) + [
                'game_key' => $row['game_key'],
                'revision' => (int)$row['revision'],
                'host_name' => trim(($row['host_first_name'] ?? '') . ' ' . ($row['host_last_name'] ?? '')),
                'is_host' => $host,
                'can_cancel' => !$game->isFinished() && $this->canCancel($context, $row),
            ];
        }
        return [
            'group' => ['id' => (int)$group->id, 'name' => $group->name],
            'game' => $view,
            'can_create' => $context->isStaff(),
        ];
    }

    private function resolveGroup(AuthContext $context, int $requested, bool $lock = false): int
    {
        if ($context->isStudent()) {
            $membership = StudentGroupMembership::find()->select('group_id')->where([
                'student_id' => $context->actorId,
                'status' => StudentGroupMembership::STATUS_ACTIVE,
                'left_at' => null,
            ])->orderBy(['joined_at' => SORT_DESC, 'id' => SORT_DESC]);
            $group = $lock
                ? (int)(LockedQuery::all($membership, Yii::$app->db)[0]['group_id'] ?? 0)
                : (int)$membership->scalar();
            if ($requested > 0 && $requested !== $group) {
                throw new ForbiddenHttpException('Доступна только ваша текущая группа.');
            }
            return $group;
        }

        if ($requested > 0) {
            $allowed = $context->actor->isAdmin() || AdminGroup::find()->where([
                'admin_id' => $context->actorId,
                'group_id' => $requested,
            ])->exists();
            if (!$allowed) {
                throw new ForbiddenHttpException('У вас нет доступа к этой группе.');
            }
            return $requested;
        }

        $groups = $this->availableGroups($context->actor);
        if (count($groups) === 1) {
            return $groups[0]['id'];
        }
        $recent = (new Query())->select('group_id')->from(self::TABLE)
            ->where(['host_id' => $context->actorId, 'group_id' => array_column($groups, 'id')])
            ->andWhere(new Expression("JSON_UNQUOTE(JSON_EXTRACT(state_json, '$.phase')) NOT IN ('ended', 'cancelled')"))
            ->orderBy(['updated_at' => SORT_DESC])->scalar();
        return (int)$recent;
    }

    private function availableGroups(Admins $actor): array
    {
        $query = Groups::find()->select(['id', 'name'])->orderBy(['name' => SORT_ASC]);
        if (!$actor->isAdmin()) {
            $query->andWhere(['id' => AdminGroup::find()->select('group_id')->where(['admin_id' => $actor->id])]);
        }
        return array_map(static fn(array $group): array => ['id' => (int)$group['id'], 'name' => $group['name']], $query->asArray()->all());
    }

    private function roster(int $groupId, bool $lock = false): array
    {
        $query = (new Query())->select(['u.id', 'u.first_name', 'u.last_name'])
            ->from(['m' => StudentGroupMembership::tableName()])
            ->innerJoin(['u' => '{{%users}}'], 'u.id = m.student_id')
            ->where(['m.group_id' => $groupId, 'm.status' => StudentGroupMembership::STATUS_ACTIVE, 'm.left_at' => null])
            ->orderBy(['u.last_name' => SORT_ASC, 'u.first_name' => SORT_ASC, 'u.id' => SORT_ASC]);
        $rows = $lock ? LockedQuery::all($query, Yii::$app->db) : $query->all();
        $roster = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $roster[$id] = ['id' => $id, 'name' => trim($row['first_name'] . ' ' . $row['last_name'])];
        }
        return $roster;
    }

    private function findGame(int $groupId, bool $lock = false): ?array
    {
        $query = (new Query())->select(['g.*', 'host_first_name' => 'h.first_name', 'host_last_name' => 'h.last_name'])
            ->from(['g' => self::TABLE])->innerJoin(['h' => '{{%admins}}'], 'h.id = g.host_id')
            ->where(['g.group_id' => $groupId]);
        $row = $lock ? (LockedQuery::all($query, Yii::$app->db)[0] ?? false) : $query->one();
        return $row === false ? null : $row;
    }

    private function decodeGame(array $row): MafiaGame
    {
        return new MafiaGame(Json::decode($row['state_json']));
    }

    private function isHost(AuthContext $context, array $row): bool
    {
        return $context->isStaff() && $context->actorId === (int)$row['host_id'];
    }

    private function canCancel(AuthContext $context, array $row): bool
    {
        return $context->isStaff() && ($this->isHost($context, $row) || $context->actor->isAdmin());
    }

    private function assertActor(AuthContext $context): void
    {
        if ($context->isStudent() || ($context->isStaff() && $context->actor instanceof Admins
            && in_array(Role::forStaff($context->actor), ['admin', 'superadmin', 'tutor', 'assistant'], true))) {
            return;
        }
        throw new ForbiddenHttpException('Игра доступна ученикам и сотрудникам школы.');
    }

    private function integer(mixed $value): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer < 0) {
            throw new BadRequestHttpException('Некорректный параметр игры.');
        }
        return $integer;
    }
}
