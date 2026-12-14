<?php

namespace backend\services\media;

use Yii;

final class VideoQualityVariantService
{
    /**
     * @param string $sourcePath
     * @param string $mime
     * @param string $storageKey
     * @param int|string|null $quality
     * @return array{path:string,mime:string,suffix:string,quality:string}|null
     */
    public function resolve(string $sourcePath, string $mime, string $storageKey, $quality): ?array
    {
        $height = $this->normalizeQuality($quality);
        if ($height === null || !$this->isSupportedVideo($sourcePath, $mime)) {
            return null;
        }

        $ffmpeg = $this->findBinary('ffmpeg');
        if ($ffmpeg === null) {
            return null;
        }

        $cacheDir = Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . 'video-quality-cache';
        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0775, true) && !is_dir($cacheDir)) {
            return null;
        }

        $cacheKey = hash('sha256', implode('|', [
            $storageKey,
            $sourcePath,
            (string)@filesize($sourcePath),
            (string)@filemtime($sourcePath),
            (string)$height,
        ]));
        $variantPath = $cacheDir . DIRECTORY_SEPARATOR . $cacheKey . '_' . $height . 'p.mp4';
        if (is_file($variantPath) && @filesize($variantPath) > 0) {
            return [
                'path' => $variantPath,
                'mime' => 'video/mp4',
                'suffix' => '_' . $height . 'p.mp4',
                'quality' => (string)$height,
            ];
        }

        $tmpPath = $variantPath . '.tmp';
        @unlink($tmpPath);

        $filter = 'scale=-2:' . $height;
        $command = implode(' ', [
            escapeshellarg($ffmpeg),
            '-hide_banner',
            '-loglevel error',
            '-y',
            '-i ' . escapeshellarg($sourcePath),
            '-vf ' . escapeshellarg($filter),
            '-c:v libx264',
            '-preset veryfast',
            '-crf 28',
            '-movflags +faststart',
            '-c:a aac',
            '-b:a 128k',
            escapeshellarg($tmpPath),
        ]);

        $exitCode = 1;
        $output = [];
        @exec($command . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0 || !is_file($tmpPath) || @filesize($tmpPath) <= 0) {
            @unlink($tmpPath);
            return null;
        }

        @rename($tmpPath, $variantPath);
        @chmod($variantPath, 0640);
        if (!is_file($variantPath) || @filesize($variantPath) <= 0) {
            @unlink($variantPath);
            return null;
        }

        return [
            'path' => $variantPath,
            'mime' => 'video/mp4',
            'suffix' => '_' . $height . 'p.mp4',
            'quality' => (string)$height,
        ];
    }

    /**
     * @param int|string|null $quality
     * @return int|null
     */
    private function normalizeQuality($quality): ?int
    {
        $raw = strtolower(trim((string)$quality));
        if ($raw === '' || $raw === 'auto' || $raw === 'full' || $raw === 'source' || $raw === 'original') {
            return null;
        }

        if (preg_match('/^(360|480|720|1080)p?$/', $raw, $match) !== 1) {
            return null;
        }

        return (int)$match[1];
    }

    private function isSupportedVideo(string $sourcePath, string $mime): bool
    {
        if (!is_file($sourcePath)) {
            return false;
        }

        $normalizedMime = strtolower(trim($mime));
        if ($normalizedMime !== '' && strpos($normalizedMime, 'video/') === 0) {
            return true;
        }

        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        return in_array($extension, ['mp4', 'm4v', 'mov', 'webm'], true);
    }

    private function findBinary(string $name): ?string
    {
        $envName = strtoupper($name) . '_PATH';
        $envValue = trim((string)getenv($envName));
        if ($envValue !== '' && is_file($envValue)) {
            return $envValue;
        }

        $whereCommand = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN'
            ? 'where ' . escapeshellarg($name)
            : 'command -v ' . escapeshellarg($name);
        $result = [];
        $exitCode = 1;
        @exec($whereCommand . (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? ' 2>NUL' : ' 2>/dev/null'), $result, $exitCode);
        if ($exitCode !== 0 || empty($result)) {
            return null;
        }

        $path = trim((string)$result[0]);
        return $path !== '' ? $path : null;
    }
}