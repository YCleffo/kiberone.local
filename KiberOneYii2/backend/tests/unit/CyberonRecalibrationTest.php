<?php

namespace backend\tests\unit;

use app\models\Attendance;
use app\models\CyberonRecalibration;
use app\models\GroupModule;
use app\models\Lesson;
use app\models\Module;
use backend\serializers\StaffDomainSerializer;
use backend\services\attendance\AttendanceRecordsService;
use backend\services\parent\ParentChildrenService;
use backend\services\profile\ProfileService;
use backend\services\staff\StaffApiService;
use backend\services\students\CyberonRecalibrationService;
use PHPUnit\Framework\TestCase;
use Yii;

require_once __DIR__ . '/Support/FunctionalDbTestSupport.php';

/**
 * Перепись киберонов: прежние записи посещаемости теряют вес в балансе,
 * история сохраняется, отсчёт за занятия идёт от новой переписи.
 */
final class CyberonRecalibrationTest extends TestCase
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

    private function createLesson(): int
    {
        $group = $this->createGroup('RecalGroup');
        $module = new Module();
        $module->name = 'RecalModule';
        self::assertTrue($module->save(false), json_encode($module->getErrors(), JSON_UNESCAPED_UNICODE));
        $groupModule = new GroupModule();
        $groupModule->group_id = (int)$group->id;
        $groupModule->module_id = (int)$module->id;
        self::assertTrue($groupModule->save(false), json_encode($groupModule->getErrors(), JSON_UNESCAPED_UNICODE));
        $lesson = new Lesson();
        $lesson->group_module_id = (int)$groupModule->id;
        $lesson->lesson_number = 1;
        $lesson->starts_at = date('Y-m-d H:i:s');
        self::assertTrue($lesson->save(false), json_encode($lesson->getErrors(), JSON_UNESCAPED_UNICODE));

        return (int)$lesson->id;
    }

    private function insertAttendance(int $studentId, int $cyberon): void
    {
        $now = date('Y-m-d H:i:s');
        Yii::$app->db->createCommand()->insert('attendance', [
            'lesson_id' => $this->createLesson(),
            'student_id' => $studentId,
            'status' => Attendance::STATUS_PRESENT,
            'cyberon' => $cyberon,
            'additional_cyberon' => 0,
            'penalty' => 0,
            'penalty_count' => 0,
            'restorative' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ])->execute();
    }

    private function cyberons(int $studentId): int
    {
        return AttendanceRecordsService::metricsForUsers([$studentId])[$studentId]['cyberons'] ?? -1;
    }

    public function testRecalibrationZeroesPreviousWeightAndKeepsHistory(): void
    {
        $staff = $this->createAdmin('admin');
        $student = $this->createStudent('recal');
        $this->insertAttendance((int)$student->id, 5);
        $this->insertAttendance((int)$student->id, 7);
        self::assertSame(12, $this->cyberons((int)$student->id));

        self::assertTrue((new CyberonRecalibrationService())->recalibrate((int)$student->id, 4, (int)$staff->id));
        self::assertSame(4, $this->cyberons((int)$student->id));

        $records = Attendance::find()->where(['student_id' => $student->id])->all();
        self::assertCount(2, $records, 'История посещаемости не удаляется переписью.');
        foreach ($records as $record) {
            self::assertSame(0, (int)$record->counts_in_balance, 'Запись без переписи не сохраняет вес в балансе.');
        }

        $this->insertAttendance((int)$student->id, 3);
        self::assertSame(7, $this->cyberons((int)$student->id), 'Новые занятия считаются от переписи.');

        self::assertTrue((new CyberonRecalibrationService())->recalibrate((int)$student->id, 10, (int)$staff->id));
        self::assertSame(10, $this->cyberons((int)$student->id));
        $this->insertAttendance((int)$student->id, 2);
        self::assertSame(12, $this->cyberons((int)$student->id));

        $record = Attendance::find()->where(['student_id' => $student->id])->all();
        self::assertCount(4, $record);
        $serialized = StaffDomainSerializer::attendance($record[0]);
        self::assertArrayHasKey('counts_in_balance', $serialized);
    }

    public function testUpdateStudentAppliesRecalibrationAndValidatesValue(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('recalEndpoint');
        $this->insertAttendance((int)$student->id, 9);
        self::assertSame(9, $this->cyberons((int)$student->id));

        $result = (new StaffApiService())->updateStudent($actor, (int)$student->id, [
            'cyberon_recalibration' => 6,
        ]);
        self::assertTrue($result['success'] ?? false, json_encode($result, JSON_UNESCAPED_UNICODE));
        self::assertSame(6, $this->cyberons((int)$student->id));

        $invalid = (new StaffApiService())->updateStudent($actor, (int)$student->id, [
            'cyberon_recalibration' => 'abc',
        ]);
        self::assertFalse($invalid['success'] ?? true);
        self::assertSame(422, (int)($invalid['status'] ?? 0));
        self::assertSame(6, $this->cyberons((int)$student->id), 'Некорректная перепись не меняет баланс.');

        $without = (new StaffApiService())->updateStudent($actor, (int)$student->id, [
            'first_name' => 'NewName',
        ]);
        self::assertTrue($without['success'] ?? false);
        self::assertSame(6, $this->cyberons((int)$student->id), 'Обычное редактирование не трогает кибероны.');
    }

    public function testRecalibrationWithoutHistorySetsFreshBaseline(): void
    {
        $student = $this->createStudent('recalFresh');
        self::assertSame(0, $this->cyberons((int)$student->id));

        self::assertTrue((new CyberonRecalibrationService())->recalibrate((int)$student->id, 3, null));
        self::assertSame(3, $this->cyberons((int)$student->id));

        $this->insertAttendance((int)$student->id, 1);
        self::assertSame(4, $this->cyberons((int)$student->id));
    }

    public function testUpdateStudentRollsBackWhenRecalibrationValueIsInvalid(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('recalRollback');
        $this->insertAttendance((int)$student->id, 5);

        $result = (new StaffApiService())->updateStudent($actor, (int)$student->id, [
            'first_name' => 'ShouldNotBeSaved',
            'cyberon_recalibration' => 'abc',
        ]);
        self::assertFalse($result['success'] ?? true);
        self::assertSame(422, (int)($result['status'] ?? 0));

        $student->refresh();
        self::assertNotSame('ShouldNotBeSaved', $student->first_name, 'При некорректной переписи карточка ученика не изменяется.');
        self::assertSame(5, $this->cyberons((int)$student->id), 'Баланс не меняется.');
        self::assertSame(
            0,
            (int)CyberonRecalibration::find()->where(['student_id' => $student->id])->count(),
            'Записей переписи не появляется.'
        );
    }

    public function testUpdateStudentAppliesProfileChangeAndRecalibrationAtomically(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('recalAtomic');
        $this->insertAttendance((int)$student->id, 8);

        $result = (new StaffApiService())->updateStudent($actor, (int)$student->id, [
            'first_name' => 'AtomicName',
            'cyberon_recalibration' => 3,
        ]);
        self::assertTrue($result['success'] ?? false, json_encode($result, JSON_UNESCAPED_UNICODE));

        $student->refresh();
        self::assertSame('AtomicName', $student->first_name, 'Изменения карточки применяются вместе с переписью.');
        self::assertSame(3, $this->cyberons((int)$student->id));
        self::assertSame(1, (int)CyberonRecalibration::find()->where(['student_id' => $student->id])->count());
    }

    public function testFairBalanceMatchesEveryViewAndRepeatedSavesKeepHistory(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('fair');
        $id = (int)$student->id;
        $parent = $this->createParent('fair');
        $this->linkParentToStudent($parent, $student);
        $this->insertAttendance($id, 1300);
        $old = Attendance::findOne(['student_id' => $id]);
        $this->attachStudentToGroup($student, $old->lesson->group, '2020-01-01 00:00:00');

        $service = new StaffApiService();
        $request = ['cyberon_recalibration' => 800, 'expected_cyberons' => 1300, 'expected_recalibration_id' => 0];
        $saved = $service->updateStudent($actor, $id, $request);
        self::assertTrue($saved['success']);
        self::assertSame(800, $saved['student']['cyberons']);
        $old->refresh();
        self::assertSame(1300, (int)$old->cyberon);
        self::assertSame(0, (int)$old->counts_in_balance);

        $lesson = new Lesson([
            'group_module_id' => $old->lesson->group_module_id,
            'lesson_number' => 2,
            'starts_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
        ]);
        self::assertTrue($lesson->save(false));
        $record = ['student_id' => $id, 'status' => Attendance::STATUS_PRESENT, 'cyberon' => 20];
        foreach ([1, 2] as $attempt) {
            $result = $service->saveLessonAttendance($actor, (int)$lesson->id, [$record]);
            self::assertTrue($result['success'], json_encode($result, JSON_UNESCAPED_UNICODE));
            self::assertSame(1, $result['data'][0]['counts_in_balance']);
            self::assertSame(820, $this->cyberons($id));
        }

        $retry = $service->updateStudent($actor, $id, $request);
        self::assertSame(409, $retry['status']);
        self::assertSame(1, (int)CyberonRecalibration::find()->where(['student_id' => $id])->count());
        $profile = (new ProfileService())->studentAttendance($student, []);
        self::assertSame(820, $profile['cyberons']);
        self::assertSame([20, 1300], array_column($profile['data'], 'cyberon'));
        self::assertSame([1, 0], array_column($profile['data'], 'counts_in_balance'));
        $directory = $service->students($actor, ['group_id' => $old->lesson->groupId]);
        self::assertSame(820, $directory['students'][0]['cyberons']);
        $children = (new ParentChildrenService())->childrenForParent((int)$parent->id);
        self::assertSame(820, $children[0]['balance']);

        $reset = $service->updateStudent($actor, $id, ['cyberon_recalibration' => 0]);
        self::assertTrue($reset['success']);
        self::assertSame(0, $this->cyberons($id));
        self::assertSame(2, (int)Attendance::find()->where(['student_id' => $id])->count());
        self::assertSame(2, (int)CyberonRecalibration::find()->where(['student_id' => $id])->count());
    }

    public function testBackdatedLessonAndFailedBatchDoNotChangeFairBalance(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('backdated');
        $id = (int)$student->id;
        $lesson = Lesson::findOne($this->createLesson());
        $lesson->starts_at = date('Y-m-d H:i:s', strtotime('-2 days'));
        self::assertTrue($lesson->save(false));
        $this->attachStudentToGroup($student, $lesson->group, '2020-01-01 00:00:00');
        $service = new StaffApiService();
        self::assertTrue($service->updateStudent($actor, $id, ['cyberon_recalibration' => 800])['success']);

        $record = ['student_id' => $id, 'status' => Attendance::STATUS_PRESENT, 'cyberon' => 40];
        $saved = $service->saveLessonAttendance($actor, (int)$lesson->id, [$record]);
        self::assertTrue($saved['success']);
        self::assertSame(0, $saved['data'][0]['counts_in_balance']);
        self::assertSame(800, $this->cyberons($id));

        $record['cyberon'] = 60;
        $failed = $service->saveLessonAttendance($actor, (int)$lesson->id, [$record, ['student_id' => $id, 'cyberon' => -5]]);
        self::assertFalse($failed['success']);
        $history = (new ProfileService())->studentAttendance($student, []);
        self::assertSame(800, $history['cyberons']);
        self::assertSame([40], array_column($history['data'], 'cyberon'));
    }

    public function testFailedProfileSaveRestoresOriginalBalanceAndHistory(): void
    {
        $actor = $this->createAdmin('admin');
        $student = $this->createStudent('failed');
        $id = (int)$student->id;
        $this->insertAttendance($id, 550);

        $result = (new StaffApiService())->updateStudent($actor, $id, [
            'first_name' => str_repeat('A', 51),
            'cyberon_recalibration' => 800,
        ]);
        self::assertFalse($result['success']);
        self::assertSame(550, $this->cyberons($id));
        self::assertSame(1, (int)Attendance::findOne(['student_id' => $id])->counts_in_balance);
        self::assertSame(0, (int)CyberonRecalibration::find()->where(['student_id' => $id])->count());
    }

    public function testRecalibrateRejectsNegativeValueAndKeepsHistory(): void
    {
        $student = $this->createStudent('recalNegative');
        $this->insertAttendance((int)$student->id, 4);

        self::assertFalse(
            (new CyberonRecalibrationService())->recalibrate((int)$student->id, -1, null),
            'Отрицательная перепись отклоняется моделью.'
        );

        self::assertSame(4, $this->cyberons((int)$student->id), 'Вес истории сохраняется: откат переписи вернул данные.');
        self::assertSame(
            0,
            (int)CyberonRecalibration::find()->where(['student_id' => $student->id])->count(),
            'Запись отклонённой переписи не создаётся.'
        );
    }
}