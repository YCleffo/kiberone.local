<?php

namespace backend\services\staff;

use backend\components\Pagination;
use app\models\AccountSettings;
use app\models\AdminNotifications;
use app\models\Admins;
use app\models\ApiSession;
use app\models\AuthEmailChallenge;
use app\models\EmailChangeChallenge;
use app\models\ParentInvites;
use app\models\ParentStudent;
use app\models\Parents;
use app\models\PasswordResetToken;
use app\models\Users;
use backend\components\auth\PrincipalResolver;
use backend\serializers\StaffDomainSerializer;
use backend\services\audit\AuditService;
use backend\services\auth\PasswordService;
use backend\services\avatar\AvatarService;
use Yii;

final class StaffParentsService
{
    private const STATUSES = ['pending', 'active', 'blocked', 'rejected'];
    private const RELATIONS = ['мама', 'папа', 'бабушка', 'дедушка', 'опекун'];

    public function listParents(Admins $actor, array $query): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $status = trim((string)($query['status'] ?? ''));
        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            return $this->fail('Некорректный статус.', 422, 'validation_error');
        }

        $modelQuery = Parents::find();
        $search = trim((string)($query['search'] ?? $query['q'] ?? ''));
        if ($search !== '') {
            $terms = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($terms === []) {
                $terms = [$search];
            }
            foreach ($terms as $term) {
                $modelQuery->andWhere([
                    'or',
                    ['like', 'first_name', $term],
                    ['like', 'last_name', $term],
                    ['like', 'email', $term],
                    ['like', 'phone', $term],
                ]);
            }
        }
        if ($status !== '') {
            $modelQuery->andWhere(['status' => $status]);
        }

        $page = max(1, (int)($query['page'] ?? 1));
        $limit = Pagination::parentsLimit($query);
        $total = (int)(clone $modelQuery)->count();

        $parents = $modelQuery
            ->orderBy(['id' => SORT_DESC])
            ->limit($limit)
            ->offset(($page - 1) * $limit)
            ->all();
        $items = array_map(fn (Parents $parent): array => $this->serializeParent($parent), $parents);

        return [
            'success' => true,
            'parents' => $items,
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

    public function viewParent(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($id);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }

        $parentData = $this->serializeParent($parent);
        $invites = $this->serializeParentInvites($id);

        return [
            'success' => true,
            'parent' => $parentData,
            'children' => $parentData['children'],
            'invites' => $invites,
        ];
    }

    public function createParent(Admins $actor, array $data, ?\yii\web\UploadedFile $avatar = null): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }

        $firstName = trim((string)($data['first_name'] ?? ''));
        $lastName = trim((string)($data['last_name'] ?? ''));
        $email = mb_strtolower(trim((string)($data['email'] ?? '')), 'UTF-8');
        $phone = trim((string)($data['phone'] ?? ''));
        $status = trim((string)($data['status'] ?? 'active'));
        if ($status === '') {
            $status = 'active';
        }
        $rawPassword = (string)($data['password'] ?? '');

        $errors = [];
        if ($firstName === '') {
            $errors['first_name'][] = 'Укажите имя.';
        }
        if ($lastName === '') {
            $errors['last_name'][] = 'Укажите фамилию.';
        }
        if ($email === '') {
            $errors['email'][] = 'Укажите email.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'][] = 'Некорректный email.';
        } elseif (!$this->isEmailUnique($email, 'parent', 0)) {
            $errors['email'][] = 'Email уже используется другим аккаунтом.';
        }
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'][] = 'Некорректный статус.';
        }
        if ($phone !== '' && mb_strlen($phone) > 20) {
            $errors['phone'][] = 'Телефон слишком длинный.';
        }
        if ($rawPassword !== '' && mb_strlen($rawPassword) < 8) {
            $errors['password'][] = 'Пароль должен быть не короче 8 символов.';
        }
        if ($errors !== []) {
            return ['success' => false, 'message' => 'Некорректные данные родителя.', 'errors' => $errors, 'status' => 422, 'code' => 'validation_error'];
        }

        $generated = false;
        $plainPassword = $rawPassword;
        if ($plainPassword === '') {
            $plainPassword = (new PasswordService())->generateTemporaryPassword();
            $generated = true;
        }

        $parent = new Parents();
        $parent->setScenario(Parents::SCENARIO_CREATE);
        $parent->first_name = $firstName;
        $parent->last_name = $lastName;
        $parent->email = $email;
        $parent->email_normalized = $email;
        $parent->phone = $phone === '' ? null : $phone;
        $parent->status = $status;
        $parent->must_change = $generated ? 1 : 0;
        $parent->setPassword($plainPassword);
        $now = date('Y-m-d H:i:s');
        $parent->created_at = $now;
        $parent->updated_at = $now;

        if (!(new AvatarService())->handleUpload($parent, $avatar)) {
            return ['success' => false, 'message' => 'Не удалось сохранить родителя.', 'errors' => $parent->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('parent.create', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$parent->id,
            'summary' => 'Создан родитель ' . $parent->getFullName(),
            'metadata' => ['parent_id' => (int)$parent->id, 'parent_email' => $email, 'status' => $status],
        ]);

        $result = ['success' => true, 'parent' => $this->serializeParent($parent)];
        if ($generated) {
            $result['tempPassword'] = $plainPassword;
        }

        return $result;
    }

    public function updateParent(Admins $actor, int $id, array $data, ?\yii\web\UploadedFile $avatar = null): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($id);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }

        $errors = [];
        $firstName = array_key_exists('first_name', $data) ? trim((string)$data['first_name']) : (string)$parent->first_name;
        $lastName = array_key_exists('last_name', $data) ? trim((string)$data['last_name']) : (string)$parent->last_name;
        $email = array_key_exists('email', $data)
            ? mb_strtolower(trim((string)$data['email']), 'UTF-8')
            : mb_strtolower(trim((string)$parent->email), 'UTF-8');
        $status = array_key_exists('status', $data) ? trim((string)$data['status']) : (string)$parent->status;

        if ($firstName === '') {
            $errors['first_name'][] = 'Укажите имя.';
        }
        if ($lastName === '') {
            $errors['last_name'][] = 'Укажите фамилию.';
        }
        if ($email === '') {
            $errors['email'][] = 'Укажите email.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'][] = 'Некорректный email.';
        } elseif (!$this->isEmailUnique($email, 'parent', $id)) {
            $errors['email'][] = 'Email уже используется другим аккаунтом.';
        }
        if (!in_array($status, self::STATUSES, true)) {
            $errors['status'][] = 'Некорректный статус.';
        }
        if (array_key_exists('phone', $data)) {
            $phone = trim((string)$data['phone']);
            if ($phone !== '' && mb_strlen($phone) > 20) {
                $errors['phone'][] = 'Телефон слишком длинный.';
            }
        } else {
            $phone = $parent->phone;
        }
        $newPassword = null;
        if (array_key_exists('password', $data) && $data['password'] !== null && (string)$data['password'] !== '') {
            $newPassword = (string)$data['password'];
            if (mb_strlen($newPassword) < 8) {
                $errors['password'][] = 'Пароль должен быть не короче 8 символов.';
            }
        }
        if ($errors !== []) {
            return ['success' => false, 'message' => 'Некорректные данные родителя.', 'errors' => $errors, 'status' => 422, 'code' => 'validation_error'];
        }

        $parent->first_name = $firstName;
        $parent->last_name = $lastName;
        $parent->email = $email;
        $parent->email_normalized = $email;
        $parent->phone = $phone === '' ? null : $phone;
        $parent->status = $status;
        if ($newPassword !== null) {
            $parent->setPassword($newPassword);
            $parent->must_change = 0;
        }
        $parent->updated_at = date('Y-m-d H:i:s');

        if (!(new AvatarService())->handleUpload($parent, $avatar)) {
            return ['success' => false, 'message' => 'Не удалось сохранить родителя.', 'errors' => $parent->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('parent.update', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$parent->id,
            'summary' => 'Обновлён родитель ' . $parent->getFullName(),
            'metadata' => ['parent_id' => (int)$parent->id, 'status' => $status],
        ]);

        return ['success' => true, 'parent' => $this->serializeParent($parent)];
    }

    public function deleteParent(Admins $actor, int $id): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($id);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }

        $name = $parent->getFullName();
        $email = (string)$parent->email;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            ParentStudent::deleteAll(['parent_id' => $id]);
            ApiSession::deleteAll(['actor_type' => PrincipalResolver::ACTOR_PARENT, 'actor_id' => $id]);
            AccountSettings::deleteAll(['actor_type' => PrincipalResolver::ACTOR_PARENT, 'actor_id' => $id]);
            AdminNotifications::deleteAll([
                'recipient_type' => AdminNotifications::RECIPIENT_PARENT,
                'recipient_id' => $id,
            ]);
            PasswordResetToken::deleteAll(['actor_type' => PrincipalResolver::ACTOR_PARENT, 'actor_id' => $id]);
            AuthEmailChallenge::deleteAll(['actor_type' => PrincipalResolver::ACTOR_PARENT, 'actor_id' => $id]);
            EmailChangeChallenge::deleteAll(['actor_type' => PrincipalResolver::ACTOR_PARENT, 'actor_id' => $id]);
            ParentInvites::updateAll(['used_by' => null], ['used_by' => $id]);

            if ($parent->delete() === false) {
                $transaction->rollBack();
                return $this->fail('Не удалось удалить родителя.');
            }
            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->isActive) {
                $transaction->rollBack();
            }
            throw $exception;
        }

        (new AuditService())->record('parent.delete', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$id,
            'summary' => 'Удалён родитель ' . $name,
            'metadata' => ['parent_id' => $id, 'parent_email' => $email],
        ]);

        return ['success' => true, 'message' => 'Родитель удалён.'];
    }

    public function setStatus(Admins $actor, int $id, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($id);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }

        $status = array_key_exists('status', $data) ? trim((string)$data['status']) : '';
        if ($status === '' && !empty($data['approve'])) {
            $status = 'active';
        }
        if (!in_array($status, self::STATUSES, true)) {
            return ['success' => false, 'message' => 'Некорректный статус.', 'errors' => ['status' => ['Допустимо: pending, active, blocked, rejected.']], 'status' => 422, 'code' => 'validation_error'];
        }

        $previous = (string)$parent->status;
        $parent->status = $status;
        $parent->updated_at = date('Y-m-d H:i:s');
        if (!$parent->save(false, ['status', 'updated_at'])) {
            return $this->fail('Не удалось сохранить статус.');
        }

        (new AuditService())->record('parent.status', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$parent->id,
            'summary' => sprintf('Статус родителя %s: %s → %s', $parent->getFullName(), $previous, $status),
            'changes' => ['status' => ['before' => $previous, 'after' => $status]],
        ]);

        return ['success' => true, 'parent' => $this->serializeParent($parent)];
    }

    public function linkStudent(Admins $actor, int $parentId, array $data): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($parentId);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }

        $studentId = (int)($data['student_id'] ?? 0);
        if ($studentId <= 0) {
            return ['success' => false, 'message' => 'Требуется student_id.', 'errors' => ['student_id' => ['Требуется student_id.']], 'status' => 422, 'code' => 'validation_error'];
        }
        if (!Users::find()->where(['id' => $studentId])->exists()) {
            return ['success' => false, 'message' => 'Ученик не найден.', 'errors' => ['student_id' => ['Ученик не найден.']], 'status' => 422, 'code' => 'validation_error'];
        }
        $relationProvided = array_key_exists('relation', $data) && trim((string)$data['relation']) !== '';
        $relation = $relationProvided ? trim((string)$data['relation']) : null;
        if ($relationProvided && !in_array($relation, self::RELATIONS, true)) {
            return ['success' => false, 'message' => 'Некорректная степень родства.', 'errors' => ['relation' => ['Недопустимое значение.']], 'status' => 422, 'code' => 'validation_error'];
        }

        $link = ParentStudent::findOne(['parent_id' => $parentId, 'student_id' => $studentId]);
        if (!$link instanceof ParentStudent) {
            $link = new ParentStudent();
            $link->parent_id = $parentId;
            $link->student_id = $studentId;
            $link->relation = $relation ?? 'мама';
        } elseif ($relationProvided) {
            $link->relation = $relation;
        }
        if (!$link->save()) {
            return ['success' => false, 'message' => 'Не удалось сохранить связь родителя и ученика.', 'errors' => $link->getErrors(), 'status' => 422, 'code' => 'validation_error'];
        }

        (new AuditService())->record('parent.link', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$parentId,
            'summary' => 'Родитель ' . $parent->getFullName() . ' привязан к ученику #' . $studentId,
            'metadata' => ['parent_id' => $parentId, 'student_id' => $studentId, 'relation' => $link->relation],
        ]);

        $children = $this->childrenForParent($parentId);

        return [
            'success' => true,
            'link' => [
                'id' => (int)$link->id,
                'parent_id' => (int)$link->parent_id,
                'student_id' => (int)$link->student_id,
                'relation' => $link->relation,
            ],
            'children' => $children,
        ];
    }

    public function unlinkStudent(Admins $actor, int $parentId, int $studentId): array
    {
        if (!$actor->isAdmin()) {
            return $this->fail('Доступ запрещён.', 403, 'forbidden');
        }
        $parent = Parents::findOne($parentId);
        if (!$parent instanceof Parents) {
            return $this->fail('Родитель не найден.', 404, 'not_found');
        }
        $link = ParentStudent::findOne(['parent_id' => $parentId, 'student_id' => $studentId]);
        if (!$link instanceof ParentStudent) {
            return $this->fail('Связь родителя с учеником не найдена.', 404, 'not_found');
        }

        $linkId = (int)$link->id;
        if ($link->delete() === false) {
            return $this->fail('Не удалось удалить связь.');
        }

        (new AuditService())->record('parent.unlink', 'success', [
            'actor_type' => PrincipalResolver::ACTOR_STAFF,
            'actor_id' => $actor->id,
            'subject_type' => 'parent',
            'subject_id' => (string)$parentId,
            'summary' => 'Родитель ' . $parent->getFullName() . ' отвязан от ученика #' . $studentId,
            'metadata' => ['parent_id' => $parentId, 'student_id' => $studentId, 'link_id' => $linkId],
        ]);

        return ['success' => true, 'message' => 'Связь с учеником удалена.'];
    }

    private function serializeParent(Parents $parent): array
    {
        $children = $this->childrenForParent((int)$parent->id);

        return [
            'id' => (int)$parent->id,
            'first_name' => $parent->first_name,
            'last_name' => $parent->last_name,
            'full_name' => $parent->getFullName(),
            'email' => $parent->email,
            'phone' => $parent->phone,
            'status' => $parent->status,
            'avatar' => AvatarService::getThumbnailPath($parent->avatar, 150),
            'child_name_hint' => $parent->child_name_hint,
            'must_change' => (int)($parent->must_change ?? 0),
            'created_at' => $parent->created_at,
            'updated_at' => $parent->updated_at,
            'children' => $children,
            'children_count' => count($children),
        ];
    }

    private function childrenForParent(int $parentId): array
    {
        $links = ParentStudent::find()
            ->where(['parent_id' => $parentId])
            ->with('student')
            ->orderBy(['id' => SORT_ASC])
            ->all();
        $children = [];
        foreach ($links as $link) {
            $student = $link->student;
            if (!$student instanceof Users) {
                continue;
            }
            $children[] = [
                'id' => (int)$student->id,
                'student_id' => (int)$student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => trim((string)$student->first_name . ' ' . (string)$student->last_name),
                'email' => $student->email,
                'relation' => $link->relation,
            ];
        }

        return $children;
    }

    private function serializeParentInvites(int $parentId): array
    {
        $invites = ParentInvites::find()
            ->where(['used_by' => $parentId])
            ->with(['student'])
            ->orderBy(['id' => SORT_DESC])
            ->all();
        $now = time();
        $result = [];
        foreach ($invites as $invite) {
            $status = $this->inviteStatus($invite, $now);
            $student = $invite->student;
            $result[] = [
                'id' => (int)$invite->id,
                'student_id' => (int)$invite->student_id,
                'student_name' => $student ? trim((string)$student->first_name . ' ' . (string)$student->last_name) : null,
                'status' => $status,
                'created_at' => $invite->created_at,
                'expires_at' => $invite->expires_at,
                'used_at' => $invite->used_at,
                'revoked_at' => $invite->revoked_at,
            ];
        }

        return $result;
    }

    private function inviteStatus(ParentInvites $invite, int $now): string
    {
        if ($invite->used_by !== null || $invite->used_at !== null || $invite->consumed_at !== null) {
            return 'used';
        }
        if ($invite->revoked_at !== null) {
            return 'revoked';
        }
        if (strtotime((string)$invite->expires_at) > 0 && strtotime((string)$invite->expires_at) < $now) {
            return 'expired';
        }

        return 'active';
    }

    private function isEmailUnique(string $email, string $exceptType, int $exceptId): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        foreach ([Admins::class, Users::class, Parents::class] as $class) {
            $query = $class::find()->where(['like', 'email', $email]);
            $type = match ($class) {
                Admins::class => 'staff',
                Users::class => 'student',
                default => 'parent',
            };
            if ($type === $exceptType && $exceptId > 0) {
                $query->andWhere(['!=', 'id', $exceptId]);
            }
            foreach ($query->all() as $model) {
                if (mb_strtolower(trim((string)$model->email), 'UTF-8') === $email) {
                    return false;
                }
            }
        }

        return true;
    }

    private function fail(string $message, int $status = 422, string $code = 'validation_error'): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status, 'code' => $code];
    }
}
