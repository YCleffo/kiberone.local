<?php

namespace backend\tests\unit;

use app\models\Attendance;
use app\models\CyberonRecalibration;
use app\models\GroupModule;
use app\models\Lesson;
use app\models\Module;
use backend\serializers\StaffDomainSerializer;
use backend\services\attendance\AttendanceRecordsService;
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