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
        $variant = [
            'path' => $variantPath,
            'mime' => 'video/mp4',
            'suffix' => '_' . $height . 'p.mp4',
            'quality' => (string)$height,
        ];
        if (is_file($variantPath) && @filesize($variantPath) > 0) {
            return $variant;
        }

        $ffmpeg = $this->findBinary('ffmpeg');
        if ($ffmpeg === null) {
            return null;
        }

        // A shared hosting worker may only start one conversion at a time.
        // Requests competing for the lock continue to receive the original video.
        $lock = @fopen($cacheDir . DIRECTORY_SEPARATOR . '.transcode.lock', 'c');
        if ($lock === false) {
            return null;
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return null;
            }
            clearstatcache(true, $variantPath);
            if (is_file($variantPath) && @filesize($variantPath) > 0) {
                return $variant;
            }
            return $this->convert($ffmpeg, $sourcePath, $variantPath, $height) ? $variant : null;
        } finally {
            fclose($lock);
        }
    }

    private function convert(string $ffmpeg, string $sourcePath, string $variantPath, int $height): bool
    {
        $tmpPath = $variantPath . '.tmp.mp4';
        @unlink($tmpPath);
        $command = implode(' ', [
            escapeshellarg($ffmpeg),
            '-hide_banner',
            '-loglevel error',
            '-nostdin',
            '-y',
            '-protocol_whitelist file,pipe',
            '-threads 2',
            '-i ' . escapeshellarg($sourcePath),
            '-filter_threads 1',
            '-vf ' . escapeshellarg('scale=-2:' . $height),
            '-c:v libx264',
            '-threads 2',
            '-preset veryfast',
            '-crf 28',
            '-movflags +faststart',
            '-c:a aac',
            '-b:a 128k',
            '-f mp4',
            escapeshellarg($tmpPath),
        ]);
        try {
            $exitCode = 1;
            $output = [];
            @exec($command . ' 2>&1', $output, $exitCode);
            if ($exitCode !== 0 || !is_file($tmpPath) || @filesize($tmpPath) <= 0) {
                return false;
            }
            if (!@rename($tmpPath, $variantPath)) {
                return false;
            }
            @chmod($variantPath, 0640);
            return true;
        } finally {
            @unlink($tmpPath);
        }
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
