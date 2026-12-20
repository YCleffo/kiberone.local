<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AvatarServiceRegressionTest extends TestCase
{
    public function testControllersUseAvatarService(): void
    {
        $adminsController = $this->repoFile('backend/controllers/AdminsController.php');
        $usersController = $this->repoFile('backend/controllers/UsersController.php');

        $this->assertStringContainsString('AvatarService', $adminsController);
        $this->assertStringContainsString('handleUpload', $adminsController);

        $this->assertStringContainsString('StudentAdminService', $usersController);
        $studentAdminService = $this->repoFile('backend/services/admin/StudentAdminService.php');
        $this->assertStringContainsString('AvatarService', $studentAdminService);
        $this->assertStringContainsString('handleUpload', $studentAdminService);
    }

    public function testProfileServiceUsesAvatarService(): void
    {
        $profileService = $this->repoFile('backend/services/profile/ProfileService.php');

        $this->assertStringContainsString('AvatarService', $profileService);
        $this->assertStringContainsString('handleUpload', $profileService);
        // Verify it doesn't directly handle file saving via original path/unlink code blocks
        $this->assertStringNotContainsString("uniqid('', true) . '.'", $profileService);
    }

    public function testModelsDoNotDirectlyHandleAvatarUploads(): void
    {
        $adminsModel = $this->repoFile('backend/models/Admins.php');
        $usersModel = $this->repoFile('backend/models/Users.php');

        // Verify that cropAndCompressImage doesn't exist anymore
        $this->assertStringNotContainsString('cropAndCompressImage', $adminsModel);
        $this->assertStringNotContainsString('cropAndCompressImage', $usersModel);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
