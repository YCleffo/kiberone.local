<?php
require_once __DIR__ . '/env.php';
require_once __DIR__ . '/runtime-helpers.php';

kiberone_env_bootstrap();

Yii::setAlias('@common', dirname(__DIR__));
Yii::setAlias('@frontend', dirname(dirname(__DIR__)) . '/frontend');
Yii::setAlias('@backend', dirname(dirname(__DIR__)) . '/backend');
Yii::setAlias('@console', dirname(dirname(__DIR__)) . '/console');

foreach (glob(Yii::getAlias('@backend/models') . '/*.php') ?: [] as $modelFile) {
    Yii::$classMap['app\\models\\' . basename($modelFile, '.php')] = $modelFile;
}
foreach (glob(Yii::getAlias('@backend/models/traits') . '/*.php') ?: [] as $modelFile) {
    Yii::$classMap['app\\models\\traits\\' . basename($modelFile, '.php')] = $modelFile;
}
foreach (glob(Yii::getAlias('@backend/models/query') . '/*.php') ?: [] as $modelFile) {
    Yii::$classMap['app\\models\\query\\' . basename($modelFile, '.php')] = $modelFile;
}
