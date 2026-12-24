<?php

namespace backend\tests\unit;

use app\models\AuditEvent;
use app\models\MediaAsset;
use app\models\Message;
use app\models\MessageAttachment;
use backend\services\audit\MutationOutbox;
use backend\services\chat\ChatService;
use backend\services\chat\MessageService;
use backend\services\settings\SettingsService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\base\Event;
use yii\db\Query;
use yii\web\ConflictHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class MutationDurabilityTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void { self::bootFunctionalApplication(); }
    public static function tearDownAfterClass(): void { self::restoreFunctionalApplication(); }

    protected function setUp(): void
    {
        $this->resetFunctionalState();
        $this->beginFunctionalTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackFunctionalTransaction();
        $this->resetFunctionalState();
    }

    public function testSettingsReceiptDoesNotOverwriteNewerPreferencesAndIsAccountScoped(): void
    {
        $student = $this->createStudent('receipts');
        $other = $this->createStudent('other-receipts');
        $settings = new SettingsService();
        $first = $settings->saveCanonical('student', $student, 'webapp', ['uiRadius' => 4], null, null, 'request-a');
        self::assertFalse($first['replayed']);
        $settings->saveCanonical('student', $student, 'webapp', ['uiRadius' => 24], null, null, 'request-b');
        $replay = $settings->saveCanonical('student', $student, 'webapp', ['uiRadius' => 4], null, null, 'request-a');
        self::assertTrue($replay['replayed']);
        self::assertSame($first['changed_keys'], $replay['changed_keys']);
        self::assertSame(['uiRadius' => 24], $settings->load('student', (int)$student->id, 'webapp'));
        self::assertFalse($settings->saveCanonical('student', $other, 'webapp', ['uiRadius' => 9], null, null, 'request-a')['replayed']);
        self::assertSame(2, (int)(new Query())->from('api_inbox')->where(['actor_type' => 'student', 'actor_id' => $student->id])->count());
        self::assertSame(2, (int)(new Query())->from('outbox_event')->where(['actor_type' => 'student', 'actor_id' => $student->id, 'event_type' => 'settings.patch'])->count());
        try {
            $settings->saveCanonical('student', $student, 'webapp', ['uiRadius' => 1], null, null, 'request-a');
            self::fail('A conflicting idempotency key was accepted.');
        } catch (ConflictHttpException $exception) {
            self::assertSame(409, $exception->statusCode);
        }
        self::assertSame(['uiRadius' => 24], $settings->load('student', (int)$student->id, 'webapp'));
    }

    public function testAdminPreferencePatchesPreserveOtherSavedControls(): void
    {
        $admin = $this->createAdmin('admin');
        $settings = new SettingsService();
        $scope = SettingsService::SCOPE_ADMIN_PANEL;
        $settings->saveCanonical('staff', $admin, $scope, ['theme' => 'hanok', 'pageSize' => 100], requestKey: 'admin-pref-first', mergeAdminPanel: true);
        $settings->saveCanonical('staff', $admin, $scope, ['uiRadius' => 24], mergeAdminPanel: true);
        $settings->saveCanonical('staff', $admin, $scope, ['uiSpacing' => 85, 'pageSize' => 20], mergeAdminPanel: true);
        $saved = $settings->load('staff', (int)$admin->id, $scope);
        self::assertSame('hanok', $saved['theme']);
        self::assertSame(20, $saved['pageSize']);
        self::assertSame(24, $saved['uiRadius']);
        self::assertSame(85, $saved['uiSpacing']);
        $replay = $settings->saveCanonical('staff', $admin, $scope, ['theme' => 'hanok', 'pageSize' => 100], requestKey: 'admin-pref-first', mergeAdminPanel: true);
        self::assertTrue($replay['replayed']);
        $replayedSettings = $replay['payload'];
        ksort($saved);
        ksort($replayedSettings);
        self::assertSame($saved, $replayedSettings);
    }

    public function testOutboxRetainsEventWhenAuditConsumerFailsAndDeliversOnlyOnce(): void
    {
        $student = $this->createStudent('outbox');
        $settings = new SettingsService();
        $fail = static function (Event $event): void {
            if ($event->sender->action === 'settings.patch') throw new \RuntimeException('Injected audit consumer failure');
        };
        Event::on(AuditEvent::class, AuditEvent::EVENT_BEFORE_INSERT, $fail);
        try {
            $settings->saveCanonical('student', $student, 'webapp', ['uiRadius' => 7], null, null, 'pending-event');
        } finally {
            Event::off(AuditEvent::class, AuditEvent::EVENT_BEFORE_INSERT, $fail);
        }
        self::assertSame(['uiRadius' => 7], $settings->load('student', (int)$student->id, 'webapp'));
        $event = (new Query())->from('outbox_event')->where(['actor_id' => $student->id, 'actor_type' => 'student', 'event_type' => 'settings.patch'])->one();
        self::assertNotFalse($event);
        self::assertNull($event['delivered_at']);
        self::assertSame(1, (int)$event['attempts']);
        $outbox = new MutationOutbox();
        self::assertTrue($outbox->deliver((int)$event['id']));
        self::assertTrue($outbox->deliver((int)$event['id']));
        self::assertNotNull((new Query())->select('delivered_at')->from('outbox_event')->where(['id' => $event['id']])->scalar());
        self::assertSame(1, (int)AuditEvent::find()->where(['action' => 'settings.patch', 'actor_type' => 'student', 'actor_id' => $student->id])->count());

        $transaction = Yii::$app->db->beginTransaction();
        $rolledBack = $outbox->enqueue('test.rollback', 'student', (int)$student->id, 'settings', 'x');
        $transaction->rollBack();
        self::assertFalse((new Query())->from('outbox_event')->where(['id' => $rolledBack])->exists());
    }

    public function testMessageReplayUsesOriginalRequestIncludingAttachmentsAfterEdit(): void
    {
        $admin = $this->createAdmin('admin');
        $student = $this->createStudent('message-receipt');
        $actorId = 1000000000 + (int)$admin->id;
        $old = getenv('CHAT_KEY_ALLOW_DEV_FALLBACK');
        putenv('CHAT_KEY_ALLOW_DEV_FALLBACK=1');
        try {
            $chat = (new ChatService())->createChat(['is_group' => 1, 'title' => 'Receipt test', 'user_ids' => [(int)$student->id]], $actorId);
        } finally {
            putenv($old === false ? 'CHAT_KEY_ALLOW_DEV_FALLBACK' : 'CHAT_KEY_ALLOW_DEV_FALLBACK=' . $old);
        }
        self::assertTrue($chat['success']);
        $asset = new MediaAsset(['owner_type' => 'staff', 'owner_id' => (int)$admin->id, 'purpose' => MediaAsset::PURPOSE_CHAT_MESSAGE,
            'storage_disk' => 'private', 'storage_key' => 'private-media/chat/' . bin2hex(random_bytes(6)) . '.txt',
            'original_name' => 'synthetic.txt', 'mime_type' => 'text/plain', 'size_bytes' => 10,
            'checksum_sha256' => hash('sha256', 'synthetic'), 'status' => MediaAsset::STATUS_UPLOADED,
            'created_at' => date('Y-m-d H:i:s')]);
        self::assertTrue($asset->save(false));
        $service = new MessageService();
        $request = ['chat_id' => (int)$chat['chat_id'], 'encrypted_text' => 'Synthetic original', 'client_message_id' => 'retry-attachment', 'media_asset_ids' => [(int)$asset->id]];
        $sent = $service->sendMessage($request, $actorId);
        self::assertTrue($sent['success'], json_encode($sent));
        $messageId = (int)$sent['message']['id'];
        self::assertTrue($service->updateMessage(['message_id' => $messageId, 'encrypted_text' => 'Edited'], $actorId)['success']);
        $replay = $service->sendMessage($request, $actorId);
        self::assertTrue($replay['success']);
        self::assertSame($messageId, (int)$replay['message']['id']);
        $different = $request;
        $different['media_asset_ids'] = [];
        self::assertSame(409, $service->sendMessage($different, $actorId)['_status']);
        $different = $request;
        $different['client_message_id'] = 'another-send';
        self::assertFalse($service->sendMessage($different, $actorId)['success']);
        self::assertSame(1, (int)Message::find()->where(['chat_id' => $chat['chat_id']])->count());
        $event = (new Query())->from('outbox_event')->where(['event_type' => 'chat.message.send', 'subject_id' => (string)$messageId])->one();
        self::assertNotFalse($event);
        self::assertStringNotContainsString('Synthetic original', $event['event_json']);
    }

    public function testDeletedAndClearedMessagesCannotBeResurrectedAndSharedMediaSurvives(): void
    {
        $admin = $this->createAdmin('admin');
        $student = $this->createStudent('durable-delete');
        $actorId = 1000000000 + (int)$admin->id;
        $chats = new ChatService();
        $old = getenv('CHAT_KEY_ALLOW_DEV_FALLBACK');
        putenv('CHAT_KEY_ALLOW_DEV_FALLBACK=1');
        try {
            $firstChat = $chats->createChat(['is_group' => 1, 'title' => 'Delete test', 'user_ids' => [(int)$student->id]], $actorId);
            $secondChat = $chats->createChat(['is_group' => 1, 'title' => 'Keep test', 'user_ids' => [(int)$student->id]], $actorId);
        } finally {
            putenv($old === false ? 'CHAT_KEY_ALLOW_DEV_FALLBACK' : 'CHAT_KEY_ALLOW_DEV_FALLBACK=' . $old);
        }
        self::assertTrue($firstChat['success']);
        self::assertTrue($secondChat['success']);
        $chatId = (int)$firstChat['chat_id'];
        $otherChatId = (int)$secondChat['chat_id'];
        $messages = new MessageService();
        $request = ['chat_id' => $chatId, 'encrypted_text' => 'Remove me', 'client_message_id' => 'delete-attempt'];
        $sent = $messages->sendMessage($request, $actorId);
        self::assertTrue($sent['success']);
        self::assertTrue($messages->deleteMessages(['chat_id' => $chatId, 'message_ids' => [(int)$sent['message']['id']]], $actorId)['success']);
        self::assertSame(409, $messages->sendMessage($request, $actorId)['_status']);

        $asset = new MediaAsset(['owner_type' => 'staff', 'owner_id' => (int)$admin->id, 'purpose' => MediaAsset::PURPOSE_CHAT_MESSAGE,
            'storage_disk' => 'private', 'storage_key' => 'private-media/chat/' . bin2hex(random_bytes(6)) . '.txt',
            'original_name' => 'synthetic.txt', 'mime_type' => 'text/plain', 'size_bytes' => 10,
            'checksum_sha256' => hash('sha256', 'synthetic'), 'status' => MediaAsset::STATUS_UPLOADED,
            'created_at' => date('Y-m-d H:i:s')]);
        self::assertTrue($asset->save(false));
        $clearRequest = ['chat_id' => $chatId, 'encrypted_text' => 'Shared file', 'client_message_id' => 'clear-attempt', 'media_asset_ids' => [(int)$asset->id]];
        $first = $messages->sendMessage($clearRequest, $actorId);
        $second = $messages->sendMessage(['chat_id' => $otherChatId, 'encrypted_text' => 'Keep file', 'client_message_id' => 'keep-attempt'], $actorId);
        self::assertTrue($first['success']);
        self::assertTrue($second['success']);
        $attachment = new MessageAttachment(['message_id' => (int)$second['message']['id'], 'media_asset_id' => (int)$asset->id,
            'sort_order' => 0, 'created_at' => date('Y-m-d H:i:s')]);
        self::assertTrue($attachment->save(false));
        self::assertFalse($chats->updateChat(['chat_id' => $otherChatId, 'icon' => 'chat-asset-icon:' . $asset->id], $actorId)['success']);

        $legacy = new Message(['chat_id' => $chatId, 'sender_id' => $actorId, 'encrypted_text' => 'Historical keyed message',
            'type' => 'text', 'media_url' => 'none', 'client_message_id' => 'historical-attempt', 'created_at' => date('Y-m-d H:i:s')]);
        self::assertTrue($legacy->save(false));
        self::assertTrue($chats->clearHistory(['chat_id' => $chatId], $actorId)['success']);
        self::assertSame(409, $messages->sendMessage($clearRequest, $actorId)['_status']);
        self::assertSame(409, $messages->sendMessage(['chat_id' => $chatId, 'encrypted_text' => 'Historical keyed message', 'client_message_id' => 'historical-attempt'], $actorId)['_status']);
        self::assertSame(0, (int)Message::find()->where(['chat_id' => $chatId])->count());
        self::assertNotNull(MediaAsset::findOne($asset->id));
        self::assertTrue(MessageAttachment::find()->where(['message_id' => (int)$second['message']['id'], 'media_asset_id' => (int)$asset->id])->exists());
        self::assertTrue($chats->clearHistory(['chat_id' => $otherChatId], $actorId)['success']);
        self::assertNull(MediaAsset::findOne($asset->id));
        self::assertSame(3, (int)(new Query())->from('outbox_event')->where(['actor_type' => 'staff', 'actor_id' => (int)$admin->id, 'event_type' => 'chat.message.send'])->count());
    }
}
