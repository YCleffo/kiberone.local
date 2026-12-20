<?php

namespace backend\services\settings;

final class PreferenceCleanup
{
    private const RETIRED_KEYS = [
        'allow_audio_calls', 'allow_video_calls', 'allow_screen_share',
        'deviceViewMode', 'deviceGridDensity', 'deviceShowOffline', 'deviceShowRevoked', 'deviceAutoRefresh',
        'timeColumn', 'symbolColumn', 'speedColumn', 'accuracyColumn', 'wordColumn', 'trainerColumn',
        'bgType', 'bgVisRadius', 'bgVisBarLength', 'bgVisBarWidth', 'bgVisAudioCount',
        'bgVisColorType', 'bgVisCustomColor', 'bgVisAutoRotate', 'bgVisRotateSpeed',
        'bgVisParticles', 'bgVisParticleCount', 'bgVisParticleStyle', 'bgVisShowClock',
        'bgVisShowText', 'bgVisTextString', 'uiPadding', 'uiPaddingMode',
        'defaultLanding',
    ];

    public static function clean(array $payload, string $scope): array
    {
        if ($scope === SettingsService::SCOPE_WEBAPP
            && !array_key_exists('uiRadius', $payload)
            && is_numeric($payload['uiShapeScale'] ?? null)) {
            $scale = max(0, min(200, (float)$payload['uiShapeScale']));
            $payload['uiRadius'] = (int)round(12 * $scale / 100);
        }

        unset($payload['uiShapeScale']);
        foreach (self::RETIRED_KEYS as $key) {
            unset($payload[$key]);
        }

        return $payload;
    }
}
