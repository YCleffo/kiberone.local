<?php

/**
 * This class only exists here for IDE (PHPStorm/Netbeans/...) autocompletion.
 * This file is never included anywhere.
 * Adjust this file to match classes configured in your application config, to enable IDE autocompletion for custom components.
 * Example: A property phpdoc can be added in `__Application` class as `@property \vendor\package\Rollbar|__Rollbar $rollbar` and adding a class in this file
 * ```php
 * // @property of \vendor\package\Rollbar goes here
 * class __Rollbar {
 * }
 * ```
 */
class Yii extends \yii\BaseYii {
    /**
     * @var \yii\console\Application|__Application
     */
    public static $app;
}

/**
 * @property yii\rbac\DbManager $authManager
 * @property \yii\web\User $user
 * @property \yii\web\User $student
 * @property \yii\web\User $parentUser
 * @property \backend\components\auth\CurrentAuthContext $apiAuthContext
 * @property \backend\components\audit\RequestIdProvider $requestId
 */
class __Application extends \yii\web\Application {
}

/**
 * @property \app\models\Users|\app\models\Admins $identity
 */
class __WebUser {
}
