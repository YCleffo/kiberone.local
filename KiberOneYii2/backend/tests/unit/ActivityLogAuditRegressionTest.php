<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class ActivityLogAuditRegressionTest extends TestCase
{
    private function repoFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . ltrim($relativePath, '/');
        $contents = file_get_contents($path);
        self::assertIsString($contents, "File not found: {$path}");
        return $contents;
    }

    public function testAuditEventModelHasSummaryAndValidation(): void
    {
        $code = $this->repoFile('backend/models/AuditEvent.php');
        $this->assertStringContainsString('@property string|null $summary', $code);
        $this->assertStringContainsString("[['summary'], 'string', 'max' => 255]", $code);
    }

    public function testAuditServiceSupportsSummaryAndDefaultFallbacks(): void
    {
        $code = $this->repoFile('backend/services/audit/AuditService.php');
        $this->assertStringContainsString('$event->summary = !empty($options[\'summary\'])', $code);
        $this->assertStringContainsString('generateDefaultSummary', $code);
        $this->assertStringContainsString('attendance.save', $code);
        $this->assertStringContainsString('trainer_note.create', $code);
        $this->assertStringContainsString('task.create', $code);
        $this->assertStringContainsString('group.create', $code);
    }

    public function testAdminCrudControllerEnforcesUniversalActivityLogging(): void
    {
        $code = $this->repoFile('backend/controllers/AdminCrudController.php');
        $this->assertStringContainsString('AuditService', $code);
        $this->assertStringContainsString('recordCrudAudit(\'create\', $model', $code);
        $this->assertStringContainsString('recordCrudAudit(\'update\', $model', $code);
        $this->assertStringContainsString('recordCrudAudit(\'delete\', $model', $code);
        $this->assertStringContainsString('recordCrudAudit(string $operation, ActiveRecord $model', $code);
    }

    public function testStaffApiServiceLogsKeyBusinessEvents(): void
    {
        $code = $this->repoFile('backend/services/staff/StaffApiService.php');
        $this->assertStringContainsString('attendance.save', $code);
        $this->assertStringContainsString('Посещаемость: «', $code);
        $this->assertStringContainsString('attendance.saveRestorative', $code);
        $this->assertStringContainsString('Отработка: «', $code);
        $this->assertStringContainsString('group.create', $code);
        $this->assertStringContainsString('group.update', $code);
        $this->assertStringContainsString('group.delete', $code);
        $this->assertStringContainsString('group.assign_students', $code);
        $this->assertStringContainsString('task.create', $code);
        $this->assertStringContainsString('task.update', $code);
        $this->assertStringContainsString('task.delete', $code);
        $this->assertStringContainsString('module.create', $code);
        $this->assertStringContainsString('module.update', $code);
        $this->assertStringContainsString('module.delete', $code);
        $this->assertStringContainsString('staff.update_groups', $code);
        $this->assertStringContainsString('staff.update_role', $code);
    }

    public function testAuditEventsControllersExist(): void
    {
        $webCode = $this->repoFile('backend/controllers/AuditEventsController.php');
        $this->assertStringContainsString('class AuditEventsController extends AdminCrudController', $webCode);
        $this->assertStringContainsString('crudModelClass', $webCode);
        $this->assertStringContainsString('Журнал действий', $webCode);

        $apiCode = $this->repoFile('backend/controllers/api/v1/staff/AuditEventsController.php');
        $this->assertStringContainsString('class AuditEventsController extends BaseStaffApiController', $apiCode);
        $this->assertStringContainsString('public function actionIndex(): array', $apiCode);
        $this->assertStringContainsString('public function actionView($id): array', $apiCode);

        // Выборки и сортировка журнала вынесены в сервис: контроллер остаётся тонким.
        $serviceCode = $this->repoFile('backend/services/audit/AuditEventsQueryService.php');
        $this->assertStringContainsString('resolveSortExpression', $serviceCode);
        $this->assertStringContainsString("sort_by", $serviceCode);
        $this->assertStringContainsString("sort_dir", $serviceCode);
        $this->assertStringContainsString('Pagination::meta', $serviceCode);
    }
}
