<?php

namespace backend\components;

use backend\components\auth\Role;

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
        return in_array(Role::forStaff($user), ['admin', 'superadmin', 'tutor'], true);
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
        return in_array(Role::forStaff($user), ['admin', 'superadmin', 'tutor', 'assistant'], true);
    }

    /**
     * Require the user to have the 'admin' role
     * @throws ForbiddenHttpException
     * @return void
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
     * @return void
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
     * @return void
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
     * @return void
     */
    public static function requireRoles($roles)
    {
        $user = self::getAdminUser();
        if ($user === null) {
            throw new ForbiddenHttpException('У вас нет прав для выполнения этого действия.');
        }
        $userEngRole = Role::forStaff($user);
        $engRoles = array_map(function(?string $r): string {
            return Role::normalize($r);
        }, $roles);
        if ($userEngRole === 'superadmin') {
            return;
        }
        if (!in_array($userEngRole, $engRoles, true)) {
            throw new ForbiddenHttpException('У вас нет прав для выполнения этого действия.');
        }
    }
}
