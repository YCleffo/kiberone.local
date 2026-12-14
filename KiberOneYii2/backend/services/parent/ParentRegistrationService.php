<?php

namespace backend\services\parent;

use app\models\AdminNotifications;
use app\models\ParentInvites;
use app\models\Parents;
use app\models\ParentStudent;
use app\models\Users;
use Exception;
use Yii;

final class ParentRegistrationService
{
    private const DEFAULT_RELATION = 'опекун';

    public function findChild(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 3) {
            return [
                'success' => false,
                'message' => 'Поисковый запрос должен содержать минимум 3 символа.',
            ];
        }

        $words = explode(' ', $query);
        $dbQuery = Users::find()->with('currentGroup');

        foreach ($words as $word) {
            $word = trim($word);
            if ($word === '') {
                continue;
            }

            $dbQuery->andWhere([
                'OR',
                ['like', 'first_name', $word],
                ['like', 'last_name', $word],
            ]);
        }

        $students = $dbQuery->limit(3)->all();
        $results = array_map(static function (Users $student): array {
            return [
                'id' => (int) $student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'group' => $student->currentGroup ? $student->currentGroup->name : null,
            ];
        }, $students);

        return [
            'success' => true,
            'results' => $results,
        ];
    }

    public function register(array $data): array
    {
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $first_name = trim((string) ($data['first_name'] ?? ''));
        $last_name = trim((string) ($data['last_name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $inviteCode = trim((string) ($data['inviteCode'] ?? ''));
        $childNameHint = trim((string) ($data['childNameHint'] ?? ''));

        if ($email === '' || $password === '' || $first_name === '' || $last_name === '') {
            return [
                'success' => false,
                'message' => 'Требуются имя, фамилия, email и пароль.',
            ];
        }

        if (Parents::findOne(['email' => $email])) {
            return [
                'success' => false,
                'message' => 'Этот email уже зарегистрирован.',
            ];
        }

        $invite = null;
        if ($inviteCode !== '') {
            $invite = ParentInvites::findByPlainCode($inviteCode);
            if (!$invite) {
                return ['success' => false, 'message' => 'Некорректный код приглашения.'];
            }
            if ($invite->attempts_left !== null && $invite->attempts_left <= 0) {
                return ['success' => false, 'message' => 'Invite code has run out of attempts.'];
            }
            if ($invite->used_by || $invite->consumed_at) {
                return ['success' => false, 'message' => 'Код приглашения уже использован.'];
            }
            if ($invite->revoked_at) {
                return ['success' => false, 'message' => 'Invite code has been revoked.'];
            }
            if ($invite->isExpired()) {
                return ['success' => false, 'message' => 'Срок действия кода приглашения истёк.'];
            }

            if ($invite->attempts_left !== null) {
                $invite->attempts_left--;
                $invite->save(false);
            }
        }

        $transaction = Yii::$app->db->beginTransaction();
        try {
            $parent = new Parents();
            $parent->email = $email;
            $parent->first_name = $first_name;
            $parent->last_name = $last_name;
            $parent->phone = $phone;
            $parent->child_name_hint = $childNameHint;
            $parent->status = 'pending';
            $parent->setPassword($password);

            if (!$parent->save()) {
                $this->logRegistrationFailure('parent_save_failed', $parent->getErrors());
                throw new Exception('parent_save_failed');
            }

            if ($invite) {
                $link = new ParentStudent();
                $link->parent_id = $parent->id;
                $link->student_id = $invite->student_id;
                $link->relation = self::DEFAULT_RELATION;
                if (!$link->save()) {
                    $this->logRegistrationFailure('parent_student_link_failed', $link->getErrors());
                    throw new Exception('parent_student_link_failed');
                }

                $invite->markConsumed((int)$parent->id);
                $invite->save(false);
            }

            AdminNotifications::push(AdminNotifications::TYPE_PARENT_REGISTERED, [
                'parent_id' => $parent->id,
                'name' => $parent->first_name . ' ' . $parent->last_name,
                'email' => $parent->email,
                'phone' => $parent->phone,
                'hint' => $childNameHint,
                'has_code' => (bool) $invite,
            ]);

            $transaction->commit();

            return [
                'success' => true,
                'message' => 'Registration request has been accepted.',
                'parent_id' => (int) $parent->id,
            ];
        } catch (Exception $exception) {
            $transaction->rollBack();
            $this->logRegistrationFailure($exception->getMessage());

            return [
                'success' => false,
                'message' => 'Не удалось сохранить заявку на регистрацию.',
            ];
        }
    }

    private function logRegistrationFailure(string $event, array $errors = []): void
    {
        Yii::warning([
            'event' => $event,
            'request_id' => Yii::$app->request->headers->get('X-Request-Id'),
            'fields' => array_keys($errors),
        ], __METHOD__);
    }
}
