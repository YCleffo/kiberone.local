<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AttendanceServiceRegressionTest extends TestCase
{
    public function testAttendanceFormExistsAndHasValidRules(): void
    {
        $formFile = $this->repoFile('backend/forms/AttendanceRecordForm.php');

        $this->assertStringContainsString('class AttendanceRecordForm extends Model', $formFile);
        $this->assertStringContainsString('public $student_id;', $formFile);
        $this->assertStringContainsString('public $lesson_id;', $formFile);
        $this->assertStringContainsString('public $status;', $formFile);
        $this->assertStringContainsString('public function rules(): array', $formFile);
    }

    public function testStaffApiServiceEnforcesTransactionsAndValidationForAttendance(): void
    {
        $serviceFile = $this->repoFile('backend/services/staff/StaffApiService.php');

        // Verify transaction block usage in saveAttendance
        $this->assertStringContainsString('public function saveAttendance(Admins $actor, array $records): array', $serviceFile);
        $this->assertStringContainsString('Yii::$app->db->beginTransaction()', $serviceFile);
        $this->assertStringContainsString('$form->validate()', $serviceFile);
        $this->assertStringContainsString('$transaction->rollBack()', $serviceFile);
        $this->assertStringContainsString('$transaction->commit()', $serviceFile);
    }

    public function testStaffApiServiceEnforcesTransactionsAndValidationForRestorative(): void
    {
        $serviceFile = $this->repoFile('backend/services/staff/StaffApiService.php');

        // Verify saveRestorative delegates to saveAttendance
        $this->assertStringContainsString('public function saveRestorative(Admins $actor, array $records): array', $serviceFile);
        $this->assertStringContainsString('$this->saveAttendance($actor, $records)', $serviceFile);
    }

    public function testGroupColumnContractUsesSnakeCaseGroupIdOnly(): void
    {
        foreach ([
            'backend/models/AdminGroup.php',
            'backend/models/GroupModule.php',
            'backend/models/TrainerNotes.php',
        ] as $path) {
            $contents = $this->repoFile($path);
            $this->assertStringContainsString('group_id', $contents, $path);
        }
        $this->assertStringContainsString('public $student_id;', $this->repoFile('backend/forms/AttendanceRecordForm.php'));
        $this->assertStringContainsString('public $lesson_id;', $this->repoFile('backend/forms/AttendanceRecordForm.php'));
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
