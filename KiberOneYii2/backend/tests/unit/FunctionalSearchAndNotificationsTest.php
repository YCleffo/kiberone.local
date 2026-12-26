<?php

namespace backend\tests\unit;

use app\models\AdminNotifications;
use app\models\GroupModule;
use app\models\Homework;
use app\models\Lesson;
use app\models\Module;
use backend\controllers\api\v1\NotificationsController as GenericNotificationsController;
use backend\controllers\api\v1\staff\NotificationsController as StaffNotificationsController;
use backend\controllers\api\v1\staff\SearchController as StaffSearchController;
use backend\services\settings\SettingsService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class FunctionalSearchAndNotificationsTest extends TestCase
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

    public function testPresenceBatchHonorsPrivacyAndTypedIdentity(): void
    {
        $staff = $this->createAdmin('admin');
        $student = $this->createStudent('presence' . bin2hex(random_bytes(4)));
        $service = new \backend\services\chat\PresenceService();
        $staffId = 1000000000 + (int)$staff->id;
        $studentId = (int)$student->id;
        self::assertTrue($service->updateLastVisit($staffId, true)['success']);
        self::assertTrue($service->updateLastVisit($studentId, true)['success']);
        $presence = $service->staffDirectoryPresence($staffId, [$staffId, $studentId])['presence'];
        self::assertTrue($presence[$staffId]['is_online']);
        self::assertTrue($presence[$studentId]['is_online']);
        self::assertSame(403, $service->staffDirectoryPresence($studentId, [$staffId])['_status']);

        (new SettingsService())->save('student', $studentId, SettingsService::SCOPE_PRIVACY, ['show_online_status' => false]);
        $presence = $service->staffDirectoryPresence($staffId, [$studentId])['presence'][$studentId];
        self::assertSame(['last_visit' => null, 'is_online' => false, 'hidden' => true], $presence);

        $parent = $this->createParent('presence' . bin2hex(random_bytes(4)));
        $session = new \app\models\ApiSession([
            'actor_type' => 'parent', 'actor_id' => (int)$parent->id,
            'token_hash' => hash('sha256', random_bytes(32)),
            'created_at' => date('Y-m-d H:i:s'),
            'last_used_at' => date('Y-m-d H:i:s', time() - 300),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        self::assertTrue($session->save(false));
        $context = $this->parentContextFor($parent);
        $context->sessionId = (int)$session->id;
        $this->setApiAuthContext($context);
        $controller = new \backend\controllers\api\v1\chat\PresenceController('presence', Yii::$app);
        $controller->actionUpdateLastVisit();
        $session->refresh();
        self::assertTrue(\backend\services\chat\PresenceService::isOnline($session->last_used_at));
    }

    public function testSearchRanksExactNamesBeforePartialMatchesAndPaginatesByCategory(): void
    {
        $actor = $this->createAdmin('admin');
        $token = 'rank' . bin2hex(random_bytes(4));
        for ($i = 0; $i < 6; $i++) {
            $student = $this->createStudent($token . $i);
            $student->last_name = 'A' . $token;
            self::assertTrue($student->save(false));
        }
        $student->last_name = $token;
        self::assertTrue($student->save(false));
        $search = new \backend\services\staff\SearchService();
        $first = $search->search($actor, $token, 0, 'student');
        self::assertSame((int)$student->id, $first['results'][0]['id']);
        self::assertSame(['student'], $first['moreTypes']);
        $second = $search->search($actor, $token, 0, 'student', 2);
        self::assertCount(1, $second['results']);
        self::assertFalse($second['hasMore']);
        self::assertNotContains($second['results'][0]['id'], array_column($first['results'], 'id'));
        $this->expectException(\yii\web\BadRequestHttpException::class);
        $search->search($actor, $token, 1, 'unknown');
    }

    public function testSearchControllerScopesStudentsParentsGroupsAndHomeworkByTutorGroups(): void
    {
        $token = 'srch' . bin2hex(random_bytes(4));
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');

        $groupA = $this->createGroup('GroupA-' . $token);
        $groupB = $this->createGroup('GroupB-' . $token);
        $this->linkTutorToGroup($tutor, $groupA);

        $studentA = $this->createStudent($token . 'studenta');
        $studentB = $this->createStudent($token . 'studentb');
        $this->attachStudentToGroup($studentA, $groupA);
        $this->attachStudentToGroup($studentB, $groupB);
        $settings = new SettingsService();
        $settings->save('student', (int)$studentB->id, SettingsService::SCOPE_PRIVACY, ['allow_messages' => false]);
        $tutor->first_name = $token;
        $tutor->online = 1;
        self::assertTrue($tutor->save(false));
        $settings->save('staff', (int)$tutor->id, SettingsService::SCOPE_PRIVACY, [
            'allow_messages' => false,
            'show_online_status' => false,
        ]);

        $parentA = $this->createParent($token . 'parenta');
        $parentB = $this->createParent($token . 'parentb');
        $this->linkParentToStudent($parentA, $studentA);
        $this->linkParentToStudent($parentB, $studentB);

        $module = new Module(['name' => 'Search module', 'lessons_count' => 4]);
        self::assertTrue($module->save(false), json_encode($module->getErrors()));
        $groupModuleA = new GroupModule([
            'group_id' => (int)$groupA->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModuleA->save(false), json_encode($groupModuleA->getErrors()));
        $groupModuleB = new GroupModule([
            'group_id' => (int)$groupB->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModuleB->save(false), json_encode($groupModuleB->getErrors()));

        $lessonA = new Lesson([
            'group_module_id' => (int)$groupModuleA->id,
            'lesson_number' => 1,
            'starts_at' => '2026-02-01 10:00:00',
            'tutor_id' => (int)$tutor->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lessonA->save(false), json_encode($lessonA->getErrors()));
        $lessonB = new Lesson([
            'group_module_id' => (int)$groupModuleB->id,
            'lesson_number' => 1,
            'starts_at' => '2026-02-01 12:00:00',
            'tutor_id' => (int)$tutor->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lessonB->save(false), json_encode($lessonB->getErrors()));

        $homeworkA = new Homework([
            'lesson_id' => (int)$lessonA->id,
            'author_id' => (int)$admin->id,
            'title' => 'Homework A ' . $token,
            'description' => 'Scope fixture ' . $token,
        ]);
        self::assertTrue($homeworkA->save(false), json_encode($homeworkA->getErrors()));
        $homeworkB = new Homework([
            'lesson_id' => (int)$lessonB->id,
            'author_id' => (int)$admin->id,
            'title' => 'Homework B ' . $token,
            'description' => 'Scope fixture ' . $token,
        ]);
        self::assertTrue($homeworkB->save(false), json_encode($homeworkB->getErrors()));

        $adminController = $this->makeStaffController(StaffSearchController::class, $admin);
        $adminResponse = $adminController->actionIndex($token, 1);
        self::assertTrue($adminResponse['success']);
        $adminResults = $adminResponse['data']['results'] ?? [];
        self::assertNotEmpty($adminResults);

        $adminKeys = $this->resultKeySet($adminResults);
        self::assertContains('student:' . $studentA->id, $adminKeys);
        self::assertContains('student:' . $studentB->id, $adminKeys);
        self::assertContains('parent:' . $parentA->id, $adminKeys);
        self::assertContains('parent:' . $parentB->id, $adminKeys);
        self::assertContains('group:' . $groupA->id, $adminKeys);
        self::assertContains('group:' . $groupB->id, $adminKeys);
        self::assertContains('homework:' . $homeworkA->id, $adminKeys);
        self::assertContains('homework:' . $homeworkB->id, $adminKeys);
        $studentResult = array_values(array_filter($adminResults, static function (array $result) use ($studentA): bool {
            return $result['type'] === 'student' && $result['id'] === (int)$studentA->id;
        }))[0];
        self::assertSame((int)$studentA->id, $studentResult['chat_user_id']);
        self::assertArrayNotHasKey('phone', $studentResult);
        $privateStudentResult = array_values(array_filter($adminResults, static function (array $result) use ($studentB): bool {
            return $result['type'] === 'student' && $result['id'] === (int)$studentB->id;
        }))[0];
        self::assertNull($privateStudentResult['chat_user_id']);
        $privateStaffResult = array_values(array_filter($adminResults, static function (array $result) use ($tutor): bool {
            return $result['type'] === 'admin' && $result['id'] === (int)$tutor->id;
        }))[0];
        self::assertNull($privateStaffResult['chat_user_id']);
        self::assertFalse($privateStaffResult['is_online']);

        $this->resetFunctionalState();
        $tutorController = $this->makeStaffController(StaffSearchController::class, $tutor);
        $tutorResponse = $tutorController->actionIndex($token, 1);
        self::assertTrue($tutorResponse['success']);
        $filtered = $tutorController->actionIndex($token, 1, 'student')['data'];
        self::assertSame(['student:' . $studentA->id], $this->resultKeySet($filtered['results']));
        self::assertFalse($filtered['hasMore']);
        $tutorResults = $tutorResponse['data']['results'] ?? [];
        $tutorKeys = $this->resultKeySet($tutorResults);

        self::assertContains('student:' . $studentA->id, $tutorKeys);
        self::assertContains('parent:' . $parentA->id, $tutorKeys);
        self::assertContains('group:' . $groupA->id, $tutorKeys);
        self::assertContains('homework:' . $homeworkA->id, $tutorKeys);
        self::assertNotContains('student:' . $studentB->id, $tutorKeys);
        self::assertNotContains('parent:' . $parentB->id, $tutorKeys);
        self::assertNotContains('group:' . $groupB->id, $tutorKeys);
        self::assertNotContains('homework:' . $homeworkB->id, $tutorKeys);
        $parentResult = array_values(array_filter($tutorResults, static function (array $result) use ($parentA): bool {
            return $result['type'] === 'parent' && $result['id'] === (int)$parentA->id;
        }))[0];
        self::assertSame((int)$studentA->id, $parentResult['student_id']);
        self::assertArrayNotHasKey('chat_user_id', $parentResult);
    }

    public function testStaffNotificationsVisibilityAndMarkReadAreRoleIsolated(): void
    {
        $adminActor = $this->createAdmin('admin');
        $otherAdmin = $this->createAdmin('admin');
        $staffActor1 = $this->createAdmin('tutor');
        $staffActor2 = $this->createAdmin('tutor');

        $adminGlobal = $this->pushNotification('functional_admin_global', AdminNotifications::RECIPIENT_ADMIN, null);
        $adminOwn = $this->pushNotification('functional_admin_own', AdminNotifications::RECIPIENT_ADMIN, (int)$adminActor->id);
        $adminOther = $this->pushNotification('functional_admin_other', AdminNotifications::RECIPIENT_ADMIN, (int)$otherAdmin->id);
        $staffGlobal = $this->pushNotification('functional_staff_global', AdminNotifications::RECIPIENT_STAFF, null);
        $staffOwn = $this->pushNotification('functional_staff_own', AdminNotifications::RECIPIENT_STAFF, (int)$staffActor1->id);
        $staffOther = $this->pushNotification('functional_staff_other', AdminNotifications::RECIPIENT_STAFF, (int)$staffActor2->id);
        $system = $this->pushNotification('functional_system', AdminNotifications::RECIPIENT_SYSTEM, null);

        $adminController = $this->makeStaffController(StaffNotificationsController::class, $adminActor);
        $adminIndex = $adminController->actionIndex();
        self::assertTrue($adminIndex['success']);
        $adminIds = array_map('intval', array_column($adminIndex['data']['notifications'] ?? [], 'id'));
        self::assertContains((int)$adminGlobal->id, $adminIds);
        self::assertContains((int)$adminOwn->id, $adminIds);
        self::assertContains((int)$system->id, $adminIds);
        self::assertNotContains((int)$adminOther->id, $adminIds);
        self::assertNotContains((int)$staffGlobal->id, $adminIds);
        self::assertNotContains((int)$staffOwn->id, $adminIds);
        self::assertNotContains((int)$staffOther->id, $adminIds);

        $initialUnread = (int)($adminIndex['data']['unreadCount'] ?? 0);
        $this->preparePostRequest(['id' => (int)$adminOwn->id]);
        $readResponse = $adminController->actionRead();
        self::assertTrue($readResponse['success']);
        self::assertSame($initialUnread - 1, (int)($readResponse['data']['unreadCount'] ?? -1));
        $adminOwn->refresh();
        self::assertSame(1, (int)$adminOwn->is_read);
        self::assertNotEmpty($adminOwn->read_at);

        $this->resetFunctionalState();
        $staffController = $this->makeStaffController(StaffNotificationsController::class, $staffActor1);
        $staffIndex = $staffController->actionIndex();
        self::assertTrue($staffIndex['success']);
        $staffIds = array_map('intval', array_column($staffIndex['data']['notifications'] ?? [], 'id'));
        self::assertContains((int)$staffGlobal->id, $staffIds);
        self::assertContains((int)$staffOwn->id, $staffIds);
        self::assertContains((int)$system->id, $staffIds);
        self::assertNotContains((int)$adminGlobal->id, $staffIds);
        self::assertNotContains((int)$adminOwn->id, $staffIds);
        self::assertNotContains((int)$staffOther->id, $staffIds);

        $this->preparePostRequest(['id' => (int)$staffOther->id]);
        $forbiddenRead = $staffController->actionRead();
        self::assertFalse($forbiddenRead['success']);
        self::assertSame('not_found', $forbiddenRead['error']['code'] ?? null);
        self::assertSame(404, Yii::$app->response->statusCode);
        $staffOther->refresh();
        self::assertSame(0, (int)$staffOther->is_read);

        $this->preparePostRequest([]);
        $markAll = $staffController->actionRead();
        self::assertTrue($markAll['success']);
        self::assertSame(0, (int)($markAll['data']['unreadCount'] ?? -1));
        foreach ([$staffGlobal, $staffOwn, $system] as $notification) {
            $notification->refresh();
            self::assertSame(1, (int)$notification->is_read);
        }
        $staffOther->refresh();
        self::assertSame(0, (int)$staffOther->is_read);
        $adminGlobal->refresh();
        self::assertSame(0, (int)$adminGlobal->is_read);
    }

    public function testGenericNotificationsControllerIsolatesStudentAndParentRecipients(): void
    {
        $student = $this->createStudent('notify');
        $otherStudent = $this->createStudent('notifyother');
        $parent = $this->createParent('notifyparent');
        $otherParent = $this->createParent('notifyparentother');

        $studentOwn = $this->pushNotification('functional_student_own', AdminNotifications::RECIPIENT_STUDENT, (int)$student->id);
        $studentOther = $this->pushNotification('functional_student_other', AdminNotifications::RECIPIENT_STUDENT, (int)$otherStudent->id);
        $parentOwn = $this->pushNotification('functional_parent_own', AdminNotifications::RECIPIENT_PARENT, (int)$parent->id);
        $parentOther = $this->pushNotification('functional_parent_other', AdminNotifications::RECIPIENT_PARENT, (int)$otherParent->id);
        $staffNotification = $this->pushNotification('functional_staff_scope', AdminNotifications::RECIPIENT_STAFF, null);

        $this->setApiAuthContext($this->studentContextFor($student));
        $studentController = new GenericNotificationsController('notifications', Yii::$app);
        Yii::$app->request->setQueryParams([]);
        $studentIndex = $studentController->actionIndex();
        self::assertTrue($studentIndex['success']);
        $studentIds = array_map('intval', array_column($studentIndex['data']['notifications'] ?? [], 'id'));
        self::assertSame([(int)$studentOwn->id], $studentIds);
        self::assertSame(1, (int)($studentIndex['data']['unreadCount'] ?? 0));

        $this->preparePostRequest(['id' => (int)$studentOther->id]);
        $foreignRead = $studentController->actionRead();
        self::assertFalse($foreignRead['success']);
        self::assertSame(404, Yii::$app->response->statusCode);
        $studentOther->refresh();
        self::assertSame(0, (int)$studentOther->is_read);

        $this->preparePostRequest(['id' => (int)$studentOwn->id]);
        $ownRead = $studentController->actionRead();
        self::assertTrue($ownRead['success']);
        self::assertSame(0, (int)($ownRead['data']['unreadCount'] ?? -1));
        $studentOwn->refresh();
        self::assertSame(1, (int)$studentOwn->is_read);
        $staffNotification->refresh();
        self::assertSame(0, (int)$staffNotification->is_read);

        $this->resetFunctionalState();
        $this->setApiAuthContext($this->parentContextFor($parent));
        $parentController = new GenericNotificationsController('notifications', Yii::$app);
        Yii::$app->request->setQueryParams([]);
        $parentIndex = $parentController->actionIndex();
        self::assertTrue($parentIndex['success']);
        $parentIds = array_map('intval', array_column($parentIndex['data']['notifications'] ?? [], 'id'));
        self::assertSame([(int)$parentOwn->id], $parentIds);
        self::assertNotContains((int)$parentOther->id, $parentIds);
        self::assertSame(1, (int)($parentIndex['data']['unreadCount'] ?? 0));
    }

    /**
     * @return array<int,string>
     */
    private function resultKeySet(array $results): array
    {
        return array_map(
            static fn(array $row): string => (string)($row['type'] ?? '') . ':' . (string)($row['id'] ?? ''),
            $results
        );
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

    private function preparePostRequest(array $body): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $body;
        Yii::$app->request->setBodyParams($body);
        Yii::$app->response->statusCode = 200;
        Yii::$app->response->data = null;
    }
}
