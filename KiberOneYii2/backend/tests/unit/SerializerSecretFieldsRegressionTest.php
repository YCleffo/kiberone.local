<?php

namespace backend\tests\unit;

use PHPUnit\Framework\TestCase;

/**
 * Regression test: serializers never expose secret fields.
 */
final class SerializerSecretFieldsRegressionTest extends TestCase
{
    /**
     * StaffDomainSerializer must not include secret fields.
     */
    public function testStaffDomainSerializerHasNoSecretFields(): void
    {
        $source = $this->repoFile('backend/serializers/StaffDomainSerializer.php');

        $forbiddenFields = [
            "'password'",
            "'auth_key'",
            "'token'",
            "'token_hash'",
            "'storage_key'",
            "'checksum'",
        ];

        foreach ($forbiddenFields as $field) {
            // Allow the docblock mention but not in return arrays
            $this->assertStringNotContainsString(
                "=> \$" . substr($field, 1, -1),
                $source,
                "StaffDomainSerializer must not expose {$field}."
            );
        }
    }

    /**
     * AccountSerializer must not include secret fields.
     */
    public function testAccountSerializerHasNoSecretFields(): void
    {
        $source = $this->repoFile('backend/serializers/AccountSerializer.php');

        $this->assertStringNotContainsString("'password'", $source);
        $this->assertStringNotContainsString("'auth_key'", $source);
        $this->assertStringNotContainsString("'token'", $source);
        $this->assertStringNotContainsString("'token_hash'", $source);
    }

    /**
     * Admins model fields() must strip password and never expose auth_key.
     */
    public function testAdminsModelFieldsStripSecrets(): void
    {
        $source = $this->repoFile('backend/models/traits/IdentityLifecycleTrait.php');

        $this->assertStringContainsString("unset(\$fields['password'])", $source);
        $this->assertStringNotContainsString("auth_key", $source);
        $this->assertStringContainsString('use IdentityLifecycleTrait', $this->repoFile('backend/models/Admins.php'));
    }

    /**
     * StaffDomainSerializer must exist with all required domain methods.
     */
    public function testStaffDomainSerializerHasRequiredMethods(): void
    {
        $source = $this->repoFile('backend/serializers/StaffDomainSerializer.php');

        $required = [
            'public static function group(',
            'public static function groups(',
            'public static function staffUser(',
            'public static function student(',
            'public static function students(',
            'public static function module(',
            'public static function modules(',
            'public static function trainer(',
            'public static function attendance(',
            'public static function attendanceList(',
            'public static function task(',
            'public static function avatarResult(',
        ];

        foreach ($required as $method) {
            $this->assertStringContainsString($method, $source);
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
