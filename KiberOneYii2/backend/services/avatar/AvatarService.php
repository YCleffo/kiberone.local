<?php

namespace backend\services\avatar;

use Yii;
use yii\web\UploadedFile;
use yii\web\BadRequestHttpException;

final class AvatarService
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
    ];

    private const MAX_SIZE = 5 * 1024 * 1024; // 5MB
    private const MIN_DIMENSION = 40;
    private const MAX_DIMENSION = 8000;

    /**
     * Handles safe avatar uploading and updating for a given ActiveRecord model.
     * 
     * @param \yii\db\ActiveRecord $model The user/admin/parent model
     * @param UploadedFile|null $file The uploaded file
     * @param string $attribute The attribute where relative path is stored (e.g. 'avatar')
     * @param callable|null $afterSave Related database changes to commit with the model save.
     * @return bool
     * @throws BadRequestHttpException
     */
    public function handleUpload($model, ?UploadedFile $file, string $attribute = 'avatar', ?callable $afterSave = null): bool
    {
        if (!$file) {
            if ($afterSave === null) {
                return $model->save();
            }
            return $model->getDb()->transaction(static function () use ($model, $afterSave): bool {
                if (!$model->save()) {
                    return false;
                }
                $afterSave();
                return true;
            });
        }

        // 1. Validate size
        if ($file->size > self::MAX_SIZE) {
            throw new BadRequestHttpException('Файл слишком большой. Максимальный размер 5 МБ.');
        }

        // 2. Validate MIME type by content
        $tempPath = $file->tempName;
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($tempPath);

        if (!array_key_exists($mimeType, self::ALLOWED_MIME_TYPES)) {
            throw new BadRequestHttpException('Недопустимый тип файла. Разрешены только JPG, PNG, GIF, WEBP.');
        }

        $extension = self::ALLOWED_MIME_TYPES[$mimeType];

        // 3. Decode image and check dimensions / corruption
        $image = @imagecreatefromstring(file_get_contents($tempPath));
        if ($image === false) {
            throw new BadRequestHttpException('Изображение повреждено или не может быть прочитано.');
        }

        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < self::MIN_DIMENSION || $height < self::MIN_DIMENSION) {
            throw new BadRequestHttpException('Изображение слишком маленькое. Минимальное разрешение ' . self::MIN_DIMENSION . 'x' . self::MIN_DIMENSION . ' px.');
        }

        if ($width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            throw new BadRequestHttpException('Изображение слишком большое. Максимальное разрешение ' . self::MAX_DIMENSION . 'x' . self::MAX_DIMENSION . ' px.');
        }

        // 4. Crop and resize to square safely
        $side = min($width, $height);
        $xOffset = ($width - $side) / 2;
        $yOffset = ($height - $side) / 2;

        // Create 2000x2000 main image (or smaller if original is smaller)
        $mainSide = min($side, 2000);
        $mainImage = imagecreatetruecolor($mainSide, $mainSide);
        if ($extension === 'png' || $extension === 'webp') {
            imagealphablending($mainImage, false);
            imagesavealpha($mainImage, true);
        }
        imagecopyresampled($mainImage, $image, 0, 0, $xOffset, $yOffset, $mainSide, $mainSide, $side, $side);

        // Create 150x150 thumbnail
        $thumb150 = imagecreatetruecolor(150, 150);
        if ($extension === 'png' || $extension === 'webp') {
            imagealphablending($thumb150, false);
            imagesavealpha($thumb150, true);
        }
        imagecopyresampled($thumb150, $image, 0, 0, $xOffset, $yOffset, 150, 150, $side, $side);

        // Create 40x40 thumbnail
        $thumb40 = imagecreatetruecolor(40, 40);
        if ($extension === 'png' || $extension === 'webp') {
            imagealphablending($thumb40, false);
            imagesavealpha($thumb40, true);
        }
        imagecopyresampled($thumb40, $image, 0, 0, $xOffset, $yOffset, 40, 40, $side, $side);

        // We can free original image resource now

        // 5. Generate safe filenames and paths
        $storageRoot = Yii::getAlias('@webroot/uploads/avatars');
        if (!is_dir($storageRoot)) {
            if (!@mkdir($storageRoot, 0755, true) && !is_dir($storageRoot)) {
                throw new \yii\web\ServerErrorHttpException('Не удалось создать директорию для загрузки.');
            }
        }

        $baseName = Yii::$app->security->generateRandomString(32);
        $fileName = $baseName . '.' . $extension;
        $fileName150 = $baseName . '_150.' . $extension;
        $fileName40 = $baseName . '_40.' . $extension;

        $destPath = $storageRoot . DIRECTORY_SEPARATOR . $fileName;
        $destPath150 = $storageRoot . DIRECTORY_SEPARATOR . $fileName150;
        $destPath40 = $storageRoot . DIRECTORY_SEPARATOR . $fileName40;

        // Ensure no path traversal
        $realStorageRoot = realpath($storageRoot);
        $realDestPath = realpath(dirname($destPath));
        if ($realStorageRoot === false || $realDestPath === false || strpos($realDestPath, $realStorageRoot) !== 0) {
            throw new BadRequestHttpException('Ошибка безопасности при сохранении файла.');
        }

        // 6. Write files atomically
        $okMain = $this->saveImage($mainImage, $extension, $destPath);
        $ok150 = $this->saveImage($thumb150, $extension, $destPath150);
        $ok40 = $this->saveImage($thumb40, $extension, $destPath40);

        // Free remaining GD resources

        if (!$okMain || !$ok150 || !$ok40) {
            @unlink($destPath);
            @unlink($destPath150);
            @unlink($destPath40);
            throw new \yii\web\ServerErrorHttpException('Не удалось сохранить файлы изображений.');
        }

        // Keep old avatar path to delete after successful save/commit
        $oldAvatarPath = $model->getAttribute($attribute);

        // Set the new path
        $relativeNewPath = 'uploads/avatars/' . $fileName;
        $model->setAttribute($attribute, $relativeNewPath);

        // Save model using transaction
        $transaction = $model->getDb()->beginTransaction();
        try {
            if ($model->save()) {
                if ($afterSave !== null) {
                    $afterSave();
                }
                $transaction->commit();
                
                // Only after successful commit delete old file and thumbnails
                $this->deleteOldAvatarFiles($oldAvatarPath);
                return true;
            } else {
                $transaction->rollBack();
                @unlink($destPath);
                @unlink($destPath150);
                @unlink($destPath40);
                return false;
            }
        } catch (\Throwable $e) {
            $transaction->rollBack();
            @unlink($destPath);
            @unlink($destPath150);
            @unlink($destPath40);
            throw $e;
        }
    }

    /**
     * Writes GD image resource to file.
     *
     * @param resource|\GdImage $image
     * @param string $extension
     * @param string $filePath
     * @return bool
     */
    private function saveImage($image, string $extension, string $filePath): bool
    {
        $tempOutFile = tempnam(sys_get_temp_dir(), 'avt');
        if ($tempOutFile === false) {
            return false;
        }

        if ($extension === 'jpg') {
            imagejpeg($image, $tempOutFile, 85);
        } elseif ($extension === 'png') {
            imagepng($image, $tempOutFile, 8);
        } elseif ($extension === 'gif') {
            imagegif($image, $tempOutFile);
        } elseif ($extension === 'webp') {
            imagewebp($image, $tempOutFile, 85);
        }

        $ok = @copy($tempOutFile, $filePath);
        @unlink($tempOutFile);
        return $ok;
    }

    /**
     * Deletes old avatar file along with its thumbnails.
     */
    private function deleteOldAvatarFiles(?string $oldAvatarPath): void
    {
        if (empty($oldAvatarPath)) {
            return;
        }

        $oldFullPath = Yii::getAlias('@webroot/') . ltrim($oldAvatarPath, '/');
        $realOldFullPath = realpath($oldFullPath);
        $webrootPath = realpath(Yii::getAlias('@webroot'));

        if ($realOldFullPath !== false && $webrootPath !== false && strpos($realOldFullPath, $webrootPath) === 0) {
            if (file_exists($realOldFullPath) && is_file($realOldFullPath)) {
                @unlink($realOldFullPath);
                
                $dotPos = strrpos($realOldFullPath, '.');
                if ($dotPos !== false) {
                    $thumb150 = substr($realOldFullPath, 0, $dotPos) . '_150' . substr($realOldFullPath, $dotPos);
                    if (file_exists($thumb150) && is_file($thumb150)) {
                        @unlink($thumb150);
                    }
                    $thumb40 = substr($realOldFullPath, 0, $dotPos) . '_40' . substr($realOldFullPath, $dotPos);
                    if (file_exists($thumb40) && is_file($thumb40)) {
                        @unlink($thumb40);
                    }
                }
            }
        }
    }

    /**
     * Helper to get safe absolute URL from relative path.
     */
    public static function getSafeUrl(?string $path, ?int $thumbSize = null): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (strpos($path, 'http') === 0) {
            return $path;
        }

        if ($thumbSize !== null) {
            $dotPos = strrpos($path, '.');
            if ($dotPos !== false) {
                $thumbPath = substr($path, 0, $dotPos) . '_' . $thumbSize . substr($path, $dotPos);
                $fullPath = Yii::getAlias('@webroot/') . ltrim($thumbPath, '/');
                if (file_exists($fullPath)) {
                    return '/' . ltrim($thumbPath, '/');
                }
            }
        }

        $originalFullPath = Yii::getAlias('@webroot/') . ltrim($path, '/');
        if (!is_file($originalFullPath)) {
            return null;
        }

        return '/' . ltrim($path, '/');
    }

    /**
     * Helper to get relative thumbnail path if it exists on disk, otherwise returns the original relative path.
     */
    public static function getThumbnailPath(?string $path, int $size = 150): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (strpos($path, 'http') === 0) {
            return $path;
        }

        $dotPos = strrpos($path, '.');
        if ($dotPos !== false) {
            $thumbPath = substr($path, 0, $dotPos) . '_' . $size . substr($path, $dotPos);
            $fullPath = Yii::getAlias('@webroot/') . ltrim($thumbPath, '/');
            if (file_exists($fullPath)) {
                return $thumbPath;
            }
        }

        $originalFullPath = Yii::getAlias('@webroot/') . ltrim($path, '/');
        if (!is_file($originalFullPath)) {
            return null;
        }

        return $path;
    }

    /**
     * Helper to get absolute thumbnail URL.
     */
    public static function getThumbnailUrl(?string $path, int $size = 150): ?string
    {
        return self::getSafeUrl($path, $size);
    }

}
