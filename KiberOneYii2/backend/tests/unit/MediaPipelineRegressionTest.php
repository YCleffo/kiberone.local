<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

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

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
