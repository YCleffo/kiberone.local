<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class AdminsSecurityRegressionTest extends TestCase
{
    public function testAdminsDeleteSelfPrevention(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminsController.php');

        // Verify that self-deletion check is present
        $this->assertStringContainsString('Yii::$app->user->id', $controller);
        $this->assertStringContainsString('Вы не можете удалить самого себя.', $controller);
    }

    public function testAdminsDeleteLastAdminPrevention(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminsController.php');

        // Verify that last admin check is present
        $this->assertStringContainsString('Нельзя удалить единственного администратора.', $controller);
        $this->assertStringContainsString('Нельзя удалить всех администраторов.', $controller);
    }

    public function testBulkDeleteTransactions(): void
    {
        $baseController = $this->repoFile('backend/controllers/AdminCrudController.php');

        $this->assertStringContainsString('actionDeleteMultiple', $baseController);
        $this->assertStringContainsString('beginTransaction', $baseController);
        $this->assertStringContainsString('commit', $baseController);
        $this->assertStringContainsString('rollBack', $baseController);

        $controllers = [
            'AdminsController.php',
            'AttendanceController.php',
            'ChatController.php',
            'GroupsController.php',
            'MessageController.php',
            'ModulesController.php',
            'TasksController.php',
            'TrainersController.php',
            'AdminGroupController.php',
            'UsersController.php',
        ];

        foreach ($controllers as $filename) {
            $controller = $this->repoFile('backend/controllers/' . $filename);

            if ($filename === 'UsersController.php') {
                $this->assertStringContainsString('actionDeleteMultiple', $controller);
                $this->assertStringContainsString('beginTransaction', $controller, "beginTransaction missing in $filename");
                $this->assertStringContainsString('commit', $controller, "commit missing in $filename");
                $this->assertStringContainsString('rollBack', $controller, "rollBack missing in $filename");
                continue;
            }

            $this->assertStringContainsString('extends AdminCrudController', $controller, "$filename must use shared CRUD delete flow");
        }
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}
