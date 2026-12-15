<?php

namespace backend\services\staff;

use app\models\AdminGroup;
use app\models\Admins;
use app\models\ParentInvites;
use app\models\Parents;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\services\audit\AuditService;
use Yii;

final class StaffParentInvitesService
{
    private const STATUSES = ['active', 'used', 'expired', 'revoked'];

    public function listInvites(Admins $actor, array $query): array
    {
        if (!$this->canManageInvites($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $status = trim((string)($query['status'] ?? ''));
        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            return $this->fail('Некорректный статус.', 422, 'validation_error');
        }

        $modelQuery = ParentInvites::find()->with(['student', 'createdBy']);
        $studentId = (int)($query['student_id'] ?? 0);
        if ($studentId > 0) {
            $modelQuery->andWhere(['student_id' => $studentId]);
        }
        if (!$actor->isAdmin()) {
            $studentIds = $this->allowedStudentIds($actor);
            if ($studentIds === []) {
                return [
                    'success' => true,
                    'invites' => [],
                    'data' => [],
                    'pagination' => ['page' => 1, 'limit' => 50, 'pageSize' => 50, 'total' => 0, 'total_pages' => 0],
                ];
            }
            $modelQuery->andWhere(['student_id' => $studentIds]);
        }

        $now = time();
        $all = $modelQuery->orderBy(['id' => SORT_DESC])->all();
        $serialized = [];
        foreach ($all as $invite) {
            $inviteStatus = $this->inviteStatus($invite, $now);
            if ($status !== '' && $inviteStatus !== $status) {
                continue;
            }
            $serialized[] = $this->serializeInvite($invite, $inviteStatus);
        }

        $page = max(1, (int)($query['page'] ?? 1));
        $limitRaw = $query['limit'] ?? $query['pageSize'] ?? $query['per_page'] ?? 50;
        $limit = max(1, min(200, (int)$limitRaw));
        $total = count($serialized);
        $items = array_slice($serialized, ($page - 1) * $limit, $limit);

        return [
            'success' => true,
            'invites' => $items,
            'data' => $items,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'pageSize' => $limit,
                'total' => $total,
                'total_pages' => $limit > 0 ? (int)ceil($total / $limit) : 0,
            ],
        ];
    }

    public function viewInvite(Admins $actor, int $id): array
    {
        if (!$this->canManageInvites($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $invite = ParentInvites::find()->where(['id' => $id])->with(['student', 'createdBy'])->one();
        if (!$invite instanceof ParentInvites) {
            return $this->fail('Приглашение не найдено.', 404, 'not_found');
        }
        if (!$this->canAccessInvite($actor, $invite)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        return [
            'success' => true,
            'invite' => $this->serializeInvite($invite, $this->inviteStatus($invite, time())),
        ];
    }

    public function revokeInvite(Admins $actor, int $id): array
    {
        if (!$this->canManageInvites($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $invite = ParentInvites::find()->where(['id' => $id])->with(['student', 'createdBy'])->one();
        if (!$invite instanceof ParentInvites) {
            return $this->fail('Приглашение не найдено.', 404, 'not_found');
        }
        if (!$this->canAccessInvite($actor, $invite)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $status = $this->inviteStatus($invite, time());
        if ($status === 'used') {
            return $this->fail('Приглашение уже использовано.', 409, 'conflict');
        }
        if ($invite->revoked_at !== null) {
            return $this->fail('Приглашение уже отозвано.', 409, 'conflict');
        }

        $invite->revoked_at = date('Y-m-d H:i:s');
        if (!$invite->save(false, ['revoked_at'])) {
            return $this->fail('Не удалось отозвать приглашение.');
        }

        (new AuditService())->record('invite.revoke', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent_invite',
            'subject_id' => (string)$invite->id,
            'summary' => 'Отозвано приглашение #' . $invite->id,
            'metadata' => ['student_id' => (int)$invite->student_id],
        ]);

        return [
            'success' => true,
            'invite' => $this->serializeInvite($invite, $this->inviteStatus($invite, time())),
        ];
    }

    public function deleteInvite(Admins $actor, int $id): array
    {
        if (!$this->canManageInvites($actor)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $invite = ParentInvites::find()->where(['id' => $id])->with(['student', 'createdBy'])->one();
        if (!$invite instanceof ParentInvites) {
            return $this->fail('Приглашение не найдено.', 404, 'not_found');
        }
        if (!$this->canAccessInvite($actor, $invite)) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $studentId = (int)$invite->student_id;
        if ($invite->delete() === false) {
            return $this->fail('Не удалось удалить приглашение.');
        }

        (new AuditService())->record('invite.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent_invite',
            'subject_id' => (string)$id,
            'summary' => 'Удалено приглашение #' . $id,
            'metadata' => ['student_id' => $studentId],
        ]);

        return ['success' => true, 'message' => 'Приглашение удалено.'];
    }

    private function canManageInvites(Admins $actor): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }
        $role = mb_strtolower(trim((string)$actor->role), 'UTF-8');

        return in_array($role, ['tutor', 'тьютор'], true);
    }

    /**
     * @return int[]
     */
    private function allowedStudentIds(Admins $actor): array
    {
        $groupIds = array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => (int)$actor->id])->column());
        if ($groupIds === []) {
            return [];
        }

        return array_values(array_unique(array_map('intval', StudentGroupMembership::find()
            ->select('student_id')
            ->where([
                'group_id' => $groupIds,
                'status' => StudentGroupMembership::STATUS_ACTIVE,
                'left_at' => null,
            ])
            ->column())));
    }

