<?php

namespace backend\tests\unit;

use app\models\Admins;
use backend\services\reports\AdminReportsService;
use backend\services\staff\BulkStudentService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class BackendFeatureServicesTest extends TestCase
{
    public function testStudentProgressServiceAndControllersExist(): void
    {
        $service = $this->repoFile('backend/services/progress/StudentProgressService.php');
        $this->assertStringContainsString('namespace backend\services\progress;', $service);
        $this->assertStringContainsString('final class StudentProgressService', $service);
        $this->assertStringContainsString('public function build(Users $student, array $filters', $service);
        $this->assertStringContainsString("'summary' =>", $service);
        $this->assertStringContainsString("'modules' =>", $service);
        $this->assertStringContainsString("'upcoming_deadlines' =>", $service);
        $this->assertStringContainsString("'recent_attendance' =>", $service);
        $this->assertStringContainsString('attendance_rate', $service);
        $this->assertStringContainsString('avg_module_progress', $service);
        $this->assertStringContainsString('submission_rate', $service);
        $this->assertStringNotContainsString('created_by_staff_id', $service);
        $this->assertStringNotContainsString("'email'", $service);
        $this->assertStringNotContainsString('a.comment', $service);

        $studentController = $this->repoFile('backend/controllers/api/v1/student/ProgressController.php');
        $this->assertStringContainsString('class ProgressController extends BaseApiController', $studentController);
        $this->assertStringContainsString('requireStudent()', $studentController);
        $this->assertStringContainsString('StudentProgressService', $studentController);
        $this->assertStringContainsString("'index' => ['GET', 'OPTIONS']", $studentController);
        $this->assertStringContainsString('$this->success(', $studentController);
        $this->assertStringContainsString('$this->fail(', $studentController);

        $parentController = $this->repoFile('backend/controllers/api/v1/parent/ProgressController.php');
        $this->assertStringContainsString('class ProgressController extends BaseParentApiController', $parentController);
        $this->assertStringContainsString('approvedParent()', $parentController);
        $this->assertStringContainsString('ParentChildrenService', $parentController);
        $this->assertStringContainsString('resolveChild($context', $parentController);
        $this->assertStringContainsString('ForbiddenHttpException', $parentController);
        $this->assertStringContainsString("'forbidden'", $parentController);
        $this->assertStringContainsString('403', $parentController);
        $this->assertStringContainsString("'not_found'", $parentController);
        $this->assertStringContainsString('404', $parentController);
        $this->assertStringContainsString('StudentProgressService', $parentController);
        $this->assertStringContainsString('$this->success(', $parentController);
    }

    public function testAdminReportsServiceAndController(): void
    {
        $service = $this->repoFile('backend/services/reports/AdminReportsService.php');
        $this->assertStringContainsString('namespace backend\services\reports;', $service);
        $this->assertStringContainsString('final class AdminReportsService', $service);
        $this->assertStringContainsString('public function build(Admins $actor, array $filters', $service);
        $this->assertStringContainsString('DEFAULT_STUCK_HOURS = 48', $service);
        $this->assertStringContainsString("'date_from'", $service);
        $this->assertStringContainsString("'date_to'", $service);
        $this->assertStringContainsString("'group_id'", $service);
        $this->assertStringContainsString("'module_id'", $service);
        $this->assertStringContainsString("'tutor_id'", $service);
        $this->assertStringContainsString("'attendance' =>", $service);
        $this->assertStringContainsString("'module_completion' =>", $service);
        $this->assertStringContainsString("'homework' =>", $service);
        $this->assertStringContainsString("'stuck_reviews' =>", $service);
        $this->assertStringContainsString("'by_groups'", $service);
        $this->assertStringContainsString("'by_modules'", $service);
        $this->assertStringContainsString("'by_tutors'", $service);
        $this->assertStringContainsString('AdminGroup::find()->select(\'group_id\')', $service);
        $this->assertStringContainsString('->isAdmin()', $service);
        $this->assertStringContainsString('MAX_LIST_SIZE', $service);

        $controller = $this->repoFile('backend/controllers/api/v1/staff/ReportsController.php');
        $this->assertStringContainsString('class ReportsController extends BaseStaffApiController', $controller);
        $this->assertStringContainsString('getActor()', $controller);
        $this->assertStringContainsString('serviceResult(', $controller);
        $this->assertStringContainsString("'index' => ['GET', 'OPTIONS']", $controller);
    }

    public function testAdminReportsFiltersValidationAndDefaults(): void
    {
        $actor = $this->createMock(Admins::class);
        $actor->method('isAdmin')->willReturn(true);

        $service = new AdminReportsService();
        $method = new ReflectionMethod(AdminReportsService::class, 'parseFilters');
        $method->setAccessible(true);

        $defaults = $method->invoke($service, $actor, []);
        $this->assertTrue($defaults['success']);
        $this->assertSame(48, $defaults['params']['hours']);
        $this->assertSame(100, $defaults['params']['limit']);
        $this->assertNull($defaults['params']['date_from']);
        $this->assertNull($defaults['params']['group_id']);

        $invalid = $method->invoke($service, $actor, ['date_from' => '2026-13-40']);
        $this->assertFalse($invalid['success']);
        $this->assertSame(422, $invalid['status']);
        $this->assertArrayHasKey('date_from', $invalid['errors']);

        $reversed = $method->invoke($service, $actor, ['date_from' => '2026-05-10', 'date_to' => '2026-05-01']);
        $this->assertFalse($reversed['success']);
        $this->assertArrayHasKey('date_to', $reversed['errors']);

        $invalidHours = $method->invoke($service, $actor, ['hours' => 'abc']);
        $this->assertFalse($invalidHours['success']);
        $this->assertArrayHasKey('hours', $invalidHours['errors']);

        $valid = $method->invoke($service, $actor, [
            'date_from' => '2026-01-01',
            'date_to' => '2026-01-31',
            'group_id' => '3',
            'module_id' => '4',
            'tutor_id' => '5',
            'hours' => '12',
        ]);
        $this->assertTrue($valid['success']);
        $this->assertSame('2026-01-01', $valid['params']['date_from']);
        $this->assertSame('2026-01-31', $valid['params']['date_to']);
        $this->assertSame(3, $valid['params']['group_id']);
        $this->assertSame(4, $valid['params']['module_id']);
        $this->assertSame(5, $valid['params']['tutor_id']);
        $this->assertSame(12, $valid['params']['hours']);
    }

    public function testBulkStudentServiceAndController(): void
    {
        $service = $this->repoFile('backend/services/staff/BulkStudentService.php');
        $this->assertStringContainsString('namespace backend\services\staff;', $service);
        $this->assertStringContainsString('final class BulkStudentService', $service);
        $this->assertStringContainsString('public function exportStudents(Admins $actor, array $filters', $service);
        $this->assertStringContainsString('public function exportGroups(Admins $actor, array $filters', $service);
        $this->assertStringContainsString('public function importStudents(Admins $actor, array $input', $service);
        $this->assertStringContainsString('public function importGroups(Admins $actor, array $input', $service);
        $this->assertStringContainsString('public function batchResetPasswords(Admins $actor, array $payload', $service);
        $this->assertStringContainsString("'first_name'", $service);
        $this->assertStringContainsString("'phone_number'", $service);
        $this->assertStringContainsString("'student_count'", $service);
        $this->assertStringContainsString('AuditService', $service);
        $this->assertStringContainsString('SessionService', $service);
        $this->assertStringContainsString('email_normalized', $service);
        $this->assertStringContainsString('must_change', $service);
        $this->assertStringContainsString('PasswordGenerator', $service);
        $this->assertStringContainsString('MAX_ROWS', $service);
        $this->assertStringContainsString('MAX_BATCH_STUDENTS', $service);
        $this->assertStringContainsString('isAdmin($actor)', $service);
        $this->assertStringContainsString("'bulk.students.reset_passwords'", $service);
        $this->assertStringContainsString("'bulk.students.import'", $service);
        $this->assertStringContainsString("'bulk.groups.import'", $service);

        $controller = $this->repoFile('backend/controllers/api/v1/staff/BulkController.php');
        $this->assertStringContainsString('class BulkController extends BaseStaffApiController', $controller);
        $this->assertStringContainsString('getActor()', $controller);
        $this->assertStringContainsString("'export-students' => ['GET', 'OPTIONS']", $controller);
        $this->assertStringContainsString("'export-groups' => ['GET', 'OPTIONS']", $controller);
        $this->assertStringContainsString("'import-students' => ['POST', 'OPTIONS']", $controller);
        $this->assertStringContainsString("'import-groups' => ['POST', 'OPTIONS']", $controller);
        $this->assertStringContainsString("'reset-passwords' => ['POST', 'OPTIONS']", $controller);
        $this->assertStringContainsString('FORMAT_RAW', $controller);
        $this->assertStringContainsString("text/csv; charset=UTF-8", $controller);
        $this->assertStringContainsString('Content-Disposition', $controller);
        $this->assertStringContainsString('X-Content-Type-Options', $controller);
        $this->assertStringContainsString('nosniff', $controller);
        $this->assertStringContainsString('UploadedFile', $controller);
        $this->assertStringContainsString('serviceResult(', $controller);
    }

    public function testBulkServiceParsesCsvWithBomSemicolonAndCyrillic(): void
    {
        $service = new BulkStudentService();
        $method = new ReflectionMethod(BulkStudentService::class, 'parseCsv');
        $method->setAccessible(true);

        $csv = "\xEF\xBB\xBF" . "first_name;last_name;email;birthdate\r\n"
            . "Иван;Петров;ivan@example.com;15.03.2010\r\n";
        $parsed = $method->invoke($service, $csv);
        $this->assertTrue($parsed['success']);
        $this->assertSame(['first_name', 'last_name', 'email', 'birthdate'], $parsed['headers']);
        $this->assertCount(1, $parsed['rows']);
        $this->assertSame(2, $parsed['rows'][0]['row']);
        $this->assertSame('Иван', $parsed['rows'][0]['data']['first_name']);
        $this->assertSame('Петров', $parsed['rows'][0]['data']['last_name']);
        $this->assertSame('ivan@example.com', $parsed['rows'][0]['data']['email']);

        $commaCsv = "last_name,first_name,email\nПетров,Иван,ivan@example.com\n";
        $parsedComma = $method->invoke($service, $commaCsv);
        $this->assertTrue($parsedComma['success']);
        $this->assertSame(['last_name', 'first_name', 'email'], $parsedComma['headers']);

        $duplicateHeaders = $method->invoke($service, "email,email\n");
        $this->assertFalse($duplicateHeaders['success']);
    }

    public function testBulkServiceBirthdatesAndStrongPassword(): void
    {
        $service = new BulkStudentService();
        $birthdateMethod = new ReflectionMethod(BulkStudentService::class, 'parseBirthdate');
        $birthdateMethod->setAccessible(true);

        $this->assertSame('2010-03-15', $birthdateMethod->invoke($service, '15.03.2010'));
        $this->assertSame('2010-03-15', $birthdateMethod->invoke($service, '2010-03-15'));
        $this->assertSame('2010-03-15', $birthdateMethod->invoke($service, '15/03/2010'));
        $this->assertNull($birthdateMethod->invoke($service, 'invalid-date'));
        $this->assertNull($birthdateMethod->invoke($service, ''));

        $passwordMethod = new ReflectionMethod(BulkStudentService::class, 'generateStrongPassword');
        $passwordMethod->setAccessible(true);
        $password = $passwordMethod->invoke($service);
        $this->assertIsString($password);
        $this->assertGreaterThanOrEqual(12, strlen($password));
    }

    private function repoFile(string $path): string
    {
        $contents = file_get_contents($this->repoPath($path));
        self::assertIsString($contents);

        return $contents;
    }

    private function repoPath(string $path): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
    }
}
