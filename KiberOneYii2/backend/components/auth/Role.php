<?php

namespace backend\components\auth;

use app\models\Admins;

final class Role
{
    public static function normalize(?string $role): string
    {
        $role = mb_strtolower(trim((string)$role), 'UTF-8');
        return match ($role) {
            'администратор', 'administrator' => 'admin',
            'суперадмин' => 'superadmin',
            'тьютор' => 'tutor',
            'помощник', 'ассистент' => 'assistant',
            'ученик' => 'student',
            'родитель' => 'parent',
            'сотрудник' => 'staff',
            'система' => 'system',
            default => $role,
        };
    }

    public static function forStaff(Admins $actor): string
    {
        return $actor->isSuperAdmin() ? 'superadmin' : self::normalize($actor->role);
    }
}
