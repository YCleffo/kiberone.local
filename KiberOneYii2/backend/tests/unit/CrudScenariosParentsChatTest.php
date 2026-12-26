<?php

namespace backend\tests\unit;

use app\models\AccountSettings;
use app\models\AdminNotifications;
use app\models\Admins;
use app\models\ApiSession;
use app\models\Chat;
use app\models\ChatParticipant;
use app\models\EmailChangeChallenge;
use app\models\Message;
use app\models\MediaAsset;
use app\models\MessageAttachment;
use app\models\ParentInvites;
use app\models\ParentStudent;
use app\models\Parents;
use app\models\PasswordResetToken;
use app\models\StudentGroupMembership;
use app\models\Users;
use backend\controllers\api\v1\chat\MessageController;
use backend\controllers\api\v1\staff\ParentInvitesController;
use backend\services\chat\ChatParticipantService;
use backend\services\chat\ChatDirectoryService;
use backend\services\chat\CallService;
use backend\services\chat\ChatService;
use backend\services\chat\MessageService;
use backend\services\settings\SettingsService;
use backend\services\parent\ParentRegistrationService;
use backend\services\profile\ProfileService;
use backend\services\staff\StaffApiService;
use backend\services\staff\StaffParentInvitesService;
use backend\services\staff\StaffParentsService;
use backend\policies\MediaAccessPolicy;
use yii\web\ForbiddenHttpException;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class CrudScenariosParentsChatTest extends TestCase
{
    use \backend\tests\unit\Support\FunctionalDbTestSupport;

    /** @var array<string,string|false> */
    private array $envBackup = [];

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
        if ($this->envBackup !== []) {
            $this->restoreEnvValues($this->envBackup);
            $this->envBackup = [];
        }
        $this->resetFunctionalState();
        parent::tearDown();
    }

    public function testParentsCrudStatusLinksAndDeleteCleanup(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $group = $this->createGroup('ParentsCrud');
        $student = $this->createStudent('parentcrud');
        $this->attachStudentToGroup($student, $group, '2026-01-01 00:00:00');
        $service = new StaffParentsService();

        $denied = $service->listParents($tutor, []);
        self::assertFalse($denied['success']);
        self::assertSame(403, (int)($denied['status'] ?? 0));

        $email = 'parent_crud_' . bin2hex(random_bytes(5)) . '@functional.test';
        $created = $service->createParent($admin, [
            'first_name' => 'Anna',
            'last_name' => 'Parent',
            'email' => $email,
            'phone' => '+79990000000',
        ]);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $parentId = (int)$created['parent']['id'];
        self::assertNotEmpty($created['tempPassword'] ?? null);
        self::assertSame('active', $created['parent']['status']);
        $parent = Parents::findOne($parentId);
        self::assertSame(1, (int)$parent->must_change);
        self::assertTrue(Yii::$app->security->validatePassword($created['tempPassword'], $parent->password));

        $duplicate = $service->createParent($admin, [
            'first_name' => 'Dup',
            'last_name' => 'Parent',
            'email' => strtoupper($email),
        ]);
        self::assertFalse($duplicate['success']);

        $invalidStatus = $service->createParent($admin, [
            'first_name' => 'Bad',
            'last_name' => 'Status',
            'email' => 'bad_status_' . bin2hex(random_bytes(4)) . '@functional.test',
            'status' => 'unknown',
        ]);
        self::assertFalse($invalidStatus['success']);

        $explicit = $service->createParent($admin, [
            'first_name' => 'Boris',
            'last_name' => 'Parent',
            'email' => 'parent_explicit_' . bin2hex(random_bytes(4)) . '@functional.test',
            'password' => 'SecretPassword123!',
            'status' => 'pending',
        ]);
        self::assertTrue($explicit['success'], json_encode($explicit, JSON_UNESCAPED_UNICODE));
        self::assertArrayNotHasKey('tempPassword', $explicit);
        $explicitId = (int)$explicit['parent']['id'];
        self::assertSame('pending', Parents::findOne($explicitId)->status);
        self::assertSame(0, (int)Parents::findOne($explicitId)->must_change);

        $oldHash = (string)$parent->password;
        $updated = $service->updateParent($admin, $parentId, [
            'first_name' => 'Anna Updated',
            'phone' => '+79991112233',
        ]);
        self::assertTrue($updated['success'], json_encode($updated, JSON_UNESCAPED_UNICODE));
        $parent->refresh();
        self::assertSame('Anna Updated', $parent->first_name);
        self::assertSame($oldHash, (string)$parent->password);

        $passwordUpdated = $service->updateParent($admin, $parentId, ['password' => 'NewSecretPassword123!']);
        self::assertTrue($passwordUpdated['success'], json_encode($passwordUpdated, JSON_UNESCAPED_UNICODE));
        $parent->refresh();
        self::assertTrue($parent->validatePassword('NewSecretPassword123!'));
        self::assertTrue($parent->validatePassword('NewSecretPassword123!'));
        self::assertSame(0, (int)$parent->must_change);

        $duplicateUpdate = $service->updateParent($admin, $parentId, ['email' => $email]);
        self::assertTrue($duplicateUpdate['success']);
        $duplicateOther = $service->updateParent($admin, $explicitId, ['email' => $email]);
        self::assertFalse($duplicateOther['success']);

        $statusUpdated = $service->setStatus($admin, $parentId, ['status' => 'blocked']);
        self::assertTrue($statusUpdated['success'], json_encode($statusUpdated, JSON_UNESCAPED_UNICODE));
        self::assertSame('blocked', Parents::findOne($parentId)->status);
        $approved = $service->setStatus($admin, $parentId, ['approve' => true]);
        self::assertTrue($approved['success']);
        self::assertSame('active', Parents::findOne($parentId)->status);
        $badStatus = $service->setStatus($admin, $parentId, ['status' => 'nope']);
        self::assertFalse($badStatus['success']);

        $linked = $service->linkStudent($admin, $parentId, ['student_id' => (int)$student->id, 'relation' => 'папа']);
        self::assertTrue($linked['success'], json_encode($linked, JSON_UNESCAPED_UNICODE));
        $link = ParentStudent::findOne(['parent_id' => $parentId, 'student_id' => (int)$student->id]);
        self::assertNotNull($link);
        self::assertSame('папа', $link->relation);
        $upserted = $service->linkStudent($admin, $parentId, ['student_id' => (int)$student->id, 'relation' => 'опекун']);
        self::assertTrue($upserted['success'], json_encode($upserted, JSON_UNESCAPED_UNICODE));
        self::assertSame('опекун', ParentStudent::findOne(['parent_id' => $parentId, 'student_id' => (int)$student->id])->relation);
        self::assertSame(1, (int)ParentStudent::find()->where(['parent_id' => $parentId, 'student_id' => (int)$student->id])->count());

        $badRelation = $service->linkStudent($admin, $parentId, ['student_id' => (int)$student->id, 'relation' => 'дядя']);
        self::assertFalse($badRelation['success']);
        $badStudent = $service->linkStudent($admin, $parentId, ['student_id' => 999999999]);
        self::assertFalse($badStudent['success']);

        self::assertSame(50, $service->listParents($admin, [])['pagination']['limit']);
        self::assertSame(200, $service->listParents($admin, ['pageSize' => 999])['pagination']['limit']);
        $listed = $service->listParents($admin, ['search' => 'Anna', 'status' => 'active', 'page' => 1, 'limit' => 10]);
        self::assertTrue($listed['success']);
        self::assertContains($parentId, array_column($listed['parents'], 'id'));
        $listedParent = null;
        foreach ($listed['parents'] as $item) {
            if ((int)$item['id'] === $parentId) {
                $listedParent = $item;
                break;
            }
        }
        self::assertNotNull($listedParent);
        self::assertSame(1, $listedParent['children_count']);
        self::assertSame((int)$student->id, (int)$listedParent['children'][0]['id']);

        $usedInvite = $this->createInviteFixture($admin, $student, [
            'used_by' => $parentId,
            'used_at' => date('Y-m-d H:i:s'),
            'consumed_at' => date('Y-m-d H:i:s'),
        ]);
        $viewed = $service->viewParent($admin, $parentId);
        self::assertTrue($viewed['success']);
        self::assertCount(1, $viewed['children']);
        self::assertNotEmpty($viewed['invites']);
        self::assertContains((int)$usedInvite->id, array_column($viewed['invites'], 'id'));

        $unlinked = $service->unlinkStudent($admin, $parentId, (int)$student->id);
        self::assertTrue($unlinked['success'], json_encode($unlinked, JSON_UNESCAPED_UNICODE));
        self::assertNull(ParentStudent::findOne(['parent_id' => $parentId, 'student_id' => (int)$student->id]));
        $missingUnlink = $service->unlinkStudent($admin, $parentId, (int)$student->id);
        self::assertFalse($missingUnlink['success']);
        self::assertSame(404, (int)($missingUnlink['status'] ?? 0));

        $service->linkStudent($admin, $parentId, ['student_id' => (int)$student->id]);
        $session = new ApiSession([
            'actor_type' => 'parent',
            'actor_id' => $parentId,
            'token_hash' => hash('sha256', random_bytes(32)),
            'created_at' => date('Y-m-d H:i:s'),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        self::assertTrue($session->save(false), json_encode($session->getErrors()));
        $settings = new SettingsService();
        $settings->saveCanonical('parent', $parent, 'webapp', ['theme' => 'light']);
        $notificationId = AdminNotifications::pushForRecipient('parent', $parentId, AdminNotifications::TYPE_PARENT_LINKED, ['student_id' => (int)$student->id]);
        self::assertNotNull($notificationId);
        $resetToken = new PasswordResetToken([
            'actor_type' => 'parent',
            'actor_id' => $parentId,
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($resetToken->save(false), json_encode($resetToken->getErrors()));
        $changeChallenge = new EmailChangeChallenge([
            'actor_type' => 'parent',
            'actor_id' => $parentId,
            'new_email_normalized' => 'new_' . $email,
            'code_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($changeChallenge->save(false), json_encode($changeChallenge->getErrors()));

        $deleted = $service->deleteParent($admin, $parentId);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertNull(Parents::findOne($parentId));
        self::assertFalse(ParentStudent::find()->where(['parent_id' => $parentId])->exists());
        self::assertFalse(ApiSession::find()->where(['actor_type' => 'parent', 'actor_id' => $parentId])->exists());
        self::assertFalse(AccountSettings::find()->where(['actor_type' => 'parent', 'actor_id' => $parentId])->exists());
        self::assertFalse(AdminNotifications::find()->where(['recipient_type' => 'parent', 'recipient_id' => $parentId])->exists());
        self::assertFalse(PasswordResetToken::find()->where(['actor_type' => 'parent', 'actor_id' => $parentId])->exists());
        self::assertFalse(EmailChangeChallenge::find()->where(['actor_type' => 'parent', 'actor_id' => $parentId])->exists());
        $inviteAfter = ParentInvites::findOne((int)$usedInvite->id);
        self::assertNotNull($inviteAfter);
        self::assertNull($inviteAfter->used_by);
    }

    public function testParentInvitesListScopeFiltersRevokeAndDelete(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $unassignedTutor = $this->createAdmin('tutor');
        $assistant = $this->createAdmin('assistant');
        $group = $this->createGroup('InvitesCrud');
        $otherGroup = $this->createGroup('InvitesOther');
        $this->linkTutorToGroup($tutor, $group);
        $studentA = $this->createStudent('invitea');
        $studentB = $this->createStudent('inviteb');
        $this->attachStudentToGroup($studentA, $group, '2026-01-01 00:00:00');
        $this->attachStudentToGroup($studentB, $otherGroup, '2026-01-01 00:00:00');
        $parent = $this->createParent('inviteparent');

        $staffService = new StaffApiService();
        $generated = $staffService->generateInvite($tutor, (int)$studentA->id);
        self::assertTrue($generated['success'], json_encode($generated, JSON_UNESCAPED_UNICODE));
        self::assertNotEmpty($generated['code'] ?? null);
        $inviteA = ParentInvites::find()->where(['student_id' => (int)$studentA->id])->orderBy(['id' => SORT_DESC])->one();
        self::assertNotNull($inviteA);
        self::assertTrue((int)$inviteA->created_by === (int)$tutor->id);

        $generatedB = $staffService->generateInvite($admin, (int)$studentB->id);
        self::assertTrue($generatedB['success'], json_encode($generatedB, JSON_UNESCAPED_UNICODE));
        $inviteB = ParentInvites::find()->where(['student_id' => (int)$studentB->id])->orderBy(['id' => SORT_DESC])->one();
        self::assertNotNull($inviteB);

        $expired = $this->createInviteFixture($admin, $studentA, [
            'expires_at' => date('Y-m-d H:i:s', time() - 3600),
        ]);
        $revoked = $this->createInviteFixture($admin, $studentA, [
            'revoked_at' => date('Y-m-d H:i:s'),
        ]);
        $used = $this->createInviteFixture($admin, $studentA, [
            'used_by' => (int)$parent->id,
            'used_at' => date('Y-m-d H:i:s'),
            'consumed_at' => date('Y-m-d H:i:s'),
        ]);

        $service = new StaffParentInvitesService();
        $adminList = $service->listInvites($admin, []);
        self::assertTrue($adminList['success']);
        $adminIds = array_column($adminList['invites'], 'id');
        self::assertContains((int)$inviteA->id, $adminIds);
        self::assertContains((int)$inviteB->id, $adminIds);
        self::assertContains((int)$expired->id, $adminIds);
        self::assertContains((int)$revoked->id, $adminIds);
        self::assertContains((int)$used->id, $adminIds);

        $tutorList = $service->listInvites($tutor, []);
        self::assertTrue($tutorList['success']);
        $tutorIds = array_column($tutorList['invites'], 'id');
        self::assertContains((int)$inviteA->id, $tutorIds);
        self::assertNotContains((int)$inviteB->id, $tutorIds);

        $assistantList = $service->listInvites($assistant, []);
        self::assertFalse($assistantList['success']);
        self::assertSame(403, (int)($assistantList['status'] ?? 0));

        $expiredList = $service->listInvites($admin, ['status' => 'expired', 'limit' => 200]);
        self::assertContains((int)$expired->id, array_column($expiredList['invites'], 'id'));
        $usedList = $service->listInvites($admin, ['status' => 'used', 'limit' => 200]);
        $usedRow = null;
        foreach ($usedList['invites'] as $row) {
            if ((int)$row['id'] === (int)$used->id) {
                $usedRow = $row;
                break;
            }
        }
        self::assertNotNull($usedRow);
        self::assertSame('used', $usedRow['status']);
        self::assertSame('used', $usedRow['status']);
        self::assertSame((int)$parent->id, (int)$usedRow['used_by']);
        self::assertNotNull($usedRow['used_by_name']);
        self::assertNotNull($usedRow['student_name']);
        self::assertNotNull($usedRow['created_by_name']);
        self::assertNull($usedRow['code']);
        $activeList = $service->listInvites($admin, ['status' => 'active', 'student_id' => (int)$studentA->id, 'limit' => 200]);
        self::assertContains((int)$inviteA->id, array_column($activeList['invites'], 'id'));
        $revokedList = $service->listInvites($admin, ['status' => 'revoked', 'limit' => 200]);
        self::assertContains((int)$revoked->id, array_column($revokedList['invites'], 'id'));

        $badStatus = $service->listInvites($admin, ['status' => 'invalid']);
        self::assertFalse($badStatus['success']);

        $viewed = $service->viewInvite($tutor, (int)$inviteA->id);
        self::assertTrue($viewed['success']);
        self::assertSame((int)$inviteA->id, (int)$viewed['invite']['id']);
        $viewForbidden = $service->viewInvite($tutor, (int)$inviteB->id);
        self::assertFalse($viewForbidden['success']);
        self::assertSame(403, (int)($viewForbidden['status'] ?? 0));
        $viewMissing = $service->viewInvite($admin, 999999999);
        self::assertFalse($viewMissing['success']);
        self::assertSame(404, (int)($viewMissing['status'] ?? 0));

        $revokedResult = $service->revokeInvite($tutor, (int)$inviteA->id);
        self::assertTrue($revokedResult['success'], json_encode($revokedResult, JSON_UNESCAPED_UNICODE));
        self::assertSame('revoked', $revokedResult['invite']['status']);
        self::assertNotNull(ParentInvites::findOne((int)$inviteA->id)->revoked_at);
        $revokeAgain = $service->revokeInvite($tutor, (int)$inviteA->id);
        self::assertFalse($revokeAgain['success']);
        self::assertSame(409, (int)($revokeAgain['status'] ?? 0));
        $revokeUsed = $service->revokeInvite($admin, (int)$used->id);
        self::assertFalse($revokeUsed['success']);
        self::assertSame(409, (int)($revokeUsed['status'] ?? 0));

        $deleteForbidden = $service->deleteInvite($tutor, (int)$inviteB->id);
        self::assertFalse($deleteForbidden['success']);
        self::assertSame(403, (int)($deleteForbidden['status'] ?? 0));
        $deleted = $service->deleteInvite($tutor, (int)$expired->id);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertNull(ParentInvites::findOne((int)$expired->id));
        $deleteMissing = $service->deleteInvite($admin, 999999999);
        self::assertFalse($deleteMissing['success']);
        self::assertSame(404, (int)($deleteMissing['status'] ?? 0));

        $assistantController = $this->makeStaffController(ParentInvitesController::class, $assistant);
        $assistantResponse = $assistantController->actionIndex();
        self::assertFalse($assistantResponse['success']);
        self::assertSame(403, Yii::$app->response->statusCode);

        $tutorController = $this->makeStaffController(ParentInvitesController::class, $unassignedTutor);
        $tutorResponse = $tutorController->actionIndex();
        self::assertTrue($tutorResponse['success']);
        self::assertSame([], $tutorResponse['invites']);
    }

    public function testCallAuthorizationSignalsAndLifecycle(): void
    {
        $admin = $this->createAdmin('admin');
        $student = $this->createStudent('callstudent');
        $outsider = $this->createStudent('calloutsider');
        $caller = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$admin->id;
        $callee = (int)$student->id;
        $created = (new ChatService())->createChat(['is_group' => 0, 'user_ids' => [$callee]], $caller);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $chatId = (int)$created['chat_id'];
        $service = new CallService();
        $callerClient = str_repeat('a', 32);
        $calleeClient = str_repeat('b', 32);
        $otherClient = str_repeat('c', 32);
        $call = $service->start($caller, $chatId, 'video', $callerClient)['call'];
        $id = $call['id'];
        self::assertSame('ringing', $call['state']);
        self::assertSame($id, $service->start($caller, $chatId, 'video', $callerClient)['call']['id']);
        $incoming = $service->poll($callee, 0, $calleeClient, 0);
        self::assertSame('incoming', $incoming['call']['direction']);
        self::assertNotEmpty($incoming['call']['peer_name']);
        self::assertTrue($incoming['candidate_batch']);
        self::assertSame([], $incoming['ice_servers']);
        try {
            $service->poll((int)$outsider->id, $id, $otherClient, 0);
            self::fail('Outsider received call information');
        } catch (\yii\web\ForbiddenHttpException) {
            self::assertTrue(true);
        }
        try {
            $service->start($callee, $chatId, 'audio', $calleeClient);
            self::fail('Second simultaneous call was created');
        } catch (\yii\web\ConflictHttpException) {
            self::assertTrue(true);
        }
        self::assertSame('accepted', $service->act($callee, $id, $calleeClient, 'accept', [])['call']['state']);
        self::assertNull($service->poll($callee, $id, $otherClient, 0)['call']);
        $signal = ['signal_key' => str_repeat('d', 32), 'kind' => 'offer', 'payload' => ['type' => 'offer', 'sdp' => 'v=0']];
        $service->act($caller, $id, $callerClient, 'signal', $signal);
        $service->act($caller, $id, $callerClient, 'signal', $signal);
        $signals = $service->poll($callee, $id, $calleeClient, 0)['signals'];
        self::assertCount(1, $signals);
        self::assertSame($signal['payload'], $signals[0]['payload']);
        self::assertSame([], $service->poll($callee, $id, $calleeClient, $signals[0]['id'])['signals']);
        self::assertSame([], $service->poll($caller, $id, $callerClient, 0)['signals']);
        $batch = [
            'kind' => 'candidate', 'signal_key' => str_repeat('e', 32), 'payload' => ['candidate' => 'first'],
            'candidates' => [['signal_key' => str_repeat('f', 32), 'payload' => ['candidate' => 'next']]],
        ];
        $service->act($caller, $id, $callerClient, 'signal', $batch);
        $service->act($caller, $id, $callerClient, 'signal', $batch);
        $candidates = $service->poll($callee, $id, $calleeClient, $signals[0]['id'])['signals'];
        self::assertSame(['first', 'next'], array_column(array_column($candidates, 'payload'), 'candidate'));
        self::assertSame([], $service->poll($callee, $id, $calleeClient, $candidates[1]['id'])['signals']);
        try {
            $service->act($callee, $id, $otherClient, 'accept', []);
            self::fail('A second device accepted the same call');
        } catch (\yii\web\ConflictHttpException) {
            self::assertSame('accepted', $service->poll($callee, $id, $calleeClient, 0)['call']['state']);
        }
        self::assertSame('ended', $service->act($callee, $id, $calleeClient, 'end', [])['call']['state']);
        self::assertSame('ended', $service->poll($caller, $id, $callerClient, 0)['call']['state']);
        self::assertNull($service->poll($caller, 0, $callerClient, 0)['call']);
        $declined = $service->start($caller, $chatId, 'audio', $callerClient)['call']['id'];
        self::assertSame('declined', $service->act($callee, $declined, $calleeClient, 'decline', [])['call']['state']);
        self::assertSame('declined', $service->poll($caller, $declined, $callerClient, 0)['call']['state']);
        $secondId = $service->start($caller, $chatId, 'audio', $callerClient)['call']['id'];
        Yii::$app->db->createCommand()->update('{{%chat_call}}', ['created_at' => time() - 60], ['id' => $secondId])->execute();
        self::assertSame('missed', $service->poll($caller, $secondId, $callerClient, 0)['call']['state']);
        self::assertNull($service->poll($callee, 0, $calleeClient, 0)['call']);
        $settings = new SettingsService();
        $settings->save('student', $callee, SettingsService::SCOPE_PRIVACY, [
            'allow_messages' => false, 'allow_calls' => true,
        ]);
        $message = ['chat_id' => $chatId, 'encrypted_text' => 'Private'];
        self::assertSame(403, (new MessageService())->sendMessage($message, $caller)['_status']);
        $ringing = $service->start($caller, $chatId, 'audio', $callerClient)['call']['id'];
        $settings->save('student', $callee, SettingsService::SCOPE_PRIVACY, [
            'allow_messages' => true, 'allow_calls' => false,
        ]);
        self::assertSame('ended', $service->act($callee, $ringing, $calleeClient, 'accept', [])['call']['state']);
        self::assertTrue((new MessageService())->sendMessage($message, $caller)['success']);

        $reverse = $service->start($callee, $chatId, 'audio', $calleeClient)['call']['id'];
        self::assertSame('ended', $service->act($callee, $reverse, $calleeClient, 'end', [])['call']['state']);
        $settings->save('student', $callee, SettingsService::SCOPE_PRIVACY, ['allow_calls' => true]);
        $active = $service->start($caller, $chatId, 'video', $callerClient)['call']['id'];
        $service->act($callee, $active, $calleeClient, 'accept', []);
        $service->act($caller, $active, $callerClient, 'signal', $signal);
        $settings->save('student', $callee, SettingsService::SCOPE_PRIVACY, ['allow_calls' => false]);
        $ended = $service->poll($callee, $active, $calleeClient, 0);
        self::assertSame('ended', $ended['call']['state']);
        self::assertSame([], $ended['signals']);
        self::assertSame([], $ended['ice_servers']);
        self::assertNull($service->poll($caller, 0, $callerClient, 0)['call']);
        $settings->save('student', $callee, SettingsService::SCOPE_PRIVACY, ['allow_messages' => false]);
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $service->start($caller, $chatId, 'audio', $callerClient);
    }

    public function testChatAndMessagesCreateUpdateEditAndDelete(): void
    {
        $this->envBackup = $this->setEnvValues([
            'CHAT_KEY_ALLOW_DEV_FALLBACK' => '1',
        ]);
        $admin = $this->createAdmin('admin');
        $student1 = $this->createStudent('chatedit1');
        $student2 = $this->createStudent('chatedit2');
        $adminChatId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$admin->id;
        $chatService = new ChatService();
        $messageService = new MessageService();

        $created = $chatService->createChat([
            'is_group' => 1,
            'title' => 'Crud Chat',
            'user_ids' => [(int)$student1->id, (int)$student2->id],
        ], $adminChatId);
        self::assertTrue($created['success'], json_encode($created, JSON_UNESCAPED_UNICODE));
        $chatId = (int)$created['chat_id'];
        $chat = Chat::findOne($chatId);
        self::assertNotNull($chat);
        self::assertSame('Crud Chat', $chat->title);

        $list = $chatService->listChats($adminChatId);
        self::assertTrue($list['success']);
        self::assertContains($chatId, array_column($list['chats'], 'id'));

        $updatedChat = $chatService->updateChat([
            'chat_id' => $chatId,
            'title' => 'Crud Chat Updated',
        ], $adminChatId);
        self::assertTrue($updatedChat['success'], json_encode($updatedChat, JSON_UNESCAPED_UNICODE));
        self::assertSame('Crud Chat Updated', $updatedChat['chat']['title']);
        self::assertSame('Crud Chat Updated', $updatedChat['chat']['name']);
        self::assertSame('Crud Chat Updated', Chat::findOne($chatId)->title);

        $memberUpdate = $chatService->updateChat([
            'chat_id' => $chatId,
            'title' => 'Member hack',
        ], (int)$student1->id);
        self::assertFalse($memberUpdate['success']);
        self::assertSame(403, (int)($memberUpdate['_status'] ?? 0));

        $emojiText = 'Привет 👩‍💻 👍🏽 🇺🇳 🩷 1️⃣';
        $sentAdmin = $messageService->sendMessage([
            'chat_id' => $chatId,
            'encrypted_text' => $emojiText,
        ], $adminChatId);
        self::assertTrue($sentAdmin['success'], json_encode($sentAdmin, JSON_UNESCAPED_UNICODE));
        $adminMessageId = (int)$sentAdmin['message']['id'];
        self::assertSame($emojiText, $sentAdmin['message']['text']);
        self::assertSame(trim($admin->first_name . ' ' . $admin->last_name), $sentAdmin['message']['sender_name']);
        self::assertSame($emojiText, Message::findOne($adminMessageId)->encrypted_text);
        $receivedMessages = $messageService->listMessages($chatId, (int)$student1->id)['messages'];
        self::assertSame($emojiText, $receivedMessages[0]['text']);
        self::assertSame($sentAdmin['message']['sender_name'], $receivedMessages[0]['sender_name']);

        $sentStudent = $messageService->sendMessage([
            'chat_id' => $chatId,
            'encrypted_text' => 'Student original message',
        ], (int)$student1->id);
        self::assertTrue($sentStudent['success'], json_encode($sentStudent, JSON_UNESCAPED_UNICODE));
        self::assertSame(trim($student1->first_name . ' ' . $student1->last_name), $sentStudent['message']['sender_name']);
        $studentMessageId = (int)$sentStudent['message']['id'];

        for ($i = 0; $i < 25; $i++) {
            $message = new Message([
                'chat_id' => $chatId,
                'sender_id' => (int)$student1->id,
                'encrypted_text' => 'Pagination fixture ' . $i,
                'type' => 'text',
                'media_url' => 'none',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            self::assertTrue($message->save(false));
        }
        self::assertCount(27, $messageService->listMessages($chatId, $adminChatId)['messages']);
        self::assertCount(26, $messageService->messagesAfter($chatId, $adminMessageId, $adminChatId)['messages']);
        self::assertCount(1, $messageService->listMessages($chatId, $adminChatId, 0, 0)['messages']);

        $editedEmojiText = 'Student edited message 🧑🏽‍🚀 🏳️‍🌈';
        $edited = $messageService->updateMessage([
            'message_id' => $studentMessageId,
            'content' => $editedEmojiText,
        ], (int)$student1->id);
        self::assertTrue($edited['success'], json_encode($edited, JSON_UNESCAPED_UNICODE));
        self::assertSame($editedEmojiText, $edited['message']['text']);
        $messageModel = Message::findOne($studentMessageId);
        self::assertSame($editedEmojiText, $messageModel->encrypted_text);
        self::assertSame('text', $messageModel->type);

        $foreignEdit = $messageService->updateMessage([
            'message_id' => $studentMessageId,
            'content' => 'Hacked',
        ], (int)$student2->id);
        self::assertFalse($foreignEdit['success']);
        self::assertSame(403, (int)($foreignEdit['_status'] ?? 0));

        $emptyEdit = $messageService->updateMessage([
            'message_id' => $studentMessageId,
            'content' => '   ',
        ], (int)$student1->id);
        self::assertFalse($emptyEdit['success']);

        $missingEdit = $messageService->updateMessage([
            'message_id' => 999999999,
            'content' => 'Missing',
        ], (int)$student1->id);
        self::assertFalse($missingEdit['success']);
        self::assertSame(404, (int)($missingEdit['_status'] ?? 0));

        $nonText = new Message([
            'chat_id' => $chatId,
            'sender_id' => (int)$student1->id,
            'encrypted_text' => 'image placeholder',
            'type' => 'image',
            'media_url' => 'none',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($nonText->save(false), json_encode($nonText->getErrors()));
        $nonTextEdit = $messageService->updateMessage([
            'message_id' => (int)$nonText->id,
            'content' => 'Not allowed',
        ], (int)$student1->id);
        self::assertFalse($nonTextEdit['success']);

        $deletedMessage = new Message([
            'chat_id' => $chatId,
            'sender_id' => (int)$student1->id,
            'encrypted_text' => 'deleted text',
            'type' => 'text',
            'media_url' => 'none',
            'created_at' => date('Y-m-d H:i:s'),
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($deletedMessage->save(false), json_encode($deletedMessage->getErrors()));
        $deletedEdit = $messageService->updateMessage([
            'message_id' => (int)$deletedMessage->id,
            'content' => 'Nope',
        ], (int)$student1->id);
        self::assertFalse($deletedEdit['success']);
        self::assertSame(404, (int)($deletedEdit['_status'] ?? 0));

        $foreignDelete = $messageService->deleteMessages([
            'chat_id' => $chatId,
            'message_ids' => [$studentMessageId],
        ], (int)$student2->id);
        self::assertFalse($foreignDelete['success']);
        self::assertSame(403, (int)($foreignDelete['_status'] ?? 0));

        $deleted = $messageService->deleteMessages([
            'chat_id' => $chatId,
            'message_ids' => [$studentMessageId],
        ], (int)$student1->id);
        self::assertTrue($deleted['success'], json_encode($deleted, JSON_UNESCAPED_UNICODE));
        self::assertSame(1, (int)$deleted['deletedCount']);
        self::assertNull(Message::findOne($studentMessageId));
        $updateAfterDelete = $messageService->updateMessage([
            'message_id' => $studentMessageId,
            'content' => 'After delete',
        ], (int)$student1->id);
        self::assertFalse($updateAfterDelete['success']);
        self::assertSame(404, (int)($updateAfterDelete['_status'] ?? 0));

        $editAdminMessage = $messageService->updateMessage([
            'message_id' => $adminMessageId,
            'text' => 'Admin edited via alias',
        ], $adminChatId);
        self::assertTrue($editAdminMessage['success'], json_encode($editAdminMessage, JSON_UNESCAPED_UNICODE));
        self::assertSame('Admin edited via alias', Message::findOne($adminMessageId)->encrypted_text);

        $this->setApiAuthContext($this->staffContextFor($admin));
        Yii::$app->request->setBodyParams(['content' => 'Controller edited message']);
        $messageController = new MessageController('functional', Yii::$app);
        $messageResponse = $messageController->actionUpdate($adminMessageId);
        self::assertTrue($messageResponse['success'], json_encode($messageResponse, JSON_UNESCAPED_UNICODE));
        self::assertSame('Controller edited message', Message::findOne($adminMessageId)->encrypted_text);
    }

    public function testParentInviteIsConsumedOnlyByCommittedRegistration(): void
    {
        $staff = $this->createAdmin('admin');
        $student = $this->createStudent('registration-invite');
        $code = 'INV-' . bin2hex(random_bytes(5));
        $invite = $this->createInviteFixture($staff, $student);
        $invite->token_hash = ParentInvites::hashCode($code);
        self::assertTrue($invite->save(false));

        $service = new ParentRegistrationService();
        $registration = [
            'first_name' => 'Invite', 'last_name' => 'Parent', 'password' => 'SecurePassword123!',
            'invite_code' => $code,
        ];
        $failed = $service->register($registration + ['email' => 'invalid-address']);
        self::assertFalse($failed['success']);
        $invite->refresh();
        self::assertSame(5, (int)$invite->attempts_left);
        self::assertNull($invite->consumed_at);

        $first = $service->register($registration + ['email' => 'first_' . bin2hex(random_bytes(5)) . '@functional.test']);
        self::assertTrue($first['success'], json_encode($first, JSON_UNESCAPED_UNICODE));
        $invite->refresh();
        self::assertSame((int)$first['parent_id'], (int)$invite->used_by);
        self::assertNotNull($invite->consumed_at);
        self::assertSame(4, (int)$invite->attempts_left);

        $replayEmail = 'replay_' . bin2hex(random_bytes(5)) . '@functional.test';
        $replay = $service->register($registration + ['email' => $replayEmail]);
        self::assertFalse($replay['success']);
        self::assertNull(Parents::findOne(['email' => $replayEmail]));
        self::assertSame(1, (int)ParentStudent::find()->where(['student_id' => (int)$student->id])->count());
        $invite->refresh();
        self::assertSame((int)$first['parent_id'], (int)$invite->used_by);
        self::assertSame(4, (int)$invite->attempts_left);
    }

    public function testParentFindChildRequiresProofAndReturnsOnlyInvitedChild(): void
    {
        $staff = $this->createAdmin('admin');
        $child = $this->createStudent('private-child');
        $this->createStudent('other-child');
        $code = 'INV-' . bin2hex(random_bytes(5));
        $invite = $this->createInviteFixture($staff, $child);
        $invite->token_hash = ParentInvites::hashCode($code);
        self::assertTrue($invite->save(false));

        $service = new ParentRegistrationService();
        self::assertSame(['success' => true, 'results' => []], $service->findChild('Functional'));
        self::assertSame(['success' => true, 'results' => []], $service->findChild('Functional', 'incorrect-code'));
        $found = $service->findChild('Functional', $code);
        self::assertTrue($found['success']);
        self::assertSame([(int)$child->id], array_column($found['results'], 'id'));
        self::assertSame(['success' => true, 'results' => []], $service->findChild('other-child', $code));
        $invite->refresh();
        self::assertSame(5, (int)$invite->attempts_left);
        self::assertNull($invite->consumed_at);

        $invite->revoked_at = date('Y-m-d H:i:s');
        self::assertTrue($invite->save(false));
        self::assertSame(['success' => true, 'results' => []], $service->findChild('Functional', $code));
    }

    public function testAttendanceGroupMetadataIsLimitedToStudentHistory(): void
    {
        $student = $this->createStudent('attendance-scope');
        $parent = $this->createParent('attendance-scope');
        $this->linkParentToStudent($parent, $student);
        $groupA = $this->createGroup('Own group');
        $groupB = $this->createGroup('Other group');
        $this->attachStudentToGroup($student, $groupA);
        $service = new ProfileService();

        $allowed = $service->studentAttendance($student, ['group_id' => (int)$groupA->id]);
        self::assertTrue($allowed['success']);
        self::assertSame((int)$groupA->id, (int)$allowed['group']['id']);
        $denied = $service->studentAttendance($student, ['group_id' => (int)$groupB->id]);
        self::assertFalse($denied['success']);
        self::assertSame(403, $denied['status']);
        self::assertArrayNotHasKey('group', $denied);

        $parentAllowed = $service->parentAttendance($parent, (int)$student->id, (int)$groupA->id);
        self::assertTrue($parentAllowed['success']);
        $parentDenied = $service->parentAttendance($parent, (int)$student->id, (int)$groupB->id);
        self::assertFalse($parentDenied['success']);
        self::assertSame(403, $parentDenied['status']);
    }

    public function testChatMediaRequiresActiveMembershipEvenForStaff(): void
    {
        $this->envBackup = $this->setEnvValues(['CHAT_KEY_ALLOW_DEV_FALLBACK' => '1']);
        $owner = $this->createAdmin('admin');
        $outsideAdmin = $this->createAdmin('admin');
        $outsideTutor = $this->createAdmin('tutor');
        $student = $this->createStudent('private-media');
        $ownerId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$owner->id;
        $chat = (new ChatService())->createChat(['is_group' => 0, 'user_ids' => [(int)$student->id]], $ownerId);
        self::assertTrue($chat['success']);
        $chatId = (int)$chat['chat_id'];
        $sent = (new MessageService())->sendMessage(['chat_id' => $chatId, 'encrypted_text' => 'Private attachment'], $ownerId);
        self::assertTrue($sent['success']);
        $asset = new MediaAsset([
            'owner_type' => 'staff', 'owner_id' => (int)$owner->id,
            'purpose' => MediaAsset::PURPOSE_CHAT_MESSAGE, 'storage_disk' => 'private',
            'storage_key' => 'test/' . bin2hex(random_bytes(12)), 'mime_type' => 'application/pdf',
            'size_bytes' => 10, 'checksum_sha256' => str_repeat('a', 64),
            'status' => MediaAsset::STATUS_ATTACHED, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($asset->save(false));
        $attachment = new MessageAttachment([
            'message_id' => (int)$sent['message']['id'], 'media_asset_id' => (int)$asset->id,
            'sort_order' => 0, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        self::assertTrue($attachment->save(false));

        $policy = new MediaAccessPolicy();
        $policy->assertCanDownloadAsset($this->staffContextFor($owner), $asset);
        $policy->assertCanDownloadAsset($this->studentContextFor($student), $asset);
        foreach ([$outsideAdmin, $outsideTutor] as $staff) {
            try {
                $policy->assertCanDownloadAsset($this->staffContextFor($staff), $asset);
                self::fail('Staff outside chat received private attachment.');
            } catch (ForbiddenHttpException $exception) {
                self::assertSame(403, $exception->statusCode);
            }
        }

        ChatParticipant::updateAll(['left_at' => date('Y-m-d H:i:s')], [
            'chat_id' => $chatId, 'participant_type' => 'staff', 'participant_id' => (int)$owner->id,
        ]);
        $this->expectException(ForbiddenHttpException::class);
        $policy->assertCanDownloadAsset($this->staffContextFor($owner), $asset);
    }

    public function testStudentDirectoryAndChatCreationRespectGroupScope(): void
    {
        $this->envBackup = $this->setEnvValues(['CHAT_KEY_ALLOW_DEV_FALLBACK' => '1']);
        $admin = $this->createAdmin('admin');
        $student = $this->createStudent('directory-viewer');
        $classmate = $this->createStudent('directory-classmate');
        $other = $this->createStudent('directory-other');
        $unassigned = $this->createStudent('directory-unassigned');
        $groupA = $this->createGroup('Directory Group A');
        $groupB = $this->createGroup('Directory Group B');
        $this->attachStudentToGroup($student, $groupA);
        $this->attachStudentToGroup($classmate, $groupA);
        $this->attachStudentToGroup($other, $groupB);
        $context = $this->studentContextFor($student);
        $directory = new ChatDirectoryService();
        $query = ['q' => 'directory-', 'role' => 'student', 'limit' => 100];
        $listed = $directory->listProfiles($context, $query);
        self::assertSame([(int)$classmate->id], array_column($listed['data'], 'id'));
        self::assertFalse($directory->profile($context, (int)$other->id)['success']);
        $chats = new ChatService();
        foreach ([$other, $unassigned] as $target) {
            $denied = $chats->createChat(['is_group' => 0, 'user_ids' => [(int)$target->id]], (int)$student->id);
            self::assertFalse($denied['success']);
            self::assertSame(403, $denied['_status']);
        }

        $staffId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$admin->id;
        $shared = $chats->createChat(['is_group' => 1, 'title' => 'Shared class chat', 'user_ids' => [(int)$student->id, (int)$other->id]], $staffId);
        self::assertTrue($shared['success']);
        $ids = array_column($directory->listProfiles($context, $query)['data'], 'id');
        self::assertEqualsCanonicalizing([(int)$classmate->id, (int)$other->id], $ids);
        self::assertTrue($directory->profile($context, (int)$other->id)['success']);
    }

    public function testDirectChatIsReusedInBothDirectionsAndGroupIsIndependent(): void
    {
        $this->envBackup = $this->setEnvValues(['CHAT_KEY_ALLOW_DEV_FALLBACK' => '1']);
        $first = $this->createStudent('dialog-first');
        $second = $this->createStudent('dialog-second');
        $classmate = $this->createStudent('dialog-classmate');
        $outsider = $this->createStudent('dialog-outsider');
        $group = $this->createGroup('Dialogue group');
        $this->attachStudentToGroup($first, $group);
        $this->attachStudentToGroup($second, $group);
        $this->attachStudentToGroup($classmate, $group);
        $firstId = (int)$first->id;
        $secondId = (int)$second->id;

        $service = new ChatService();
        $initial = $service->createChat(['is_group' => 0, 'user_ids' => [$secondId]], $firstId);
        self::assertTrue($initial['success']);
        self::assertFalse($initial['existing']);
        $reversed = $service->createChat(['is_group' => 0, 'user_ids' => [$firstId]], $secondId);
        self::assertTrue($reversed['success']);
        self::assertTrue($reversed['existing']);
        self::assertSame($initial['chat_id'], $reversed['chat_id']);
        $participants = new ChatParticipantService();
        self::assertSame(2, $participants->activeParticipantCount((int)$initial['chat_id']));

        $groupChat = $service->createChat(['is_group' => 1, 'title' => 'Independent group', 'user_ids' => [$secondId]], $firstId);
        self::assertTrue($groupChat['success']);
        self::assertNotSame($initial['chat_id'], $groupChat['chat_id']);
        $groupId = (int)$groupChat['chat_id'];
        $messages = new MessageService();
        self::assertTrue($messages->listMessages($groupId, $secondId)['success']);
        self::assertFalse($messages->listMessages($groupId, (int)$outsider->id)['success']);
        self::assertFalse($service->assignParticipants(['chat_id' => $groupId, 'user_ids' => [(int)$classmate->id]], $secondId)['success']);
        self::assertFalse($service->assignParticipants(['chat_id' => $groupId, 'user_ids' => [(int)$outsider->id]], $firstId)['success']);
        $added = $service->assignParticipants(['chat_id' => $groupId, 'user_ids' => [(int)$classmate->id]], $firstId);
        self::assertTrue($added['success']);
        self::assertSame(3, $participants->activeParticipantCount($groupId));
    }

    public function testGroupParticipantLimitAndRepeatedInvitation(): void
    {
        $this->envBackup = $this->setEnvValues(['CHAT_KEY_ALLOW_DEV_FALLBACK' => '1']);
        $staff = $this->createAdmin('admin');
        $staffId = ChatParticipantService::ADMIN_CHAT_ID_OFFSET + (int)$staff->id;
        $students = [];
        for ($i = 0; $i < 50; $i++) {
            $email = 'limit_' . bin2hex(random_bytes(5)) . '@functional.test';
            $student = new Users([
                'first_name' => 'Test', 'last_name' => 'Group limit', 'email' => $email,
                'email_normalized' => $email, 'password' => $staff->password, 'status' => 'active', 'contract' => 'yes',
            ]);
            self::assertTrue($student->save(false));
            $students[] = (int)$student->id;
        }
        $service = new ChatService();
        $created = $service->createChat(['is_group' => 1, 'title' => 'Limit test', 'user_ids' => array_slice($students, 0, 48)], $staffId);
        self::assertTrue($created['success']);
        $chatId = (int)$created['chat_id'];
        $participants = new ChatParticipantService();
        self::assertSame(49, $participants->activeParticipantCount($chatId));
        $last = $service->assignParticipants(['chat_id' => $chatId, 'user_ids' => [$students[48]]], $staffId);
        self::assertTrue($last['success']);
        self::assertSame(1, $last['addedCount']);
        $retry = $service->assignParticipants(['chat_id' => $chatId, 'user_ids' => [$students[48]]], $staffId);
        self::assertTrue($retry['success']);
        self::assertSame(0, $retry['addedCount']);
        $rejected = $service->assignParticipants(['chat_id' => $chatId, 'user_ids' => [$students[49]]], $staffId);
        self::assertFalse($rejected['success']);
        self::assertSame(403, $rejected['_status']);
        self::assertSame(50, $participants->activeParticipantCount($chatId));
    }

    private function createInviteFixture(Admins $creator, Users $student, array $attributes = []): ParentInvites
    {
        $invite = new ParentInvites();
        $invite->setScenario(ParentInvites::SCENARIO_GENERATE);
        $invite->token_hash = hash('sha256', random_bytes(32));
        $invite->student_id = (int)$student->id;
        $invite->created_by = (int)$creator->id;
        $invite->attempts_left = 5;
        $invite->expires_at = $attributes['expires_at'] ?? date('Y-m-d H:i:s', time() + 86400);
        if (array_key_exists('revoked_at', $attributes)) {
            $invite->revoked_at = $attributes['revoked_at'];
        }
        if (array_key_exists('used_by', $attributes)) {
            $invite->used_by = $attributes['used_by'];
        }
        if (array_key_exists('used_at', $attributes)) {
            $invite->used_at = $attributes['used_at'];
        }
        if (array_key_exists('consumed_at', $attributes)) {
            $invite->consumed_at = $attributes['consumed_at'];
        }
        self::assertTrue($invite->save(false), json_encode($invite->getErrors()));

        return $invite;
    }
}
