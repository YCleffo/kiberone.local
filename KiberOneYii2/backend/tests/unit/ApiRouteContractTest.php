<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class ApiRouteContractTest extends TestCase
{
    /**
     * @return array<int, array{method: string, pattern: string, target: string}>
     */
    private function apiRules(): array
    {
        $main = file_get_contents($this->repoPath('backend/config/main.php'));
        self::assertIsString($main);

        $rules = [];
        preg_match_all(
            "/'((?:GET|POST|PUT|PATCH|DELETE|OPTIONS)\\s+api\\/v1\\/[^']*)'\\s*=>\\s*'([^']+)'/",
            $main,
            $matches,
            PREG_SET_ORDER
        );
        foreach ($matches as $match) {
            [$method, $pattern] = preg_split('/\s+/', $match[1], 2);
            $rules[] = [
                'method' => strtoupper($method),
                'pattern' => $pattern,
                'target' => $match[2],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string> controller route id => file path
     */
    private function controllerMap(): array
    {
        $controllersRoot = $this->repoPath('backend/controllers');
        $map = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($controllersRoot, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($controllersRoot) + 1));
            if (!str_starts_with($relative, 'api/v1/')) {
                continue;
            }
            $dir = dirname($relative);
            $class = preg_replace('/Controller\.php$/', '', basename($relative));
            $controllerId = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $class));
            $route = ($dir === '.' ? '' : $dir . '/') . $controllerId;
            $map[$route] = $file->getPathname();
        }

        return $map;
    }

    private function resolveTarget(string $target, array $controllerMap): array
    {
        $segments = explode('/', trim($target, '/'));
        for ($length = count($segments); $length >= 1; $length--) {
            $route = implode('/', array_slice($segments, 0, $length));
            if (!isset($controllerMap[$route])) {
                continue;
            }
            $rest = array_slice($segments, $length);
            $actionId = $rest === [] ? 'index' : implode('-', $rest);
            $controllerClass = $this->controllerClassFromFile($controllerMap[$route]);
            $actionMethod = 'action' . str_replace(' ', '', ucwords(str_replace('-', ' ', $actionId)));

            return [$controllerClass, $actionId, $actionMethod];
        }

        return [null, null, null];
    }

    private function controllerClassFromFile(string $file): ?string
    {
        $source = file_get_contents($file);
        if (!is_string($source)) {
            return null;
        }
        if (!preg_match('/namespace\s+([^;]+);/', $source, $ns)) {
            return null;
        }
        if (!preg_match('/class\s+(\w+)\s+extends/', $source, $class)) {
            return null;
        }

        return trim($ns[1]) . '\\' . $class[1];
    }

    private function verbsFor(string $class, string $actionId): ?array
    {
        $reflection = new \ReflectionClass($class);
        $current = $reflection;
        while ($current) {
            $file = $current->getFileName();
            if (is_string($file) && is_file($file)) {
                $source = file_get_contents($file);
                if (is_string($source)) {
                    $pattern = "/'" . preg_quote($actionId, '/') . "'\\s*=>\\s*\\[([^\\]]*)\\]/";
                    if (preg_match($pattern, $source, $match)) {
                        preg_match_all("/'([A-Z]+)'/", $match[1], $methods);

                        return $methods[1];
                    }
                }
            }
            $current = $current->getParentClass();
        }

        return null;
    }

    public function testEveryApiRouteResolvesToAnExistingActionAllowedByVerbs(): void
    {
        $rules = $this->apiRules();
        self::assertNotEmpty($rules);
        $controllerMap = $this->controllerMap();
        $failures = [];

        foreach ($rules as $rule) {
            if (str_contains($rule['pattern'], '<path:.*>')) {
                continue;
            }
            [$class, $actionId, $actionMethod] = $this->resolveTarget($rule['target'], $controllerMap);
            if (!$class) {
                $failures[] = "{$rule['method']} {$rule['pattern']} -> {$rule['target']}: controller not found";
                continue;
            }
            self::assertTrue(class_exists($class), "Controller class missing: {$class}");
            $reflection = new \ReflectionClass($class);
            if (!$reflection->hasMethod($actionMethod)) {
                $failures[] = "{$rule['method']} {$rule['pattern']} -> {$rule['target']}: method {$actionMethod} not found in {$class}";
                continue;
            }
            $verbs = $this->verbsFor($class, $actionId);
            if ($verbs === null) {
                $failures[] = "{$rule['method']} {$rule['pattern']} -> {$rule['target']}: no verbs entry for {$actionId}";
                continue;
            }
            if (!in_array($rule['method'], $verbs, true)) {
                $failures[] = "{$rule['method']} {$rule['pattern']} -> {$rule['target']}: verbs do not allow {$rule['method']} (allowed: " . implode(',', $verbs) . ')';
            }
        }

        self::assertSame([], $failures, implode("\n", $failures));
    }

    private function repoPath(string $relativePath): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }
}
