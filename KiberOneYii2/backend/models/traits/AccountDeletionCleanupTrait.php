<?php

namespace app\models\traits;

use backend\components\auth\PrincipalResolver;
use backend\services\auth\AccountDeletionCleanup;

/**
 * Keep account removal and cleanup of its private records in one transaction.
 *
 * The trait is used by yii\db\BaseActiveRecord subclasses, which provide:
 *
 * @method string tableName()
 * @method \yii\db\Connection getDb()
 */
trait AccountDeletionCleanupTrait
{
    public function delete()
    {
        $type = match (static::tableName()) {
            'admins' => PrincipalResolver::ACTOR_STAFF,
            'users' => PrincipalResolver::ACTOR_STUDENT,
            'parents' => PrincipalResolver::ACTOR_PARENT,
        };
        $id = (int)$this->getPrimaryKey();
        $db = static::getDb();
        return $db->transaction(function () use ($db, $type, $id) {
            $deleted = parent::delete();
            if ($deleted > 0) {
                (new AccountDeletionCleanup())->purge($db, $type, $id);
            }
            return $deleted;
        });
    }
}
