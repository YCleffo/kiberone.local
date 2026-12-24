<?php

namespace backend\services\media;

use DomainException;
use Yii;
use yii\web\UploadedFile;

final class MediaStorageService
{
    public const MAX_CHAT_FILE_SIZE = 524288000;
    public const MAX_CHAT_ICON_SIZE = 5242880;

    private const MAX_CHAT_ICON_PIXELS = 16777216;

    private const CHAT_MIME_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/x-msvideo' => 'avi',
        'video/x-flv' => 'flv',
        'video/mpeg' => 'mpeg',
        'video/webm' => 'webm',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/ogg' => 'ogg',
        'audio/webm' => 'webm',
        'audio/wav' => 'wav',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'application/zip' => 'zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    private const CHAT_ICON_MIME_EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * @return array{storage_path:string, original_name:string, mime:string, size:int, extension:string, checksum_sha256:string}
     */
    public function storeChatFile(UploadedFile $file): array
    {
        return $this->storePrivateFile($file, 'private-media/chat/' . date('Y/m'), self::MAX_CHAT_FILE_SIZE);
    }

    /**
     * @return array{storage_path:string, original_name:string, mime:string, size:int, extension:string, checksum_sha256:string}
     */
    public function storeHomeworkFile(UploadedFile $file): array
    {
        return $this->storePrivateFile($file, 'private-media/homework/' . date('Y/m'), self::MAX_CHAT_FILE_SIZE);
    }

    /**
     * @return array{storage_path:string, original_name:string, mime:string, size:int, extension:string, checksum_sha256:string}
     */
    public function storeHomeworkSubmissionFile(UploadedFile $file): array
    {
        return $this->storePrivateFile($file, 'private-media/homework-submissions/' . date('Y/m'), self::MAX_CHAT_FILE_SIZE);
    }

    /**
     * @return array{storage_path:string, original_name:string, mime:string, size:int, extension:string, checksum_sha256:string}
     */
    private function storePrivateFile(UploadedFile $file, string $relativeDir, int $maxSize): array
    {
        if ((int)$file->size <= 0 || (int)$file->size > $maxSize) {
            throw new DomainException('Недопустимый размер файла.');
        }

        $mime = $this->normalizeChatMime($this->detectMime($file), (string)$file->name);
        if (!isset(self::CHAT_MIME_EXTENSIONS[$mime])) {
            throw new DomainException('Недопустимый тип файла.');
        }

        $extension = self::CHAT_MIME_EXTENSIONS[$mime];
        $absoluteDir = $this->ensurePrivateDirectory($relativeDir);

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativePath = $relativeDir . '/' . $filename;
        $absolutePath = $absoluteDir . DIRECTORY_SEPARATOR . $filename;

        if (!$file->saveAs($absolutePath)) {
            throw new DomainException('Не удалось сохранить файл.');
        }
        @chmod($absolutePath, 0640);
        $checksum = hash_file('sha256', $absolutePath);
        if (!is_string($checksum)) {
            throw new DomainException('Не удалось вычислить контрольную сумму файла.');
        }

        return [
            'storage_path' => $relativePath,
            'original_name' => $this->safeOriginalName((string)$file->name),
            'mime' => $mime,
            'size' => (int)$file->size,
            'extension' => $extension,
            'checksum_sha256' => $checksum,
        ];
    }

