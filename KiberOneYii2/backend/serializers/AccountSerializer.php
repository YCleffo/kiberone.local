<?php

namespace backend\serializers;

use backend\components\auth\Role;

use app\models\ParentStudent;
use app\models\Admins;
use backend\components\auth\PrincipalResolver;
use backend\services\auth\PasswordService;
use backend\services\settings\SettingsService;
use yii\db\ActiveRecord;

final class AccountSerializer
{
    /**
     * @param object $actor
     */
    public static function serialize(string $actorType, $actor, bool $suppressMustChangePassword = false): array
    {
        $mustChangePassword = !$suppressMustChangePassword
            && $actor instanceof ActiveRecord
            && $actor->hasAttribute('must_change')
            ? ((int)$actor->getAttribute('must_change') === 1)
            : false;
        $email = (string)($actor->email ?? '');
        $emailIsPlaceholder = PasswordService::isPlaceholderEmail($email);

        $account = [
            'actor_type' => $actorType,
            'id' => (int) $actor->id,
            'email' => $actor->email ?? null,
            'first_name' => $actor->first_name ?? null,
            'last_name' => $actor->last_name ?? null,
            'avatar' => $actor->avatar ?? null,
            'birthdate' => $actor instanceof ActiveRecord && $actor->hasAttribute('birthdate')
                ? $actor->getAttribute('birthdate')
                : null,
            'last_visit' => $actor instanceof ActiveRecord && $actor->hasAttribute('last_visit')
                ? $actor->getAttribute('last_visit')
                : null,
            'online' => $actor instanceof ActiveRecord && $actor->hasAttribute('last_visit')
                && \backend\services\chat\PresenceService::isOnline($actor->getAttribute('last_visit'), !$actor->hasAttribute('online') || (bool)$actor->getAttribute('online')),
            'mustChangePassword' => $mustChangePassword,
            'emailIsPlaceholder' => $emailIsPlaceholder,
            'needsEmailSetup' => $actorType === PrincipalResolver::ACTOR_STUDENT
                && $mustChangePassword
                && $emailIsPlaceholder,
        ];

        if ($actorType === PrincipalResolver::ACTOR_STAFF) {
            $isSuperAdmin = $actor instanceof Admins && $actor->isSuperAdmin();
            $account['role'] = $isSuperAdmin ? 'superadmin' : (Role::normalize($actor->role ?? null) ?: 'staff');
            $account['isSuperAdmin'] = $isSuperAdmin;
            $account['settings'] = (new SettingsService())->load(
                PrincipalResolver::ACTOR_STAFF,
                (int)$actor->id,
                SettingsService::SCOPE_WEBAPP
            );
        }

        if ($actorType === PrincipalResolver::ACTOR_STUDENT) {
            $account['role'] = 'student';
            $activeMembership = $actor instanceof \app\models\Users ? $actor->activeMembership : null;
            $account['group_id'] = $activeMembership ? (int)$activeMembership->group_id : null;
            $account['group'] = $activeMembership && $activeMembership->group ? [
                'id' => (int)$activeMembership->group->id,
                'name' => $activeMembership->group->name,
                'day' => $activeMembership->group->day,
                'time' => $activeMembership->group->time,
            ] : null;
            $account['settings'] = (new SettingsService())->load(
                PrincipalResolver::ACTOR_STUDENT,
                (int)$actor->id,
                SettingsService::SCOPE_WEBAPP
            );
        }

        if ($actorType === PrincipalResolver::ACTOR_PARENT) {
            $account['role'] = 'parent';
            $account['settings'] = (new SettingsService())->load(
                PrincipalResolver::ACTOR_PARENT,
                (int)$actor->id,
                SettingsService::SCOPE_WEBAPP
            );
            $status = strtolower(trim((string)($actor->status ?? 'pending')));
            $account['status'] = $actor->status ?? null;
            $account['children'] = in_array($status, ['approved', 'active'], true)
                ? self::serializeParentChildren((int) $actor->id)
                : [];
        }

        return $account;
    }

    private static function serializeParentChildren(int $parentId): array
    {
        $links = ParentStudent::find()
            ->where(['parent_id' => $parentId])
            ->with('student')
            ->all();

        $children = [];
        foreach ($links as $link) {
            if (!$link->student) {
                continue;
            }

            $activeMembership = $link->student->activeMembership;
            $children[] = [
                'id' => (int) $link->student->id,
                'first_name' => $link->student->first_name,
                'last_name' => $link->student->last_name,
                'email' => $link->student->email,
                'avatar' => $link->student->getAttribute('avatar'),
                'group_id' => $activeMembership ? (int)$activeMembership->group_id : null,
                'group' => $activeMembership && $activeMembership->group ? [
                    'id' => (int)$activeMembership->group->id,
                    'name' => $activeMembership->group->name,
                    'day' => $activeMembership->group->day,
                    'time' => $activeMembership->group->time,
                ] : null,
            ];
        }

        return $children;
    }
}
