<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class ChatTypedPrincipalRegressionTest extends TestCase
{
    public function testChatServiceUsesCanonicalParticipantsForMembership(): void
    {
        $service = $this->repoFile('backend/services/chat/ChatService.php');

        $this->assertStringContainsString('ChatParticipantService', $service);
        $this->assertStringContainsString('upsertParticipant', $service);
        $this->assertStringContainsString('activeChatIdsForChatUserId', $service);
        $this->assertStringContainsString('activeChatUserIds', $service);
        $this->assertStringContainsString('existingDialogChatId', $service);
        $this->assertStringContainsString('sharedChatExists', $service);
        $this->assertStringNotContainsString('ChatParticipantCompatibility', $service);
        $this->assertStringNotContainsString('upsertParticipantWithLegacyMirror', $service);
        $this->assertStringNotContainsString('createLegacyChatUser', $service);
        $this->assertStringNotContainsString('ChatUser::find', $service);
        $this->assertStringNotContainsString('ChatUser::tableName', $service);
        $this->assertStringNotContainsString('new ChatUser', $service);
    }

    public function testLegacyParticipantBridgeWasRemoved(): void
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'backend/services/chat/ChatParticipantCompatibility.php';

        $this->assertFileDoesNotExist($file);
    }

    public function testPresenceAndCleanupUseCanonicalParticipants(): void
    {
        $presence = $this->repoFile('backend/services/chat/PresenceService.php');
        $cleanup = $this->repoFile('backend/services/chat/ChatCleanupService.php');

        $this->assertStringContainsString('ChatParticipantService', $presence);
        $this->assertStringContainsString('ChatParticipantService', $cleanup);
        $this->assertStringContainsString('sharedChatExists', $presence);
        $this->assertStringContainsString('deleteParticipantsForChat', $cleanup);
        $this->assertStringNotContainsString('ChatParticipantCompatibility', $presence);
        $this->assertStringNotContainsString('ChatParticipantCompatibility', $cleanup);
        $this->assertStringNotContainsString('ChatUser::tableName', $presence);
        $this->assertStringNotContainsString('ChatUser::find', $cleanup);
        $this->assertStringNotContainsString('ChatUser::deleteAll', $cleanup);
    }



    public function testMessagePathsWriteTypedPrincipalFields(): void
    {
        $messageService = $this->repoFile('backend/services/chat/MessageService.php');
        $chatService = $this->repoFile('backend/services/chat/ChatService.php');
        $policy = $this->repoFile('backend/policies/MessageAccessPolicy.php');

        $this->assertStringContainsString('$message->sender_type', $messageService);
        $this->assertStringContainsString('$message->sender_principal_id', $messageService);
        $this->assertStringContainsString('$status->reader_type', $messageService);
        $this->assertStringContainsString('$status->reader_principal_id', $messageService);
        $this->assertStringContainsString('m.sender_type = :actor_type', $chatService);
        $this->assertStringContainsString('ms.reader_type = :reader_type', $chatService);
        $this->assertStringContainsString('$message->sender_type', $policy);
    }

    public function testPrincipalFromLegacyChatUserIdStrictValidation(): void
    {
        $service = new \backend\services\chat\ChatParticipantService();

            $staffPrincipal = $service->principalFromLegacyChatUserId(1000000005);
            $this->assertSame('staff', $staffPrincipal['type']);
            $this->assertSame(5, $staffPrincipal['id']);

            $studentPrincipal = $service->principalFromLegacyChatUserId(42);
            $this->assertSame('student', $studentPrincipal['type']);
            $this->assertSame(42, $studentPrincipal['id']);

        $this->expectException(\InvalidArgumentException::class);
        $service->principalFromLegacyChatUserId(0);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
