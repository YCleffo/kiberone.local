<?php

namespace backend\components;

use yii\db\Connection;
use yii\db\Query;

final class LockedQuery
{
    /** Execute a read in the caller's transaction, locking selected MySQL rows. */
    public static function all(Query $query, Connection $db): array
    {
        $command = $query->createCommand($db);
        if ($db->driverName === 'mysql') {
            $command = $db->createCommand($command->getSql() . ' FOR UPDATE', $command->params);
        }
        return $command->queryAll();
    }
}