    private function canAccessInvite(Admins $actor, ParentInvites $invite): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }
        $groupIds = array_map('intval', AdminGroup::find()->select('group_id')->where(['admin_id' => (int)$actor->id])->column());
        if ($groupIds === []) {
            return false;
        }

        return StudentGroupMembership::find()
            ->where([
                'student_id' => (int)$invite->student_id,
                'group_id' => $groupIds,
                'status' => StudentGroupMembership::STATUS_ACTIVE,
                'left_at' => null,
            ])
            ->exists();
    }

    private function serializeInvite(ParentInvites $invite, string $status): array
    {
        $student = $invite->student;
        $creator = $invite->createdBy;
        $parent = $invite->used_by ? Parents::findOne((int)$invite->used_by) : null;

        return [
            'id' => (int)$invite->id,
            'student_id' => (int)$invite->student_id,
            'student_name' => $student ? trim((string)$student->first_name . ' ' . (string)$student->last_name) : null,
            'student' => $student ? [
                'id' => (int)$student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => trim((string)$student->first_name . ' ' . (string)$student->last_name),
            ] : null,
            'created_by' => (int)$invite->created_by,
            'created_by_name' => $creator ? trim((string)$creator->first_name . ' ' . (string)$creator->last_name) : null,
            'created_by_staff' => $creator ? [
                'id' => (int)$creator->id,
                'first_name' => $creator->first_name,
                'last_name' => $creator->last_name,
                'full_name' => trim((string)$creator->first_name . ' ' . (string)$creator->last_name),
            ] : null,
            'used_by' => $invite->used_by !== null ? (int)$invite->used_by : null,
            'used_by_name' => $parent ? $parent->getFullName() : null,
            'used_by_parent' => $parent ? [
                'id' => (int)$parent->id,
                'first_name' => $parent->first_name,
                'last_name' => $parent->last_name,
                'full_name' => $parent->getFullName(),
            ] : null,
            'status' => $status,
            'code' => $invite->code !== null ? (string)$invite->code : null,
            'created_at' => $invite->created_at,
            'expires_at' => $invite->expires_at,
            'used_at' => $invite->used_at,
            'revoked_at' => $invite->revoked_at,
            'consumed_at' => $invite->consumed_at,
            'attempts_left' => $invite->attempts_left !== null ? (int)$invite->attempts_left : null,
        ];
    }

    private function inviteStatus(ParentInvites $invite, int $now): string
    {
        if ($invite->used_by !== null || $invite->used_at !== null || $invite->consumed_at !== null) {
            return 'used';
        }
        if ($invite->revoked_at !== null) {
            return 'revoked';
        }
        $expiresTs = strtotime((string)$invite->expires_at);
        if ($expiresTs !== false && $expiresTs < $now) {
            return 'expired';
        }

        return 'active';
    }

    private function fail(string $message, int $status = 422, string $code = 'validation_error'): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status, 'code' => $code];
    }
}
