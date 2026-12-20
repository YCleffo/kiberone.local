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
            ]);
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
        return array_map(static fn(array $group) => ['id' => (int)$group['id'], 'name' => $group['name']], $query->asArray()->all());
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
