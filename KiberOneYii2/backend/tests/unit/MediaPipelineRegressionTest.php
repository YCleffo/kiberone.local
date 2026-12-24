<?php

namespace backend\tests\unit;

use backend\services\media\VideoQualityVariantService;
use PHPUnit\Framework\TestCase;
use Yii;

final class MediaPipelineRegressionTest extends TestCase
{
    public function testChatMessageUploadsUseMediaAssets(): void
    {
        $uploadService = $this->repoFile('backend/services/chat/ChatAssetService.php');
        $messageService = $this->repoFile('backend/services/chat/MessageService.php');

        $this->assertStringContainsString('createChatMessageAsset', $uploadService);
        $this->assertStringContainsString('findAttachableForOwner', $messageService);
        $this->assertStringContainsString('attachToMessage', $messageService);
        $this->assertStringNotContainsString("assertLegacyWriteAllowed('message.media_url'", $messageService);
    }

    public function testChatIconUploadsUseCanonicalMediaAssets(): void
    {
        $uploadService = $this->repoFile('backend/services/chat/ChatAssetService.php');
        $assetService = $this->repoFile('backend/services/media/MediaAssetService.php');
        $chatService = $this->repoFile('backend/services/chat/ChatService.php');

        $this->assertStringContainsString('createChatIconAsset', $uploadService);
        $this->assertStringContainsString('createChatIconAsset', $assetService);
        $this->assertStringContainsString('storeChatIcon', $assetService);
        $this->assertStringContainsString('chat-asset-icon:', $chatService);
        $this->assertStringContainsString('resolveUploadedChatIconAsset', $chatService);
        $this->assertStringNotContainsString('Yii::$app->cache', $uploadService);
    }

    public function testHomeworkUploadsUseMediaAssetsAndJoinTables(): void
    {
        $homeworkService = $this->repoFile('backend/services/homework/HomeworkService.php');
        $assetService = $this->repoFile('backend/services/media/MediaAssetService.php');

        $this->assertStringContainsString('createHomeworkAsset', $homeworkService);
        $this->assertStringContainsString('createHomeworkSubmissionAsset', $homeworkService);
        $this->assertStringContainsString('attachToHomework', $homeworkService);
        $this->assertStringContainsString('attachToSubmission', $homeworkService);
        $this->assertStringContainsString('new HomeworkMediaAttachment()', $assetService);
        $this->assertStringContainsString('new HomeworkSubmissionAttachment()', $assetService);
        $this->assertStringNotContainsString('MediaCompatibilityGuard', $homeworkService);
        $this->assertStringNotContainsString("assertLegacyWriteAllowed('homeworks.attached_file'", $homeworkService);
        $this->assertStringNotContainsString("assertLegacyWriteAllowed('homework_submissions.attached_file'", $homeworkService);
    }

    public function testSerializersExposeAttachmentsWithoutStorageSecrets(): void
    {
        $messageSerializer = $this->repoFile('backend/serializers/MessageSerializer.php');
        $assetSerializer = $this->repoFile('backend/serializers/MediaAssetSerializer.php');

        $this->assertStringContainsString("'attachments' => \$attachments", $messageSerializer);
        $this->assertStringNotContainsString('LegacyChatMessageCipher', $messageSerializer);
        $this->assertStringContainsString("'text' => \$text", $messageSerializer);
        $this->assertStringContainsString("'url' => \$downloadUrl", $assetSerializer);
        $this->assertStringNotContainsString('storage_key', $assetSerializer);
        $this->assertStringNotContainsString('checksum_sha256', $assetSerializer);
    }

    public function testVideoQualityConversionCachesMp4AndFallsBackWhileBusy(): void
    {
        if (!function_exists('exec')) self::markTestSkipped('FFmpeg execution is unavailable.');
        $ffmpeg = trim((string)getenv('FFMPEG_PATH')) ?: 'ffmpeg';
        exec(escapeshellarg($ffmpeg) . ' -version 2>&1', $output, $status);
        if ($status !== 0) self::markTestSkipped('FFmpeg is unavailable.');

        $previousRuntime = Yii::getAlias('@runtime', false);
        $runtime = getenv('KIBERONE_TEST_RUNTIME_PATH') . DIRECTORY_SEPARATOR . 'video-variant-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($runtime, 0700));
        Yii::setAlias('@runtime', $runtime);
        try {
            $source = $runtime . DIRECTORY_SEPARATOR . 'sample.mp4';
            exec(escapeshellarg($ffmpeg) . ' -hide_banner -loglevel error -f lavfi -i color=black:s=16x16:d=0.1 -c:v libx264 -f mp4 ' . escapeshellarg($source) . ' 2>&1', $errors, $status);
            if ($status !== 0) self::markTestSkipped('FFmpeg does not support the test encoder.');

            $cache = $runtime . DIRECTORY_SEPARATOR . 'video-quality-cache';
            self::assertTrue(mkdir($cache, 0700));
            $lock = fopen($cache . DIRECTORY_SEPARATOR . '.transcode.lock', 'c');
            self::assertIsResource($lock);
            self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
            $service = new VideoQualityVariantService();
            try {
                self::assertNull($service->resolve($source, 'video/mp4', 'fixture', '360'));
            } finally {
                fclose($lock);
            }
            $variant = $service->resolve($source, 'video/mp4', 'fixture', '360');
            self::assertNotNull($variant);
            self::assertSame('360', $variant['quality']);
            self::assertSame('ftyp', substr(file_get_contents($variant['path'], false, null, 0, 8), 4));
            self::assertSame([], glob($cache . DIRECTORY_SEPARATOR . '*.tmp.mp4'));

            $lock = fopen($cache . DIRECTORY_SEPARATOR . '.transcode.lock', 'c');
            self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
            try {
                self::assertSame($variant, $service->resolve($source, 'video/mp4', 'fixture', '360'));
            } finally {
                fclose($lock);
            }
        } finally {
            Yii::setAlias('@runtime', $previousRuntime === false ? null : $previousRuntime);
        }
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
