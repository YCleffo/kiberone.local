<?php

namespace backend\components;

use app\models\Admins;
use Yii;
use yii\base\Component;
use yii\web\ForbiddenHttpException;

class AuthComponent extends Component
{
    /**
     * Get the logged-in admin model
     * @return \app\models\Admins|null
     */
    public static function getAdminUser(): ?Admins
    {
        if (Yii::$app->user->isGuest) {
            return null;
        }

        $identity = Yii::$app->user->identity;
        return $identity instanceof Admins ? $identity : null;
    }

    /**
     * @param string|null $role
     * @return string
     */
    private static function getEnglishRole(?string $role): string
    {
        $roleLower = mb_strtolower((string)$role, 'UTF-8');
        switch ($roleLower) {
            case 'администратор':
            case 'admin':
                return 'admin';
            case 'superadmin':
            case 'суперадмин':
                return 'superadmin';
            case 'тьютор':
            case 'tutor':
                return 'tutor';
            case 'ассистент':
            case 'assistant':
                return 'assistant';
            default:
                return $roleLower;
        }
    }

    /**
     * Check if the current user has the 'admin' role
     * @return bool
     */
    public static function isAdmin()
    {
        $user = self::getAdminUser();
        if ($user === null) {
            return false;
        }
        return $user->isAdmin();
    }

    /**
     * Check if the current user has the 'tutor' or 'admin' role
     * @return bool
     */
    public static function isTutor()
    {
        $user = self::getAdminUser();
        if ($user === null) {
            return false;
        }
        return in_array(self::getEnglishRole($user->role), ['admin', 'superadmin', 'tutor'], true);
    }

    /**
     * Check if the current user has the 'assistant', 'tutor', or 'admin' role
     * @return bool
     */
    public static function isAssistant()
    {
        $user = self::getAdminUser();
        if ($user === null) {
            return false;
        }
        return in_array(self::getEnglishRole($user->role), ['admin', 'superadmin', 'tutor', 'assistant'], true);
    }

    /**
     * Require the user to have the 'admin' role
     * @throws ForbiddenHttpException
     */
    public static function requireAdmin()
    {
        if (!self::isAdmin()) {
            throw new ForbiddenHttpException('Доступ разрешен только для Администраторов.');
        }
    }

    /**
     * Require the user to have the 'tutor' or 'admin' role
     * @throws ForbiddenHttpException
     */
    public static function requireTutor()
    {
        if (!self::isTutor()) {
            throw new ForbiddenHttpException('Доступ разрешен только для Администраторов или Тьюторов.');
        }
    }

    /**
     * Require the user to have the 'assistant', 'tutor', or 'admin' role
     * @throws ForbiddenHttpException
     */
    public static function requireAssistant()
    {
        if (!self::isAssistant()) {
            throw new ForbiddenHttpException('Доступ разрешен только для сотрудников.');
        }
    }

    /**
     * Require the user to have one of the specified roles
     * @param array $roles
     * @throws ForbiddenHttpException
     */
    public static function requireRoles($roles)
    {
        $user = self::getAdminUser();
        if ($user === null) {
            throw new ForbiddenHttpException('У вас нет прав для выполнения этого действия.');
        }
        $userEngRole = self::getEnglishRole($user->role);
        $engRoles = array_map(function($r) {
            return self::getEnglishRole($r);
        }, $roles);
        if ($userEngRole === 'superadmin') {
            return;
        }
        if (!in_array($userEngRole, $engRoles, true)) {
            throw new ForbiddenHttpException('У вас нет прав для выполнения этого действия.');
        }
    }
}
