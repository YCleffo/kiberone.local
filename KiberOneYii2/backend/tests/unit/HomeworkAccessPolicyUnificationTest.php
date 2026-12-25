<?php

namespace backend\tests\unit;

use app\models\Admins;
use app\models\GroupModule;
use app\models\Groups;
use app\models\Homework;
use app\models\Lesson;
use app\models\Module;
use backend\policies\HomeworkAccessPolicy;
use backend\services\homework\HomeworkService;
use PHPUnit\Framework\TestCase;
use yii\web\ForbiddenHttpException;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

/**
 * Единая политика доступа к ДЗ: контроллер и HomeworkService применяют
 * одно правило — админ, автор задания или куратор его группы.
 */
final class HomeworkAccessPolicyUnificationTest extends TestCase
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

    public function testPolicyUnifiesCuratorAuthorAndAdminAccess(): void
    {
        $author = $this->createAdmin('tutor');
        $curator = $this->createAdmin('tutor');
        $outsider = $this->createAdmin('tutor');
        $admin = $this->createAdmin('admin');

        $groupA = $this->createGroup('PolicyA');
        $groupB = $this->createGroup('PolicyB');
        $this->linkTutorToGroup($curator, $groupA);

        $homeworkA = $this->createHomeworkForGroup($author, $groupA);
        $homeworkB = $this->createHomeworkForGroup($author, $groupB);

        $policy = new HomeworkAccessPolicy();

        // Администратор управляет любым заданием.
        self::assertTrue($policy->canStaffManage($admin, $homeworkA));
        self::assertTrue($policy->canStaffManage($admin, $homeworkB));
        $policy->assertStaffCanManage($this->staffContextFor($admin), $homeworkA);

        // Автор управляет своим заданием, даже если он не куратор группы.
        self::assertTrue($policy->canStaffManage($author, $homeworkA));
        $policy->assertStaffCanManage($this->staffContextFor($author), $homeworkA);

        // Куратор управляет заданиями своей группы.
        self::assertTrue($policy->canStaffManage($curator, $homeworkA));
        $policy->assertStaffCanManage($this->staffContextFor($curator), $homeworkA);

        // Сторонний tutor не получает доступ к чужому заданию.
        self::assertFalse($policy->canStaffManage($outsider, $homeworkA));
        try {
            $policy->assertStaffCanManage($this->staffContextFor($outsider), $homeworkA);
            self::fail('Сторонний tutor не должен получать доступ к чужому заданию.');
        } catch (ForbiddenHttpException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }
    }

    public function testListForStaffUsesTheSamePolicyScope(): void
    {
        $author = $this->createAdmin('tutor');
        $curator = $this->createAdmin('tutor');
        $outsider = $this->createAdmin('tutor');
        $admin = $this->createAdmin('admin');

        $groupA = $this->createGroup('PolicyScopeA');
        $groupB = $this->createGroup('PolicyScopeB');
        $this->linkTutorToGroup($curator, $groupA);

        $homeworkA = $this->createHomeworkForGroup($author, $groupA);
        $homeworkB = $this->createHomeworkForGroup($author, $groupB);
        $service = new HomeworkService();

        // Куратор видит задание своей группы, хотя оно не его.
        $curatorIds = $this->homeworkIds($service->listForStaff((int)$curator->id, false, []));
        self::assertContains((int)$homeworkA->id, $curatorIds);
        self::assertNotContains((int)$homeworkB->id, $curatorIds);

        // Автор видит своё задание, но не чужое задание той же группы.
        $authorIds = $this->homeworkIds($service->listForStaff((int)$author->id, false, []));
        self::assertContains((int)$homeworkA->id, $authorIds);
        self::assertContains((int)$homeworkB->id, $authorIds);

        // Сторонний tutor не видит задания чужих групп.
        $outsiderIds = $this->homeworkIds($service->listForStaff((int)$outsider->id, false, []));
        self::assertNotContains((int)$homeworkA->id, $outsiderIds);
        self::assertNotContains((int)$homeworkB->id, $outsiderIds);

        // Администратор видит все задания.
        $adminIds = $this->homeworkIds($service->listForStaff((int)$admin->id, true, []));
        self::assertContains((int)$homeworkA->id, $adminIds);
        self::assertContains((int)$homeworkB->id, $adminIds);
    }

    /**
     * @return array<int,int>
     */
    private function homeworkIds(array $items): array
    {
        return array_map(static fn (array $item): int => (int)($item['id'] ?? 0), $items);
    }

    private function createHomeworkForGroup(Admins $author, Groups $group): Homework
    {
        $module = new Module(['name' => 'Policy Module ' . bin2hex(random_bytes(4)), 'lessons_count' => 1]);
        self::assertTrue($module->save(false), json_encode($module->getErrors(), JSON_UNESCAPED_UNICODE));

        $groupModule = new GroupModule([
            'group_id' => (int)$group->id,
            'module_id' => (int)$module->id,
            'position' => 1,
            'status' => GroupModule::STATUS_ACTIVE,
        ]);
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors(), JSON_UNESCAPED_UNICODE));

        $lesson = new Lesson([
            'group_module_id' => (int)$groupModule->id,
            'lesson_number' => 1,
            'starts_at' => '2026-10-01 10:00:00',
            'tutor_id' => (int)$author->id,
            'status' => Lesson::STATUS_SCHEDULED,
        ]);
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors(), JSON_UNESCAPED_UNICODE));

        $homework = new Homework([
            'lesson_id' => (int)$lesson->id,
            'author_id' => (int)$author->id,
            'title' => 'Policy HW ' . bin2hex(random_bytes(4)),
            'description' => 'Задание для проверки политики доступа.',
        ]);
        self::assertTrue($homework->save(false), json_encode($homework->getErrors(), JSON_UNESCAPED_UNICODE));

        return $homework;
    }
}