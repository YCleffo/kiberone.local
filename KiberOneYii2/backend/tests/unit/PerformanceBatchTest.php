<?php

namespace backend\tests\unit;

use app\models\AdminGroup;
use app\models\Message;
use app\models\MessageStatus;
use app\models\StudentGroupMembership;
use backend\services\chat\ChatParticipantService;
use backend\services\chat\ChatService;
use backend\services\chat\MessageService;
use backend\services\staff\StaffApiService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class PerformanceBatchTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    public static function setUpBeforeClass(): void
    {
        self::bootFunctionalApplication();
    }

    public static function tearDownAfterClass(): void
    {
        self::restoreFunctionalApplication();
    }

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

    /** Assert a bound on query count, independent of the number of records in the fixture. */
    private function withQueryBudget(callable $operation, int $budget): array
    {
        $db = Yii::$app->db;
        $previous = $db->enableProfiling;
        $db->enableProfiling = true;
        try {
            [$before] = Yii::getLogger()->getDbProfiling();
            $result = $operation();
            [$after] = Yii::getLogger()->getDbProfiling();
            self::assertGreaterThan(0, $after - $before);
            self::assertLessThanOrEqual($budget, $after - $before, 'SQL query count exceeded the batch budget');
            return $result;
        } finally {
            $db->enableProfiling = $previous;
        }
    }

    public function testReadBatchUpdatesLegacyReceiptsAndInsertsMissingRowsInConstantQueries(): void
    {
        $admin = $this->createAdmin('admin');
        $student = $this->createStudent('readbatch');
        $outsider = $this->createStudent('readoutsider');
        $adminChatId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$admin->id;
        $chat = (new ChatService())->createChat([
            'is_group' => 1,
            'title' => 'Read batch',
            'user_ids' => [(int)$student->id],
        ], $adminChatId);
        self::assertTrue($chat['success'], json_encode($chat));
        $chatId = (int)$chat['chat_id'];
        $ids = [];
        for ($i = 0; $i < 25; $i++) {
            $message = new Message([
                'chat_id' => $chatId,
                'sender_id' => (int)$student->id,
                'encrypted_text' => 'Read fixture ' . $i,
                'type' => 'text',
                'media_url' => 'none',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            self::assertTrue($message->save(false));
            $ids[] = (int)$message->id;
        }
        Yii::$app->db->createCommand()->insert(MessageStatus::tableName(), [
            'message_id' => $ids[0],
            'user_id' => $adminChatId,
            'is_read' => 0,
        ])->execute();
        $otherReceipt = new MessageStatus([
            'message_id' => $ids[0],
            'user_id' => (int)$student->id,
            'is_read' => 0,
            'read_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($otherReceipt->save(false));

        $service = new MessageService();
        $data = ['chat_id' => $chatId, 'message_ids' => array_merge($ids, [$ids[0], 999999999])];
        $denied = $service->markAsRead($data, (int)$outsider->id);
        self::assertFalse($denied['success']);
        $read = $this->withQueryBudget(fn(): array => $service->markAsRead($data, $adminChatId), 10);
        self::assertTrue($read['success']);
        self::assertSame($ids, $read['message_ids']);
        $receiptQuery = MessageStatus::find()->where(['message_id' => $ids, 'user_id' => $adminChatId]);
        self::assertSame(25, (int)$receiptQuery->count());
        $principal = (new ChatParticipantService())->principalFromLegacyChatUserId($adminChatId);
        self::assertSame(25, (int)(clone $receiptQuery)->andWhere([
            'reader_type' => $principal['type'],
            'reader_principal_id' => $principal['id'],
            'is_read' => 1,
        ])->count());
        self::assertSame(0, (int)MessageStatus::findOne($otherReceipt->id)->is_read);
        self::assertTrue($this->withQueryBudget(fn(): array => $service->markAsRead($data, $adminChatId), 9)['success']);
        self::assertSame(25, (int)$receiptQuery->count());
    }

    public function testBulkAssignmentPreservesHistoryAndRejectsForbiddenBatchAtomically(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $origin = $this->createGroup('Batch origin');
        $target = $this->createGroup('Batch target');
        $restricted = $this->createGroup('Batch restricted');
        foreach ([$origin, $target] as $group) {
            self::assertTrue((new AdminGroup(['admin_id' => $tutor->id, 'group_id' => $group->id]))->save(false));
        }

        $ids = [];
        $oldIds = [];
        for ($i = 0; $i < 8; $i++) {
            $student = $this->createStudent('batch' . $i);
            $ids[] = (int)$student->id;
            $oldIds[] = (int)$this->attachStudentToGroup($student, $origin)->id;
        }
        $forbidden = $this->createStudent('batchForbidden');
        $this->attachStudentToGroup($forbidden, $restricted);

        $service = new StaffApiService();
        $targetId = (int)$target->id;
        $denied = $service->assignStudents($tutor, [
            'group_id' => $targetId, 'student_ids' => array_merge($ids, [(int)$forbidden->id]),
        ]);
        self::assertFalse($denied['success']);
        self::assertSame(403, (int)$denied['status']);
        self::assertStringContainsString((string)$forbidden->id, $denied['message']);
        self::assertSame(8, (int)StudentGroupMembership::find()->where([
            'id' => $oldIds, 'status' => StudentGroupMembership::STATUS_ACTIVE,
        ])->count());

        $data = ['group_id' => $targetId, 'student_ids' => array_merge($ids, [$ids[0]])];
        $result = $this->withQueryBudget(fn(): array => $service->assignStudents($tutor, $data), 12);
        self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
        self::assertSame(8, (int)StudentGroupMembership::find()->where([
            'id' => $oldIds, 'status' => StudentGroupMembership::STATUS_TRANSFERRED,
        ])->andWhere(['not', ['left_at' => null]])->count());
        $newQuery = StudentGroupMembership::find()->where([
            'student_id' => $ids, 'group_id' => $targetId, 'status' => StudentGroupMembership::STATUS_ACTIVE,
        ]);
        self::assertSame(8, (int)$newQuery->count());
        self::assertTrue($this->withQueryBudget(fn(): array => $service->assignStudents($admin, $data), 10)['success']);
        self::assertSame(8, (int)$newQuery->count());
        self::assertSame(16, (int)StudentGroupMembership::find()->where(['student_id' => $ids])->count());
    }
}
