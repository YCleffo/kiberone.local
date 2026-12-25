<?php

namespace backend\tests\unit;

use app\models\AdminNotifications;
use app\models\MediaAsset;
use backend\services\audit\MutationInbox;
use backend\services\staff\StaffApiService;
use backend\services\staff\StaffParentsService;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\db\Query;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class AccountDeletionCleanupTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
        parent::tearDownAfterClass();
    }

    public function testAllAccountTypesRemovePrivateStateAndPreserveSharedAndHistoricalData(): void
    {
        $this->beginFunctionalTransaction();
        try {
            $admin = $this->createAdmin('admin');
            $staff = $this->createAdmin('tutor');
            $student = $this->createStudent('cleanup');
            $parent = $this->createParent('cleanup');
            $actors = ['staff' => $staff, 'student' => $student, 'parent' => $parent];
            foreach ($actors as $type => $actor) {
                $this->createPrivateRows($type, (int)$actor->id, $actor->email);
            }
            $asset = $this->createMedia((int)$staff->id, MediaAsset::STATUS_ATTACHED);
            $unpublished = $this->createMedia((int)$staff->id, MediaAsset::STATUS_UPLOADED);

            // Переписи киберонов: строка ученика удаляется вместе с учеником,
            // а ссылка сотрудника в строке другого ученика обнуляется (история сохраняется).
            $extraStudent = $this->createStudent('cleanupExtra');
            $recalNow = date('Y-m-d H:i:s');
            Yii::$app->db->createCommand()->insert('cyberon_recalibration', [
                'student_id' => (int)$student->id,
                'cyberon' => 5,
                'created_by_staff_id' => (int)$staff->id,
                'created_at' => $recalNow,
            ])->execute();
            Yii::$app->db->createCommand()->insert('cyberon_recalibration', [
                'student_id' => (int)$extraStudent->id,
                'cyberon' => 7,
                'created_by_staff_id' => (int)$staff->id,
                'created_at' => $recalNow,
            ])->execute();

            Yii::$app->db->createCommand()->insert('chat', [
                'created_by_type' => 'staff', 'created_by_id' => (int)$admin->id,
                'is_group' => 1, 'title' => 'Shared fixture',
                'encryption_key' => 'fixture', 'icon' => 'chat-asset-icon:' . $asset->id,
            ])->execute();

            $service = new StaffApiService();
            self::assertTrue($service->deleteStudent($admin, (int)$student->id)['success']);
            $this->assertRemoved('student', (int)$student->id);
            self::assertSame(
                0,
                (int)(new Query())->from('cyberon_recalibration')->where(['student_id' => (int)$student->id])->count(),
                'Переписи киберонов удаляются вместе с учеником.'
            );
            self::assertSame(1, $this->actorCount('account_settings', 'parent', (int)$parent->id));

            self::assertTrue((new StaffParentsService())->deleteParent($admin, (int)$parent->id)['success']);
            $this->assertRemoved('parent', (int)$parent->id);
            self::assertTrue($service->deleteStaff($admin, (int)$staff->id)['success']);
            $this->assertRemoved('staff', (int)$staff->id);
            self::assertSame(
                0,
                (int)(new Query())->from('cyberon_recalibration')->where(['created_by_staff_id' => (int)$staff->id])->count(),
                'Ссылки удалённого сотрудника в переписях обнуляются.'
            );
            $historyRow = (new Query())->from('cyberon_recalibration')->where(['student_id' => (int)$extraStudent->id])->one();
            self::assertNotNull($historyRow, 'История переписи другого ученика сохраняется.');
            self::assertNull($historyRow['created_by_staff_id']);
            self::assertSame(MediaAsset::STATUS_ATTACHED, MediaAsset::findOne($asset->id)->status);
            self::assertSame(MediaAsset::STATUS_EXPIRED, MediaAsset::findOne($unpublished->id)->status);
        } finally {
            $this->rollbackFunctionalTransaction();
        }
    }

    private function createPrivateRows(string $type, int $id, string $email): void
    {
        $actor = ['actor_type' => $type, 'actor_id' => $id];
        $now = date('Y-m-d H:i:s');
        $expiry = date('Y-m-d H:i:s', time() + 3600);
        $db = Yii::$app->db;
        $db->createCommand()->insert('api_session', $actor + ['token_hash' => bin2hex(random_bytes(32)), 'created_at' => $now, 'expires_at' => $expiry])->execute();
        $sessionId = (int)$db->getLastInsertID();
        $db->createCommand()->insert('account_settings', $actor + ['scope' => 'webapp', 'payload_json' => '{}', 'created_at' => $now, 'updated_at' => $now])->execute();
        $db->createCommand()->insert('email_change_challenge', $actor + ['new_email_normalized' => $email, 'code_hash' => bin2hex(random_bytes(32)), 'expires_at' => $expiry])->execute();
        $db->createCommand()->insert('password_reset_token', $actor + ['token_hash' => bin2hex(random_bytes(32)), 'created_at' => $now, 'expires_at' => $expiry])->execute();
        (new MutationInbox())->complete($type, $id, 'fixture', 'test-key', str_repeat('a', 64), ['success' => true]);
        AdminNotifications::pushForRecipient($type, $id, 'fixture', []);
        if ($type === 'staff') {
            AdminNotifications::pushForRecipient('admin', $id, 'fixture', []);
        }
        $db->createCommand()->insert('audit_event', $actor + ['request_id' => bin2hex(random_bytes(16)), 'occurred_at' => $now, 'channel' => 'api', 'action' => 'fixture', 'result' => 'success', 'session_id' => $sessionId, 'created_at' => $now])->execute();
        $db->createCommand()->insert('outbox_event', $actor + ['event_type' => 'fixture', 'subject_type' => $type, 'subject_id' => (string)$id, 'event_json' => '{}', 'created_at' => $now, 'available_at' => $now])->execute();
    }

    private function actorCount(string $table, string $type, int $id): int
    {
        return (int)(new Query())->from($table)->where(['actor_type' => $type, 'actor_id' => $id])->count();
    }

    private function assertRemoved(string $type, int $id): void
    {
        foreach (['api_session', 'account_settings', 'email_change_challenge', 'password_reset_token', 'api_inbox'] as $table) {
            self::assertSame(0, $this->actorCount($table, $type, $id), $table);
        }
        self::assertSame(0, (int)AdminNotifications::find()->where(['recipient_type' => $type === 'staff' ? ['staff', 'admin'] : $type, 'recipient_id' => $id])->count());
        self::assertSame(1, $this->actorCount('outbox_event', $type, $id));
        self::assertTrue((new Query())->from('audit_event')->where(['actor_type' => $type, 'actor_id' => $id, 'action' => 'fixture', 'session_id' => null])->exists());
    }

    private function createMedia(int $ownerId, string $status): MediaAsset
    {
        $asset = new MediaAsset([
            'owner_type' => 'staff', 'owner_id' => $ownerId, 'purpose' => MediaAsset::PURPOSE_CHAT_ICON,
            'storage_disk' => 'private', 'storage_key' => 'fixture/' . bin2hex(random_bytes(8)),
            'mime_type' => 'image/png', 'size_bytes' => 1, 'checksum_sha256' => str_repeat('a', 64),
            'status' => $status, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($asset->save(false));
        return $asset;
    }
}