    /**
     * @return array{storage_path:string, original_name:string, mime:string, size:int, extension:string, checksum_sha256:string}
     */
    public function storeChatIcon(UploadedFile $file): array
    {
        if ((int)$file->size <= 0 || (int)$file->size > self::MAX_CHAT_ICON_SIZE) {
            throw new DomainException('Недопустимый размер иконки.');
        }

        $mime = $this->detectMime($file);
        if (!isset(self::CHAT_ICON_MIME_EXTENSIONS[$mime])) {
            throw new DomainException('Недопустимый тип иконки.');
        }

        $imageInfo = @getimagesize((string)$file->tempName);
        if ($imageInfo === false || empty($imageInfo[0]) || empty($imageInfo[1])) {
            throw new DomainException('Некорректное изображение иконки.');
        }

        $width = (int)$imageInfo[0];
        $height = (int)$imageInfo[1];
        if (($width * $height) > self::MAX_CHAT_ICON_PIXELS) {
            throw new DomainException('Недопустимые размеры иконки.');
        }

        if (!function_exists('imagecreatefromstring')) {
            throw new DomainException('Проверка изображения недоступна.');
        }

        $sourceBytes = file_get_contents((string)$file->tempName);
        if ($sourceBytes === false) {
            throw new DomainException('Загруженная иконка недоступна.');
        }

        $image = @imagecreatefromstring($sourceBytes);
        if ($image === false) {
            throw new DomainException('Не удалось декодировать изображение иконки.');
        }

        $extension = self::CHAT_ICON_MIME_EXTENSIONS[$mime];
        $relativeDir = 'private-media/chat-icons/' . date('Y/m');
        $absoluteDir = $this->ensurePrivateDirectory($relativeDir);
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativePath = $relativeDir . '/' . $filename;
        $absolutePath = $absoluteDir . DIRECTORY_SEPARATOR . $filename;

        $saved = $this->saveImage($image, $absolutePath, $mime);
        if (!$saved) {
            throw new DomainException('Не удалось сохранить иконку.');
        }
        @chmod($absolutePath, 0640);
        $checksum = hash_file('sha256', $absolutePath);
        if (!is_string($checksum)) {
            throw new DomainException('Не удалось вычислить контрольную сумму иконки.');
        }

        return [
            'storage_path' => $relativePath,
            'original_name' => $this->safeOriginalName((string)$file->name),
            'mime' => $mime,
            'size' => filesize($absolutePath) ?: (int)$file->size,
            'extension' => $extension,
            'checksum_sha256' => $checksum,
        ];
    }

    public function absolutePath(string $storagePath): ?string
    {
        $normalized = str_replace('\\', '/', trim($storagePath));
        if ($normalized === '' || strpos($normalized, '..') !== false) {
            return null;
        }

        if (strpos($normalized, 'private-media/') === 0) {
            return Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        }

        if (strpos($normalized, 'uploads/chat/') === 0) {
            // Легаси-путь держим вне webroot: статическая раздача без авторизации недопустима.
            return Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . 'private-media' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        }

        return null;
    }

    public function deleteStoredPath(string $storagePath): void
    {
        $absolutePath = $this->absolutePath($storagePath);
        if ($absolutePath !== null && is_file($absolutePath)) {
            @unlink($absolutePath);
        }
    }


    private function normalizeChatMime(string $mime, string $originalName): string
    {
        if ($mime !== 'application/octet-stream') {
            return $mime;
        }

        $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        $byExtension = [
            'mp4' => 'video/mp4',
            'm4v' => 'video/mp4',
            'mov' => 'video/quicktime',
            'avi' => 'video/x-msvideo',
            'flv' => 'video/x-flv',
            'mpeg' => 'video/mpeg',
            'mpg' => 'video/mpeg',
            'webm' => 'video/webm',
            'mp3' => 'audio/mpeg',
            'm4a' => 'audio/mp4',
            'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'zip' => 'application/zip',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ];

        return $byExtension[$extension] ?? $mime;
    }

    private function detectMime(UploadedFile $file): string
    {
        if (!is_file((string)$file->tempName)) {
            throw new DomainException('Загруженный файл недоступен.');
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new DomainException('Проверка MIME недоступна.');
        }

        $mime = finfo_file($finfo, (string)$file->tempName);
        if (!is_string($mime) || $mime === '') {
            throw new DomainException('Не удалось определить тип файла.');
        }

        return strtolower($mime);
    }

    private function ensurePrivateDirectory(string $relativeDir): string
    {
        $absoluteDir = Yii::getAlias('@runtime') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0750, true) && !is_dir($absoluteDir)) {
            throw new DomainException('Хранилище недоступно.');
        }
        @chmod($absoluteDir, 0750);

        return $absoluteDir;
    }

    /**
     * @param \GdImage|resource $image
     * @param string $absolutePath
     * @param string $mime
     * @return bool
     */
    private function saveImage(mixed $image, string $absolutePath, string $mime): bool
    {
        if (in_array($mime, ['image/png', 'image/webp'], true)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        if ($mime === 'image/png') {
            return imagepng($image, $absolutePath, 6);
        }

        if ($mime === 'image/jpeg') {
            return imagejpeg($image, $absolutePath, 88);
        }

        if ($mime === 'image/webp' && function_exists('imagewebp')) {
            return imagewebp($image, $absolutePath, 85);
        }

        return false;
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[[:cntrl:]]+/', '', $name);
        $name = trim((string)$name);

        if ($name === '') {
            return 'file';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($name, 0, 255, 'UTF-8');
        }

        return substr($name, 0, 255);
    }
}
