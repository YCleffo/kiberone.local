<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

/**
 * Инварианты защиты админ-панели и синхронности оверлей-скроллбаров.
 * Тесты ловят регрессии, при которых публичная поверхность расширяется,
 * мутации теряют POST-фильтр или порты оверлеев разъезжаются.
 */
final class ProtectionInvariantsTest extends TestCase
{
    public function testPublicRoutesWhitelistIsExact(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminWebController.php');

        $this->assertMatchesRegularExpression(
            "/private const PUBLIC_ROUTES = \[\s*'pages\/login',\s*'site\/error',\s*\];/",
            $controller
        );
    }

    public function testPostOnlyActionsCoverCoreMutations(): void
    {
        $controller = $this->repoFile('backend/controllers/AdminWebController.php');

        foreach (['delete', 'delete-multiple', 'clear-reset-status', 'clear-generate-status', 'approve', 'reject', 'issue-temporary-password', 'apply', 'rollback'] as $action) {
            $this->assertStringContainsString("'" . $action . "',", $controller, 'Мутация ' . $action . ' должна быть в POST_ONLY_ACTIONS.');
        }
    }

    public function testPagesMutationsRequirePost(): void
    {
        $pages = $this->repoFile('backend/controllers/PagesController.php');

        $this->assertStringContainsString("'save-settings' => ['POST'],", $pages);
        $this->assertStringContainsString("'logout' => ['POST'],", $pages);
    }

    public function testSessionCookieHardening(): void
    {
        $config = $this->repoFile('backend/config/main.php');

        $this->assertStringContainsString("'httpOnly' => true,", $config);
        $this->assertStringContainsString("'sameSite' => 'Lax',", $config);
        $this->assertStringContainsString("'secure' => (bool)\$backendSessionCookieSecure,", $config);
        $this->assertStringContainsString("in_array(\$runtimeEnvironment, ['prod', 'production'], true)", $config);
    }

    public function testStudentLoginLinkProtection(): void
    {
        $service = $this->repoFile('backend/services/students/StudentLoginLinkService.php');

        // Токен криптостойкий, в БД хранится только его хэш.
        $this->assertStringContainsString('random_bytes(32)', $service);
        $this->assertStringContainsString("hash('sha256', \$token)", $service);
        // Срок жизни ограничен потолком, ссылка одноразовая и отзывается при перевыпуске.
        $this->assertStringContainsString('MAX_TTL_SECONDS', $service);
        $this->assertStringContainsString("'used_at' => null", $service);
        $this->assertStringContainsString("'expires_at'", $service);
        $this->assertStringContainsString("'revoked_at'", $service);
        // Брутфорс по IP ограничивается, генерация — только для суперадмина.
        $this->assertStringContainsString('RateLimitService', $service);
        $this->assertStringContainsString('$actor->isSuperAdmin()', $service);
    }

    public function testOverlayScrollbarsPortsStayInSync(): void
    {
        $vue = $this->siblingFile('KiberOne/src/shared/lib/overlayScrollbars.js');
        $backend = $this->repoFile('backend/web/js/overlay-scrollbars.js');

        foreach ([$vue, $backend] as $port) {
            $this->assertStringContainsString('hoveringTrack', $port);
            $this->assertStringContainsString('entries.delete(el)', $port);
            $this->assertStringContainsString('el.removeEventListener', $port);
            $this->assertStringContainsString('.scrollbar--hidden', $port);
        }

        // В админке есть дополнительный флаг, Vue использует сам реестр.
        $this->assertStringContainsString('delete el[ATTACH_FLAG]', $backend);
        $this->assertStringContainsString('if (entries.has(el)) return', $vue);

        // После изменения содержимого Vue повторно проверяет размеры контейнера.
        $this->assertStringContainsString("mutation.target.closest?.('.scrollbar')", $vue);
        $this->assertStringContainsString('changed.add(container)', $vue);
        $this->assertStringContainsString('syncGeometry(entry)', $vue);
    }

    public function testDatabaseExplorerWhitelistsTables(): void
    {
        $service = $this->repoFile('backend/services/database/DatabaseExplorerService.php');

        $this->assertStringContainsString('in_array($table, $this->tableNames(), true)', $service);
        $this->assertStringContainsString('function requireTable', $service);
    }

    private function repoFile(string $path): string
    {
        $file = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }

    /**
     * Файлы соседнего репозитория (kiberone.local/KiberOne) вне корня KiberOneYii2.
     */
    private function siblingFile(string $path): string
    {
        $file = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        $contents = file_get_contents($file);
        self::assertIsString($contents);

        return $contents;
    }
}