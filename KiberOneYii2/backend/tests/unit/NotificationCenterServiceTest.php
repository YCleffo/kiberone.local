<?php

namespace backend\tests\unit;

use app\models\AdminNotifications;
use backend\services\notifications\NotificationCenterService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class NotificationCenterServiceTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetFunctionalState();
        $this->beginFunctionalTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackFunctionalTransaction();
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testVisibilityIsIsolatedByRole(): void
    {
        $admin = $this->createAdmin('admin');
        $otherAdmin = $this->createAdmin('admin');
        $tutor1 = $this->createAdmin('tutor');
        $tutor2 = $this->createAdmin('tutor');
        $student = $this->createStudent('notifsvc');
        $otherStudent = $this->createStudent('notifsvcother');
        $parent = $this->createParent('notifsvcparent');
        $otherParent = $this->createParent('notifsvcparentother');

        $adminGlobal = $this->pushNotification('svc_admin_global', AdminNotifications::RECIPIENT_ADMIN, null);
        $adminOwn = $this->pushNotification('svc_admin_own', AdminNotifications::RECIPIENT_ADMIN, (int)$admin->id);
        $adminOther = $this->pushNotification('svc_admin_other', AdminNotifications::RECIPIENT_ADMIN, (int)$otherAdmin->id);
        $staffGlobal = $this->pushNotification('svc_staff_global', AdminNotifications::RECIPIENT_STAFF, null);
        $staffOwn = $this->pushNotification('svc_staff_own', AdminNotifications::RECIPIENT_STAFF, (int)$tutor1->id);
        $staffOther = $this->pushNotification('svc_staff_other', AdminNotifications::RECIPIENT_STAFF, (int)$tutor2->id);
        $system = $this->pushNotification('svc_system', AdminNotifications::RECIPIENT_SYSTEM, null);
        $studentOwn = $this->pushNotification('svc_student_own', AdminNotifications::RECIPIENT_STUDENT, (int)$student->id);
        $studentOther = $this->pushNotification('svc_student_other', AdminNotifications::RECIPIENT_STUDENT, (int)$otherStudent->id);
        $parentOwn = $this->pushNotification('svc_parent_own', AdminNotifications::RECIPIENT_PARENT, (int)$parent->id);
        $parentOther = $this->pushNotification('svc_parent_other', AdminNotifications::RECIPIENT_PARENT, (int)$otherParent->id);

        $service = new NotificationCenterService();

        // Администратор видит admin-уведомления (глобальные и свои), системные; чужие admin и staff — нет.
        $adminIds = $this->indexes($service->index($this->staffContextFor($admin)));
        self::assertContains((int)$adminGlobal->id, $adminIds);
        self::assertContains((int)$adminOwn->id, $adminIds);
        self::assertContains((int)$system->id, $adminIds);
        self::assertNotContains((int)$adminOther->id, $adminIds);
        self::assertNotContains((int)$staffGlobal->id, $adminIds);
        self::assertNotContains((int)$staffOwn->id, $adminIds);
        self::assertNotContains((int)$studentOwn->id, $adminIds);

        // Тьютор видит staff-глобальные, свои персональные и системные.
        $tutorContext = $this->staffContextFor($tutor1);
        $tutorIndex = $service->index($tutorContext);
        $tutorIds = $this->indexes($tutorIndex);
        self::assertContains((int)$staffGlobal->id, $tutorIds);
        self::assertContains((int)$staffOwn->id, $tutorIds);
        self::assertContains((int)$system->id, $tutorIds);
        self::assertNotContains((int)$adminGlobal->id, $tutorIds);
        self::assertNotContains((int)$staffOther->id, $tutorIds);
        self::assertNotContains((int)$parentOwn->id, $tutorIds);
        self::assertGreaterThanOrEqual(3, (int)$tutorIndex['unreadCount']);

        // Лимит ограничивает выдачу.
        self::assertCount(2, $service->index($this->staffContextFor($tutor1), 2)['notifications']);

        // Ученик видит только свои уведомления.
        $studentIds = $this->indexes($service->index($this->studentContextFor($student)));
        self::assertSame([(int)$studentOwn->id], $studentIds);
        self::assertNotContains((int)$studentOther->id, $studentIds);

        // Родитель видит только свои уведомления.
        $parentIds = $this->indexes($service->index($this->parentContextFor($parent)));
        self::assertSame([(int)$parentOwn->id], $parentIds);
        self::assertNotContains((int)$parentOther->id, $parentIds);
    }

    public function testMarkReadIsScopedToVisibleNotifications(): void
    {
        $tutor1 = $this->createAdmin('tutor');
        $tutor2 = $this->createAdmin('tutor');

        $staffGlobal = $this->pushNotification('svc_read_global', AdminNotifications::RECIPIENT_STAFF, null);
        $staffOwn = $this->pushNotification('svc_read_own', AdminNotifications::RECIPIENT_STAFF, (int)$tutor1->id);
        $staffOther = $this->pushNotification('svc_read_other', AdminNotifications::RECIPIENT_STAFF, (int)$tutor2->id);

        $service = new NotificationCenterService();
        $context = $this->staffContextFor($tutor1);
        $unreadBefore = $service->unreadCount($context);

        // Чужое уведомление невидно: markRead возвращает not_found и не меняет запись.
        $foreign = $service->markRead($context, (int)$staffOther->id);
        self::assertFalse($foreign['success']);
        self::assertSame('not_found', $foreign['code']);
        self::assertSame(404, $foreign['status']);
        $staffOther->refresh();
        self::assertSame(0, (int)$staffOther->is_read);

        // Своё уведомление помечается прочитанным.
        $own = $service->markRead($context, (int)$staffOwn->id);
        self::assertTrue($own['success']);
        self::assertSame($unreadBefore - 1, (int)$own['unreadCount']);
        $staffOwn->refresh();
        self::assertSame(1, (int)$staffOwn->is_read);

        // Массовое прочтение закрывает только видимые уведомления.
        $all = $service->markRead($context, 0, true);
        self::assertTrue($all['success']);
        self::assertSame(0, (int)$all['unreadCount']);
        $staffGlobal->refresh();
        self::assertSame(1, (int)$staffGlobal->is_read);
        $staffOther->refresh();
        self::assertSame(0, (int)$staffOther->is_read);
    }

    /**
     * @param array<string,mixed> $result
     * @return array<int,int>
     */
    private function indexes(array $result): array
    {
        return array_map('intval', array_column($result['notifications'] ?? [], 'id'));
    }

    private function pushNotification(string $type, ?string $recipientType, ?int $recipientId): AdminNotifications
    {
        $notification = new AdminNotifications();
        $notification->type = $type;
        $notification->payload = json_encode(['type' => $type], JSON_UNESCAPED_UNICODE);
        $notification->recipient_type = $recipientType;
        $notification->recipient_id = $recipientId;
        $notification->is_read = 0;
        $notification->created_at = date('Y-m-d H:i:s');
        self::assertTrue($notification->save(false), json_encode($notification->getErrors(), JSON_UNESCAPED_UNICODE));

        return $notification;
    }
}