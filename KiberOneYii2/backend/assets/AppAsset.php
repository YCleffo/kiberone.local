<?php

namespace backend\assets;

use yii\web\AssetBundle;

/**
 * Main backend application asset bundle.
 */
class AppAsset extends AssetBundle
{
    /** @var string */
    public $basePath = '@webroot';
    /** @var string */
    public $baseUrl = '@web';
    /** @var string[] */
    public $css = [
        // Базовые css регистрируются в layouts/home.php с ?v=filemtime:
        // AppAsset отдаёт их без версии, и браузер years держал старый кеш.
    ];
    /** @var string[] */
    public $depends = [
        'yii\web\JqueryAsset',
    ];
}
