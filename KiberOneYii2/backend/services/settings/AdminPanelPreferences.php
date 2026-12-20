<?php

namespace backend\services\settings;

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
    ];

    private const OPTIONS = [
        'theme' => ['light', 'dark', 'darkPurple'],
        'tableDensity' => ['compact', 'default'],
        'layoutContainer' => ['fixed', 'fluid'],
    ];

    public static function resolve(array $payload, array $fallback = self::DEFAULTS): array
    {
        $settings = array_replace(self::DEFAULTS, array_intersect_key($fallback, self::DEFAULTS));
        foreach (array_intersect_key($payload, self::DEFAULTS) as $key => $value) {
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
