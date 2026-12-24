<?php

namespace backend\services\settings;

use app\models\Admins;
use backend\components\auth\PrincipalResolver;
use Yii;

final class AdminPanelPreferences
{
    public const DEFAULTS = [
        'theme' => 'light',
        'sidebarCollapsed' => false,
        'hideLogo' => false,
        'hideProfile' => false,
        'enableAnimations' => true,
        'tableDensity' => 'default',
        'layoutContainer' => 'fluid',
        'pageSize' => 50,
        'uiRadius' => 12,
        'uiSpacing' => 100,
    ];

    private const OPTIONS = [
        'tableDensity' => ['compact', 'default'],
        'layoutContainer' => ['fixed', 'fluid'],
    ];

    public const PAGE_SIZES = [10, 20, 50, 100];

    public static function themes(): array
    {
        static $themes;
        return $themes ??= json_decode(file_get_contents(__DIR__ . '/../../config/admin-themes.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function current(): array
    {
        $identity = Yii::$app->user->identity;
        if (!$identity instanceof Admins) {
            return self::DEFAULTS;
        }

        return self::resolve((new SettingsService())->load(
            PrincipalResolver::ACTOR_STAFF,
            (int)$identity->id,
            SettingsService::SCOPE_ADMIN_PANEL
        ));
    }

    public static function themeStyles(): string
    {
        $styles = [];
        foreach (self::themes() as $id => $theme) {
            $selectors = ':root[data-theme="' . $id . '"], [data-preview-theme="' . $id . '"]';
            if ($id === self::DEFAULTS['theme']) {
                $selectors = ':root, ' . $selectors;
            }
            $declarations = [];
            foreach ($theme['tokens'] as $name => $value) {
                $declarations[] = $name . ': ' . $value;
            }
            $styles[] = $selectors . ' {' . implode('; ', $declarations) . ';}';
        }

        return implode("\n", $styles);
    }

    public static function resolve(array $payload, array $fallback = self::DEFAULTS): array
    {
        $settings = $fallback === self::DEFAULTS ? self::DEFAULTS : self::resolve($fallback);
        foreach (array_intersect_key($payload, self::DEFAULTS) as $key => $value) {
            if ($key === 'theme') {
                if (is_string($value) && isset(self::themes()[$value])) {
                    $settings[$key] = $value;
                }
                continue;
            }

            if (in_array($key, ['pageSize', 'uiRadius', 'uiSpacing'], true)) {
                $number = is_scalar($value) && !is_bool($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;
                if ($number !== false && match ($key) {
                    'pageSize' => in_array($number, self::PAGE_SIZES, true),
                    'uiRadius' => $number >= 0 && $number <= 24,
                    'uiSpacing' => $number >= 75 && $number <= 125,
                }) {
                    $settings[$key] = $number;
                }
                continue;
            }
            if (isset(self::OPTIONS[$key])) {
                if (in_array($value, self::OPTIONS[$key], true)) {
                    $settings[$key] = $value;
                }
                continue;
            }

            if (is_scalar($value)) {
                $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($normalized !== null) {
                    $settings[$key] = $normalized;
                }
            }
        }

        return $settings;
    }
}
