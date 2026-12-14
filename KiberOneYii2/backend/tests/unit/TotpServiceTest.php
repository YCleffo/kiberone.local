<?php

namespace backend\tests\unit;

use backend\services\auth\TotpService;
use PHPUnit\Framework\TestCase;

final class TotpServiceTest extends TestCase
{
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function testRfc6238Sha1TestVectors(): void
    {
        $vectors = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];

        foreach ($vectors as $timestamp => $expected) {
            self::assertSame(
                $expected,
                TotpService::generateCode(self::RFC_SECRET, $timestamp, 30, 8),
                'RFC 6238 vector failed for timestamp ' . $timestamp
            );
            self::assertTrue(TotpService::verifyCode(self::RFC_SECRET, $expected, $timestamp, 1, 8));
        }
    }

    public function testSecretGenerationAndBase32RoundTrip(): void
    {
        $secret = TotpService::generateSecret(20);
        self::assertSame(32, strlen($secret));
        self::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);
        self::assertSame(20, strlen(TotpService::base32Decode($secret)));

        $secret2 = TotpService::generateSecret();
        self::assertNotSame($secret, $secret2);

        self::assertSame('12345678901234567890', TotpService::base32Decode(self::RFC_SECRET));
        self::assertSame(
            self::RFC_SECRET,
            TotpService::base32Encode('12345678901234567890')
        );
    }

    public function testVerifyCodeWindowAndValidation(): void
    {
        $timestamp = 1700000000;
        $code = TotpService::generateCode(self::RFC_SECRET, $timestamp);

        self::assertTrue(TotpService::verifyCode(self::RFC_SECRET, $code, $timestamp));
        self::assertTrue(TotpService::verifyCode(self::RFC_SECRET, $code, $timestamp + 30));
        self::assertTrue(TotpService::verifyCode(self::RFC_SECRET, $code, $timestamp - 30));
        self::assertFalse(TotpService::verifyCode(self::RFC_SECRET, $code, $timestamp + 60));
        self::assertFalse(TotpService::verifyCode(self::RFC_SECRET, $code, $timestamp - 60));
        self::assertFalse(TotpService::verifyCode(self::RFC_SECRET, '000000', $timestamp));
        self::assertFalse(TotpService::verifyCode(self::RFC_SECRET, 'abcdef', $timestamp));
        self::assertFalse(TotpService::verifyCode('not-base32!', $code, $timestamp));
    }

    public function testProvisioningUri(): void
    {
        $secret = 'JBSWY3DPEHPK3PXP';
        $uri = TotpService::provisioningUri($secret, 'admin@example.com');

        self::assertSame(
            'otpauth://totp/KiberOne:admin%40example.com?secret=' . $secret . '&issuer=KiberOne',
            $uri
        );
    }

    public function testRecoveryCodeGenerationHashingAndConsumption(): void
    {
        $codes = TotpService::generateRecoveryCodes(8);
        self::assertCount(8, $codes);
        self::assertCount(8, array_unique($codes));
        foreach ($codes as $code) {
            self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code);
        }

        $hashes = TotpService::hashRecoveryCodes($codes);
        self::assertCount(8, $hashes);
        self::assertNotSame(TotpService::normalizeRecoveryCode($codes[0]), $hashes[0]);
        self::assertTrue(TotpService::verifyRecoveryCode(strtolower($codes[0]), $hashes));

        $remaining = TotpService::consumeRecoveryCode($codes[0], $hashes);
        self::assertIsArray($remaining);
        self::assertCount(7, $remaining);
        self::assertFalse(TotpService::verifyRecoveryCode($codes[0], $remaining));
        self::assertTrue(TotpService::verifyRecoveryCode($codes[1], $remaining));

        self::assertNull(TotpService::consumeRecoveryCode('AAAA-BBBB', $hashes));
    }
}
