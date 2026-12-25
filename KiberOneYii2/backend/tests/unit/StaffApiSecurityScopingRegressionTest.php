<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class StaffApiSecurityScopingRegressionTest extends TestCase
{
    private function getServiceFile(): string
    {
        return $this->repoFile('backend/services/staff/StaffApiService.php');
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . '/' . $path;
        $contents = file_get_contents($file);
        self::assertIsString($contents);
        return $contents;
    }

    public function testStudentScopingAndValidation(): void
    {
        $code = $this->getServiceFile();

        // Enforce tutor group scope in student listing
        $this->assertStringContainsString('students(Admins $actor, array $query)', $code);
        // Скоупинг групп — через единый хелпер (inline-дубли убраны):
        $this->assertStringContainsString('$this->allowed_group_ids($actor)', $code);
        $this->assertStringContainsString('function groupIdsForAdmin', $this->repoFile('backend/models/AdminGroup.php'));
        $this->assertStringContainsString('StaffDomainSerializer::students($students->all())', $code);

        // Enforce tutor scope on student creation/update
        $this->assertStringContainsString('createStudent(Admins $actor, array $data, ?UploadedFile $avatar = null)', $code);
        $this->assertStringContainsString('updateStudent(Admins $actor, int $id, array $data, ?UploadedFile $avatar = null)', $code);
        $this->assertStringContainsString('isEmailUnique($email, PrincipalResolver::ACTOR_STUDENT', $code);
        // Политика пароля — единый валидатор (сообщения проверяются функциональными тестами).
        $this->assertStringContainsString('PasswordStrengthValidator', $code);

        // Enforce audit log on student mutations
        $this->assertStringContainsString('AuditService', $code);
        $this->assertStringContainsString('student.create', $code);
        $this->assertStringContainsString('student.update', $code);
        $this->assertStringContainsString('student.delete', $code);
    }

    public function testStudentDeleteCascade(): void
    {
        $code = $this->getServiceFile();

        // Enforce cleanup of parent relations on student delete to avoid orphans
        $this->assertStringContainsString('ParentStudent::deleteAll([\'student_id\' => $id])', $code);
        $this->assertStringContainsString('ParentInvites::deleteAll([\'student_id\' => $id])', $code);
    }

    public function testGroupExistenceInStaffGroupsUpdate(): void
    {
        $code = $this->getServiceFile();

        // Check each group existence before delete/reinsert
        $this->assertStringContainsString('updateStaffGroups(Admins $actor, array $data)', $code);
        $this->assertStringContainsString('Groups::find()->where([\'id\' => $group_id])->exists()', $code);
    }

    public function testModulesScopingAndDependencies(): void
    {
        $code = $this->getServiceFile();

        // Scoping on module listing
        $this->assertStringContainsString('modules(Admins $actor)', $code);
        $this->assertStringContainsString('StaffDomainSerializer::modules', $code);

        // Prevent delete if assigned to group
        $this->assertStringContainsString('deleteModule(Admins $actor, int $id)', $code);
        $this->assertStringContainsString('GroupModule::find()->where([\'module_id\' => $id])->exists()', $code);
    }

    public function testTasksValidationAndScoping(): void
    {
        $code = $this->getServiceFile();

        // Task validation
        $this->assertStringContainsString('createTask(Admins $actor, array $data)', $code);
        $this->assertStringContainsString('updateTask(Admins $actor, int $id, array $data)', $code);
        $this->assertStringContainsString('Требуется direction.', $code);
        $this->assertStringContainsString('Требуется date.', $code);

        // Birthdays tutor scoping
        $this->assertStringContainsString('birthdays(Admins $actor, array $query)', $code);
    }

    public function testAttendanceScopingAndValidation(): void
    {
        $code = $this->getServiceFile();

        // Save actions security and group checks
        $this->assertStringContainsString('saveAttendance(Admins $actor, array $records)', $code);
        $this->assertStringContainsString('saveRestorative(Admins $actor, array $records)', $code);
        $this->assertStringContainsString('Нет доступа к группе', $code);

        // Attendance validation
        $this->assertStringContainsString('Некорректная дата', $code);
        $this->assertStringContainsString('не найден', $code);
        // Правило членства — единый источник StudentGroupMembership::wasMemberAt,
        // сообщение об ошибке живёт в валидаторе модели Attendance.
        $this->assertStringContainsString('StudentGroupMembership::wasMemberAt', $this->repoFile('backend/models/Attendance.php'));
        $this->assertStringContainsString('не состоял в группе', $this->repoFile('backend/models/Attendance.php'));

        // Attendance lookup is strictly by lesson_id and student_id
        $this->assertStringContainsString('Attendance::findOne([', $code);
        $this->assertStringContainsString('\'lesson_id\' => (int)$lesson->id', $code);
        $this->assertStringContainsString('\'student_id\' => $studentId', $code);

        // Audit events on mutation
        $this->assertStringContainsString('attendance.save', $code);
    }
}
