<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class ParentInvitesRegressionTest extends TestCase
{
    public function testControllerHasGenerateActionWithSecurity(): void
    {
        $controller = $this->repoFile('backend/controllers/ParentInvitesController.php');

        // Verify actionGenerate exists
        $this->assertStringContainsString('public function actionGenerate()', $controller);
        // Verify CSRF / POST check
        $this->assertStringContainsString('request->isPost', $controller);
        // Verify Role check
        $this->assertStringContainsString('$isAdmin', $controller);
        // Verify audit log
        $this->assertStringContainsString('SecurityEventService', $controller);
        // Verify code is generated once and is not saved in the database code column
        $this->assertStringContainsString('generateCanonicalCode()', $controller);
        $this->assertStringContainsString('$model->code = null;', $controller);
        $this->assertStringNotContainsString('dummy-', $controller);
        $this->assertStringContainsString('token_hash', $controller);
    }

    public function testControllerProtectsUpdateFromModifyingHashOrCode(): void
    {
        $controller = $this->repoFile('backend/controllers/ParentInvitesController.php');

        $this->assertStringContainsString('public function actionUpdate($id)', $controller);
        $this->assertStringContainsString('$oldCode = $model->code;', $controller);
        $this->assertStringContainsString('$oldHash = $model->token_hash;', $controller);
        $this->assertStringContainsString('$model->code = $oldCode;', $controller);
        $this->assertStringContainsString('$model->token_hash = $oldHash;', $controller);
    }

    public function testStaffApiServiceGenerateInviteChecksAndLimits(): void
    {
        $service = $this->repoFile('backend/services/staff/StaffApiService.php');

        // Verify tutor scope check in generateInvite
        $this->assertStringContainsString('generateInvite(Admins $actor, int $studentId)', $service);
        // Скоупинг групп — через единый хелпер (inline-дубли убраны).
        $this->assertStringContainsString('$this->allowed_group_ids($actor)', $service);
        $this->assertStringContainsString('function groupIdsForAdmin', $this->repoFile('backend/models/AdminGroup.php'));
        $this->assertStringContainsString('in_array($student_group_id, $allowed_group_ids, true)', $service);

        // Verify generation rate limit (maximum 1 per student per minute)
        $this->assertStringContainsString('Превышен лимит запросов.', $service);
        $this->assertStringContainsString('+6 days 23 hours 59 minutes', $service);

        // Verify hash-only write and attempts set to 5
        $this->assertStringContainsString('$invite->attempts_left = 5;', $service);
        $this->assertStringContainsString('generateCanonicalCode()', $service);
        $this->assertStringContainsString('$invite->code = null;', $service);
        $this->assertStringNotContainsString('dummy-', $service);
        $this->assertStringContainsString('token_hash', $service);
    }

    public function testParentRegistrationServiceDecrementsAttempts(): void
    {
        $reg = $this->repoFile('backend/services/parent/ParentRegistrationService.php');

        // Verify attempts validation and decrementing
        $this->assertStringContainsString('attempts_left !== null && $invite->attempts_left <= 0', $reg);
        $this->assertStringContainsString('Invite code has run out of attempts.', $reg);
        $this->assertStringContainsString('$invite->attempts_left--', $reg);
    }

    public function testParentInvitesFallbackMetric(): void
    {
        $model = $this->repoFile('backend/models/ParentInvites.php');

        // Verify fallback logs metric warning
        $this->assertStringContainsString('invite.legacy_fallback_used', $model);
        $this->assertStringContainsString('Yii::warning(', $model);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
