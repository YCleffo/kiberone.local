<?php

namespace backend\assets;

use yii\web\AssetBundle;

/**
 * Main backend application asset bundle.
 */
class AppAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';
    public $css = [
        'css/fonts.css',
        'css/site.css',
        'css/myStyle.css',
        'assets/fancybox/fancybox.css',
    ];
    public $js = [
        'js/inputmask.min.js',
        'js/jquery.inputmask.min.js',
        'assets/fancybox/fancybox.umd.js',
    ];
    public $depends = [
        'yii\web\JqueryAsset',
        // 'yii\web\YiiAsset',
        // 'yii\bootstrap5\BootstrapAsset',
    ];
}
