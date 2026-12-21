<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

final class OpenApiContractTest extends TestCase
{
    private function rootPath(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * @return array<string,mixed>
     */
    private function loadSpec(): array
    {
        $path = $this->rootPath() . '/backend/web/openapi.yaml';
        self::assertFileExists($path);
        if (function_exists('yaml_parse_file')) {
            $spec = yaml_parse_file($path);
            self::assertIsArray($spec, 'openapi.yaml must contain valid YAML');
            return $spec;
        }
        // Fallback: JSON-compatible YAML is not guaranteed, but fail clearly when parser is unavailable.
        self::fail('PHP yaml extension is required to parse openapi.yaml');
    }

    /**
     * @return array<string,string> "METHOD /path" => target
     */
    private function backendOperations(): array
    {
        $main = file_get_contents($this->rootPath() . '/backend/config/main.php');
        self::assertIsString($main);
        preg_match_all(
            "/'((?:GET|POST|PUT|PATCH|DELETE|OPTIONS)\\s+api\\/v1\\/[^']*)'\\s*=>\\s*'([^']+)'/",
            $main,
            $matches,
            PREG_SET_ORDER
        );

        $operations = [];
        foreach ($matches as $match) {
            [$method, $pattern] = preg_split('/\s+/', $match[1], 2);
            $method = strtoupper($method);
            if ($method === 'OPTIONS') {
                continue;
            }
            $path = preg_replace('#^api/v1#', '', $pattern);
            $path = preg_replace('/<([a-zA-Z_][a-zA-Z0-9_]*)(?::[^>]+)?>/', '{$1}', $path);
            if (str_contains($path, '{path}')) {
                continue;
            }
            $key = $method . ' ' . $path;
            if (!isset($operations[$key])) {
                $operations[$key] = $match[2];
            }
        }
        ksort($operations);

        return $operations;
    }

    /**
     * @param array<string,mixed> $spec
     * @return array<int,array{method:string,path:string,operation:array<string,mixed>}>
     */
    private function documentedOperations(array $spec): array
    {
        $operations = [];
        foreach (($spec['paths'] ?? []) as $path => $pathItem) {
            foreach ($pathItem as $method => $operation) {
                $methodUpper = strtoupper((string)$method);
                if (!in_array($methodUpper, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    continue;
                }
                $operations[] = ['method' => $methodUpper, 'path' => (string)$path, 'operation' => $operation];
            }
        }
        return $operations;
    }

    public function testOpenApiDocumentCoversEveryBackendRoute(): void
    {
        $spec = $this->loadSpec();
        self::assertSame('3.0.3', $spec['openapi'] ?? null);
        self::assertArrayHasKey('info', $spec);
        self::assertArrayHasKey('paths', $spec);
        self::assertNotEmpty($spec['servers'] ?? []);

        $expected = $this->backendOperations();
        $documented = [];
        foreach ($this->documentedOperations($spec) as $item) {
            $documented[$item['method'] . ' ' . $item['path']] = true;
        }

        $missing = array_diff(array_keys($expected), array_keys($documented));
        $extra = array_diff(array_keys($documented), array_keys($expected));

        self::assertSame([], array_values($missing), 'OpenAPI is missing backend routes: ' . implode(', ', $missing));
        self::assertSame([], array_values($extra), 'OpenAPI documents routes absent in backend: ' . implode(', ', $extra));
    }

    public function testEveryOperationHasUniqueIdMetadataSecurityAndResponses(): void
    {
        $spec = $this->loadSpec();
        $seenIds = [];
        foreach ($this->documentedOperations($spec) as $item) {
            $key = $item['method'] . ' ' . $item['path'];
            $op = $item['operation'];

            self::assertNotEmpty($op['summary'] ?? null, "{$key}: summary missing");
            self::assertNotEmpty($op['tags'] ?? null, "{$key}: tags missing");
            self::assertNotEmpty($op['responses'] ?? null, "{$key}: responses missing");

            $operationId = (string)($op['operationId'] ?? '');
            self::assertNotSame('', $operationId, "{$key}: operationId missing");
            self::assertMatchesRegularExpression('/^[a-zA-Z][a-zA-Z0-9_]*$/', $operationId, "{$key}: operationId must match ^[a-zA-Z][a-zA-Z0-9_]*$");
            self::assertArrayNotHasKey($operationId, $seenIds, "{$key}: duplicate operationId {$operationId}");
            $seenIds[$operationId] = $key;

            self::assertArrayHasKey('security', $op, "{$key}: security key must be explicit");
            self::assertArrayHasKey('x-required-roles', $op, "{$key}: x-required-roles missing");
            self::assertNotEmpty($op['x-required-roles'], "{$key}: x-required-roles empty");

            $scope = (string)($op['x-access-scope'] ?? '');
            if ($scope === 'public') {
                self::assertSame([], $op['security'], "{$key}: public endpoint must have empty security");
            } else {
                $schemeNames = [];
                foreach ($op['security'] as $requirement) {
                    foreach (array_keys($requirement) as $schemeName) {
                        $schemeNames[] = $schemeName;
                    }
                }
                self::assertContains('bearerAuth', $schemeNames, "{$key}: bearerAuth security missing");
                self::assertContains('apiSessionCookie', $schemeNames, "{$key}: apiSessionCookie security missing");
            }

            $responses = $op['responses'];
            self::assertTrue(
                isset($responses['200']) || isset($responses['201']),
                "{$key}: success response 200/201 missing"
            );
            self::assertArrayHasKey('500', $responses, "{$key}: 500 response missing");
        }
    }

    public function testAllRefsResolveAndKeySchemasExist(): void
    {
        $spec = $this->loadSpec();
        $components = $spec['components'] ?? [];
        self::assertArrayHasKey('securitySchemes', $components);
        self::assertArrayHasKey('bearerAuth', $components['securitySchemes']);
        self::assertArrayHasKey('apiSessionCookie', $components['securitySchemes']);
        self::assertArrayHasKey('schemas', $components);
        self::assertArrayHasKey('responses', $components);

        $refs = [];
        $collect = static function (mixed $value) use (&$collect, &$refs): void {
            if (!is_array($value)) {
                return;
            }
            if (isset($value['$ref']) && is_string($value['$ref'])) {
                $refs[] = $value['$ref'];
            }
            foreach ($value as $child) {
                $collect($child);
            }
        };
        $collect($spec);

        self::assertNotEmpty($refs);
        foreach (array_unique($refs) as $ref) {
            self::assertStringStartsWith('#/', $ref);
            $parts = explode('/', substr($ref, 2));
            $node = $spec;
            foreach ($parts as $part) {
                self::assertIsArray($node, "Ref {$ref} is invalid");
                self::assertArrayHasKey($part, $node, "Unresolved ref {$ref}");
                $node = $node[$part];
            }
        }

        foreach (['ErrorResponse', 'GenericSuccess', 'LoginRequest', 'BirthdayListResponse', 'Task', 'AttendanceSaveRequest'] as $schema) {
            self::assertArrayHasKey($schema, $components['schemas']);
        }
    }

    public function testFrontendApiConfigEndpointsAreDocumentedInOpenApi(): void
    {
        $spec = $this->loadSpec();
        $apiConfigPath = dirname(__DIR__, 4) . '/KiberOne/src/apiConfig.js';
        if (!is_file($apiConfigPath)) {
            self::markTestSkipped('Frontend apiConfig.js not found');
        }
        $source = file_get_contents($apiConfigPath);
        self::assertIsString($source);
        preg_match_all('/apiV1Url\(\s*[`\'"]([^`\'"]+)[`\'"]/', $source, $matches);

        $documentedPaths = array_keys($spec['paths'] ?? []);
        $endpoints = [];
        foreach ($matches[1] as $raw) {
            $path = preg_replace('/\$\{[^}]+\}/', '{id}', $raw);
            $path = preg_replace('/\{id\}/', '{id}', $path);
            $endpoints[$path] = true;
        }
        self::assertNotEmpty($endpoints);

        foreach (array_keys($endpoints) as $endpoint) {
            if (str_contains($endpoint, '{id}')) {
                $pattern = '#^' . preg_quote($endpoint, '#') . '$#';
                $pattern = str_replace('\{id\}', '\{[^/}]+\}', $pattern);
                $matched = false;
                foreach ($documentedPaths as $docPath) {
                    if (preg_match($pattern, $docPath)) {
                        $matched = true;
                        break;
                    }
                }
                self::assertTrue($matched, "Frontend endpoint {$endpoint} has no documented OpenAPI path");
            } else {
                self::assertContains($endpoint, $documentedPaths, "Frontend endpoint {$endpoint} is absent in OpenAPI");
            }
        }
    }
}
