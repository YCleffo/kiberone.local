<?php

namespace backend\tests\unit;

use app\models\ApiSession;
use app\models\MediaAsset;
use backend\controllers\api\v1\AuthController;
use backend\controllers\api\v1\HealthController;
use backend\controllers\api\v1\chat\ChatController;
use backend\controllers\api\v1\media\MediaController;
use backend\controllers\api\v1\parent\ChildrenController as ParentChildrenController;
use backend\controllers\api\v1\parent\HomeworkController as ParentHomeworkController;
use backend\controllers\api\v1\parent\ProgressController as ParentProgressController;
use backend\controllers\api\v1\staff\AuditEventsController;
use backend\controllers\api\v1\staff\BulkController;
use backend\controllers\api\v1\staff\GroupsController;
use backend\controllers\api\v1\staff\ModulesController;
use backend\controllers\api\v1\staff\TasksController;
use backend\controllers\api\v1\staff\UsersController;
use backend\controllers\api\v1\student\HomeworkController as StudentHomeworkController;
use backend\controllers\api\v1\student\ProgressController as StudentProgressController;
use backend\controllers\api\v1\student\TypingResultsController;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

final class RoleAccessContractMatrixTest extends TestCase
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

    public function testGuestReceives401OnProtectedEndpointsAndCanReadHealth(): void
    {
        $health = $this->runEndpoint(HealthController::class, 'index');
        self::assertSame(200, $health['status']);
        self::assertTrue($health['body']['success'] ?? false);

        $cases = [
            [TasksController::class, 'birthdays'],
            [StudentHomeworkController::class, 'index'],
            [ParentChildrenController::class, 'index'],
            [ChatController::class, 'index'],
            [AuthController::class, 'me'],
        ];
        foreach ($cases as [$controllerClass, $actionId]) {
            $response = $this->runEndpoint($controllerClass, $actionId);
            self::assertSame(401, $response['status'], $controllerClass . '::' . $actionId);
            self::assertFalse($response['body']['success'] ?? true);
            self::assertSame('unauthorized', $response['body']['error']['code'] ?? null);
        }
    }

    public function testStudentAccessIsLimitedToOwnStudentEndpoints(): void
    {
        $student = $this->createStudent('matrixstudent');
        $group = $this->createGroup('MatrixStudentGroup');
        $this->attachStudentToGroup($student, $group);

        $token = $this->issueToken('student', (int)$student->id);

        $homeworks = $this->runEndpoint(StudentHomeworkController::class, 'index', [], [], [], $token);
        self::assertSame(200, $homeworks['status']);
        self::assertTrue($homeworks['body']['success'] ?? false);

        $progress = $this->runEndpoint(StudentProgressController::class, 'index', [], [], [], $token);
        self::assertSame(200, $progress['status']);
        self::assertTrue($progress['body']['success'] ?? false);

        $typing = $this->runEndpoint(TypingResultsController::class, 'index', [], [], [], $token);
        self::assertSame(200, $typing['status']);
        self::assertTrue($typing['body']['success'] ?? false);

        $staffEndpoint = $this->runEndpoint(TasksController::class, 'birthdays', [], [], [], $token);
        self::assertSame(403, $staffEndpoint['status']);
        self::assertSame('actor-type-denied', $staffEndpoint['body']['error']['code'] ?? null);

        $staffUsers = $this->runEndpoint(UsersController::class, 'index', [], [], [], $token);
        self::assertSame(403, $staffUsers['status']);
        self::assertSame('actor-type-denied', $staffUsers['body']['error']['code'] ?? null);

        $parentEndpoint = $this->runEndpoint(ParentChildrenController::class, 'index', [], [], [], $token);
        self::assertSame(403, $parentEndpoint['status']);
        self::assertFalse($parentEndpoint['body']['success'] ?? true);
    }

    public function testParentRequiresApprovalAndCanOnlyAccessOwnChildren(): void
    {
        $parent = $this->createParent('matrixparent');
        $pendingParent = $this->createParent('matrixpending');
        $pendingParent->status = 'pending';
        $pendingParent->save(false);

        $ownChild = $this->createStudent('matrixchildown');
        $otherChild = $this->createStudent('matrixchildother');
        $group = $this->createGroup('MatrixParentGroup');
        $this->attachStudentToGroup($ownChild, $group);
        $this->attachStudentToGroup($otherChild, $group);
        $this->linkParentToStudent($parent, $ownChild);
        $this->linkParentToStudent($pendingParent, $ownChild);

        $token = $this->issueToken('parent', (int)$parent->id);

        $children = $this->runEndpoint(ParentChildrenController::class, 'index', [], [], [], $token);
        self::assertSame(200, $children['status']);
        self::assertTrue($children['body']['success'] ?? false);
        $childrenData = $children['body']['data']['children'] ?? $children['body']['children'] ?? [];
        $childIds = array_map('intval', array_column($childrenData, 'id'));
        self::assertContains((int)$ownChild->id, $childIds);
        self::assertNotContains((int)$otherChild->id, $childIds);

        $ownHomework = $this->runEndpoint(
            ParentHomeworkController::class,
            'index',
            [],
            ['student_id' => (int)$ownChild->id],
            [],
            $token
        );
        self::assertSame(200, $ownHomework['status']);
        self::assertTrue($ownHomework['body']['success'] ?? false);

        $otherHomework = $this->runEndpoint(
            ParentHomeworkController::class,
            'index',
            [],
            ['student_id' => (int)$otherChild->id],
            [],
            $token
        );
        self::assertSame(403, $otherHomework['status']);
        self::assertFalse($otherHomework['body']['success'] ?? true);

        $ownProgress = $this->runEndpoint(
            ParentProgressController::class,
            'index',
            [],
            ['studentId' => (int)$ownChild->id],
            [],
            $token
        );
        self::assertSame(200, $ownProgress['status']);
        self::assertTrue($ownProgress['body']['success'] ?? false);

        $otherProgress = $this->runEndpoint(
            ParentProgressController::class,
            'index',
            [],
            ['studentId' => (int)$otherChild->id],
            [],
            $token
        );
        self::assertSame(403, $otherProgress['status']);
        self::assertFalse($otherProgress['body']['success'] ?? true);

        $staffEndpoint = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $token);
        self::assertSame(403, $staffEndpoint['status']);
        self::assertSame('actor-type-denied', $staffEndpoint['body']['error']['code'] ?? null);

        $studentEndpoint = $this->runEndpoint(StudentHomeworkController::class, 'index', [], [], [], $token);
        self::assertSame(403, $studentEndpoint['status']);
        self::assertFalse($studentEndpoint['body']['success'] ?? true);

        $pendingToken = $this->issueToken('parent', (int)$pendingParent->id);
        $pendingChildren = $this->runEndpoint(ParentChildrenController::class, 'index', [], [], [], $pendingToken);
        self::assertSame(403, $pendingChildren['status']);
        self::assertSame('forbidden', $pendingChildren['body']['error']['code'] ?? null);

        $pendingProgress = $this->runEndpoint(
            ParentProgressController::class,
            'index',
            [],
            ['studentId' => (int)$ownChild->id],
            [],
            $pendingToken
        );
        self::assertSame(403, $pendingProgress['status']);
    }

    public function testAdminTutorAssistantScopingAndAdministrativeRestrictions(): void
    {
        $admin = $this->createAdmin('admin');
        $tutor = $this->createAdmin('tutor');
        $assistant = $this->createAdmin('assistant');
        $unknownRole = $this->createAdmin('manager');

        $groupA = $this->createGroup('MatrixGroupA');
        $groupB = $this->createGroup('MatrixGroupB');
        $this->linkTutorToGroup($tutor, $groupA);
        $this->linkTutorToGroup($assistant, $groupA);

        $studentA = $this->createStudent('matrixa');
        $studentA->birthdate = '2008-03-15';
        $studentA->save(false);
        $studentB = $this->createStudent('matrixb');
        $studentB->birthdate = '2008-07-20';
        $studentB->save(false);
        $this->attachStudentToGroup($studentA, $groupA);
        $this->attachStudentToGroup($studentB, $groupB);

        $adminToken = $this->issueToken('staff', (int)$admin->id);
        $tutorToken = $this->issueToken('staff', (int)$tutor->id);
        $assistantToken = $this->issueToken('staff', (int)$assistant->id);
        $unknownToken = $this->issueToken('staff', (int)$unknownRole->id);

        $adminGroups = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $adminToken);
        self::assertSame(200, $adminGroups['status']);
        $adminGroupIds = $this->groupIdsFromResponse($adminGroups['body']);
        self::assertContains((int)$groupA->id, $adminGroupIds);
        self::assertContains((int)$groupB->id, $adminGroupIds);

        $adminStaff = $this->runEndpoint(UsersController::class, 'staff-list', [], [], [], $adminToken);
        self::assertSame(200, $adminStaff['status']);
        self::assertTrue($adminStaff['body']['success'] ?? false);

        $adminAudit = $this->runEndpoint(AuditEventsController::class, 'index', [], [], [], $adminToken);
        self::assertSame(200, $adminAudit['status']);
        self::assertTrue($adminAudit['body']['success'] ?? false);

        $tutorGroups = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $tutorToken);
        self::assertSame(200, $tutorGroups['status']);
        $tutorGroupIds = $this->groupIdsFromResponse($tutorGroups['body']);
        self::assertContains((int)$groupA->id, $tutorGroupIds);
        self::assertNotContains((int)$groupB->id, $tutorGroupIds);

        $assistantGroups = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $assistantToken);
        self::assertSame(200, $assistantGroups['status']);
        $assistantGroupIds = $this->groupIdsFromResponse($assistantGroups['body']);
        self::assertContains((int)$groupA->id, $assistantGroupIds);
        self::assertNotContains((int)$groupB->id, $assistantGroupIds);

        $birthdayQuery = ['start_date' => '2026-01-01', 'end_date' => '2026-12-31'];
        $adminBirthdays = $this->runEndpoint(TasksController::class, 'birthdays', [], $birthdayQuery, [], $adminToken);
        self::assertSame(200, $adminBirthdays['status']);
        $adminBirthdayIds = array_map('intval', array_column($adminBirthdays['body']['tasks'] ?? [], 'user_id'));
        self::assertContains((int)$studentA->id, $adminBirthdayIds);
        self::assertContains((int)$studentB->id, $adminBirthdayIds);

        $tutorBirthdays = $this->runEndpoint(TasksController::class, 'birthdays', [], $birthdayQuery, [], $tutorToken);
        self::assertSame(200, $tutorBirthdays['status']);
        $tutorBirthdayIds = array_map('intval', array_column($tutorBirthdays['body']['tasks'] ?? [], 'user_id'));
        self::assertContains((int)$studentA->id, $tutorBirthdayIds);
        self::assertNotContains((int)$studentB->id, $tutorBirthdayIds);

        $assistantBirthdays = $this->runEndpoint(TasksController::class, 'birthdays', [], $birthdayQuery, [], $assistantToken);
        self::assertSame(200, $assistantBirthdays['status']);
        $assistantBirthdayIds = array_map('intval', array_column($assistantBirthdays['body']['tasks'] ?? [], 'user_id'));
        self::assertContains((int)$studentA->id, $assistantBirthdayIds);
        self::assertNotContains((int)$studentB->id, $assistantBirthdayIds);

        // Admin-only mutations: tutors and assistants are rejected with 403 forbidden.
        $forbiddenMutations = [
            [GroupsController::class, 'create', [], [], ['name' => 'Forbidden group'], $tutorToken],
            [GroupsController::class, 'create', [], [], ['name' => 'Forbidden group'], $assistantToken],
            [ModulesController::class, 'create', [], [], ['name' => 'Forbidden module', 'lessons_count' => 1], $tutorToken],
            [AuditEventsController::class, 'index', [], [], [], $tutorToken],
            [UsersController::class, 'staff-list', [], [], [], $assistantToken],
            [BulkController::class, 'import-students', [], [], ['dry_run' => true], $tutorToken],
            [BulkController::class, 'reset-passwords', [], [], ['student_ids' => []], $assistantToken],
        ];
        foreach ($forbiddenMutations as [$controllerClass, $actionId, $params, $get, $post, $token]) {
            $response = $this->runEndpoint($controllerClass, $actionId, $params, $get, $post, $token);
            self::assertSame(403, $response['status'], $controllerClass . '::' . $actionId);
            self::assertFalse($response['body']['success'] ?? true);
            self::assertSame('forbidden', $response['body']['error']['code'] ?? null);
        }

        // Tutor can create students only in assigned groups; assistant cannot create students at all.
        $tutorCreateOtherGroup = $this->runEndpoint(
            UsersController::class,
            'create',
            [],
            [],
            [
                'first_name' => 'Denied',
                'last_name' => 'Student',
                'group_id' => (int)$groupB->id,
            ],
            $tutorToken
        );
        self::assertFalse($tutorCreateOtherGroup['body']['success'] ?? true);
        self::assertSame(403, $tutorCreateOtherGroup['status']);

        $assistantCreate = $this->runEndpoint(
            UsersController::class,
            'create',
            [],
            [],
            [
                'first_name' => 'Denied',
                'last_name' => 'AssistantStudent',
                'group_id' => (int)$groupA->id,
            ],
            $assistantToken
        );
        self::assertFalse($assistantCreate['body']['success'] ?? true);
        self::assertSame(403, $assistantCreate['status']);

        // Staff without a domain role is rejected by BaseStaffApiController.
        $unknown = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $unknownToken);
        self::assertSame(403, $unknown['status']);
        self::assertSame('role-denied', $unknown['body']['error']['code'] ?? null);
    }

    public function testLegacyAssistantHasTheSameWebAndApiPermissionsAndCanonicalRole(): void
    {
        $assistant = $this->createAdmin('Помощник');
        $allowed = $this->createGroup('LegacyAssistantAllowed');
        $denied = $this->createGroup('LegacyAssistantDenied');
        $this->linkTutorToGroup($assistant, $allowed);
        Yii::$app->user->setIdentity($assistant);
        self::assertTrue(\backend\components\AuthComponent::isAssistant());
        self::assertFalse(\backend\components\AuthComponent::isTutor());
        self::assertFalse(\backend\components\AuthComponent::isAdmin());
        self::assertSame('assistant', \backend\serializers\AccountSerializer::serialize('staff', $assistant)['role']);
        $token = $this->issueToken('staff', (int)$assistant->id);
        $response = $this->runEndpoint(GroupsController::class, 'index', [], [], [], $token);
        self::assertSame(200, $response['status']);
        $ids = $this->groupIdsFromResponse($response['body']);
        self::assertContains((int)$allowed->id, $ids);
        self::assertNotContains((int)$denied->id, $ids);
        $restricted = $this->runEndpoint(AuditEventsController::class, 'index', [], [], [], $token);
        self::assertSame(403, $restricted['status']);
    }

    /**
     * Аутентифицированная выдача медиа: анонимный запрос отклоняется 401.
     */
    public function testMediaDownloadRouteRequiresAuthentication(): void
    {
        $asset = $this->createMediaAsset();

        $response = $this->runEndpoint(MediaController::class, 'download', ['id' => (int)$asset->id]);

        self::assertSame(401, $response['status']);
        self::assertFalse($response['body']['success'] ?? true);
        self::assertSame('unauthorized', $response['body']['error']['code'] ?? null);
    }

    /**
     * Аутентифицированный пользователь без права доступа к медиа получает 403
     * при просроченном или чужом (невалидном) тикете.
     */
    public function testMediaDownloadForbidsExpiredOrForeignTicketWithoutAccess(): void
    {
        $previousEnv = $this->setEnvValues(['MEDIA_DOWNLOAD_SIGNING_KEY' => 'FunctionalMediaDownloadSignKey']);
        try {
            $asset = $this->createMediaAsset();
            $student = $this->createStudent('mediadownload');
            $token = $this->issueToken('student', (int)$student->id);

            $expired = $this->runEndpoint(
                MediaController::class,
                'download',
                ['id' => (int)$asset->id],
                ['expires' => (string)(time() - 120), 'ticket' => 'expired-ticket'],
                [],
                $token
            );
            self::assertSame(403, $expired['status']);

            $foreign = $this->runEndpoint(
                MediaController::class,
                'download',
                ['id' => (int)$asset->id],
                ['expires' => (string)(time() + 600), 'ticket' => str_repeat('0', 64)],
                [],
                $token
            );
            self::assertSame(403, $foreign['status']);
        } finally {
            $this->restoreEnvValues($previousEnv);
        }
    }

    private function createMediaAsset(): MediaAsset
    {
        $asset = new MediaAsset();
        $asset->owner_type = MediaAsset::OWNER_SYSTEM;
        $asset->owner_id = 1;
        $asset->purpose = MediaAsset::PURPOSE_CHAT_MESSAGE;
        $asset->storage_disk = 'private';
        $asset->storage_key = 'functional/media-' . bin2hex(random_bytes(8)) . '.bin';
        $asset->mime_type = 'application/octet-stream';
        $asset->size_bytes = 16;
        $asset->checksum_sha256 = str_repeat('a', 64);
        $asset->status = MediaAsset::STATUS_UPLOADED;
        $asset->created_at = date('Y-m-d H:i:s');
        self::assertTrue($asset->save(false), json_encode($asset->getErrors(), JSON_UNESCAPED_UNICODE));

        return $asset;
    }

    private function issueToken(string $actorType, int $actorId): string
    {
        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $session = new ApiSession([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'token_hash' => hash('sha256', $token),
            'created_at' => $now,
            'last_used_at' => $now,
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        ]);
        self::assertTrue($session->save(false), json_encode($session->getErrors(), JSON_UNESCAPED_UNICODE));

        return $token;
    }

    /**
     * @param array<string,mixed> $params
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @return array{status: int, body: array<string,mixed>}
     */
    private function runEndpoint(
        string $controllerClass,
        string $actionId,
        array $params = [],
        array $get = [],
        array $post = [],
        ?string $token = null
    ): array {
        $this->resetFunctionalState();

        if ($token !== null) {
            $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
            Yii::$app->request->headers->set('Authorization', 'Bearer ' . $token);
        }
        if ($get !== []) {
            $_GET = $get;
            $_REQUEST = array_merge($_GET, $_REQUEST);
            Yii::$app->request->setQueryParams($get);
        }
        $method = $post !== [] ? 'POST' : 'GET';
        $_SERVER['REQUEST_METHOD'] = $method;
        if ($post !== []) {
            $_POST = $post;
            Yii::$app->request->setBodyParams($post);
        }

        $controller = new $controllerClass('matrix', Yii::$app);
        $result = $controller->runAction($actionId, $params);
        $body = Yii::$app->response->data;
        if (!is_array($body) && is_array($result)) {
            $body = $result;
        }

        return [
            'status' => (int)Yii::$app->response->statusCode,
            'body' => is_array($body) ? $body : [],
        ];
    }

    /**
     * @param array<string,mixed> $body
     * @return int[]
     */
    private function groupIdsFromResponse(array $body): array
    {
        $rows =
            $body['data']['data'] ??
            $body['data']['groups'] ??
            $body['groups'] ??
            $body['data'] ??
            $body['data']['items'] ??
            [];
        if (!is_array($rows)) {
            return [];
        }
        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row) && array_key_exists('id', $row)) {
                $ids[] = (int)$row['id'];
            } elseif (is_numeric($row)) {
                $ids[] = (int)$row;
            }
        }

        return $ids;
    }
}
