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
        'css/fonts.css',
        'css/myStyle.css',
    ];
    /** @var string[] */
    public $depends = [
        'yii\web\JqueryAsset',
    ];
}
