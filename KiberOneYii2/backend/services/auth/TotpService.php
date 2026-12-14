<?php

namespace backend\services\auth;

use InvalidArgumentException;

/**
 * RFC 6238 TOTP (SHA1, 30s period, 6 digits) and recovery-code helpers.
 * Pure PHP implementation with no external dependencies.
 */
final class TotpService
{
    public const ISSUER = 'KiberOne';
    public const PERIOD = 30;
    public const DIGITS = 6;
    public const WINDOW = 1;
    public const RECOVERY_CODE_COUNT = 8;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generateSecret(int $bytes = 20): string
    {
        if ($bytes <= 0) {
            throw new InvalidArgumentException('Secret length must be positive.');
        }

        return self::base32Encode(random_bytes($bytes));
    }

    public static function base32Encode(string $data, bool $padding = false): string
    {
        if ($data === '') {
            return '';
        }

        $bits = '';
        $length = strlen($data);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }

        $encoded = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i < $bitLength; $i += 5) {
            $chunk = substr($bits, $i, 5);
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $encoded .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        if ($padding && strlen($encoded) % 8 !== 0) {
            $encoded .= str_repeat('=', 8 - (strlen($encoded) % 8));
        }

        return $encoded;
    }

    public static function base32Decode(string $encoded): string
    {
        $clean = strtoupper(preg_replace('/\s+/', '', $encoded) ?? '');
        $clean = rtrim($clean, '=');
        if ($clean === '') {
            return '';
        }

        $bits = '';
        $length = strlen($clean);
        for ($i = 0; $i < $length; $i++) {
            $position = strpos(self::BASE32_ALPHABET, $clean[$i]);
            if ($position === false) {
                throw new InvalidArgumentException('Invalid base32 character.');
            }
            $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
        }

        $decoded = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i + 8 <= $bitLength; $i += 8) {
            $decoded .= chr(bindec(substr($bits, $i, 8)));
        }

        return $decoded;
    }

    public static function hotp(string $secret, int $counter, int $digits = self::DIGITS): string
    {
        if ($counter < 0) {
            throw new InvalidArgumentException('Counter must not be negative.');
        }
        if ($digits < 6 || $digits > 10) {
            throw new InvalidArgumentException('Unsupported OTP length.');
        }

        $key = self::base32Decode($secret);
        if ($key === '') {
            throw new InvalidArgumentException('Secret is empty.');
        }

        $binaryCounter = pack('J', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        );

        $modulo = 10 ** $digits;
        $code = (string)($binary % $modulo);

        return str_pad($code, $digits, '0', STR_PAD_LEFT);
    }

    public static function generateCode(
        string $secret,
        ?int $timestamp = null,
        int $period = self::PERIOD,
        int $digits = self::DIGITS
    ): string {
        $timestamp = $timestamp ?? time();
        $counter = (int)floor($timestamp / max(1, $period));

        return self::hotp($secret, $counter, $digits);
    }

    public static function codeAt(string $secret, int $timestamp, int $digits = self::DIGITS): string
    {
        return self::generateCode($secret, $timestamp, self::PERIOD, $digits);
    }

    public static function verifyCode(
        string $secret,
        string $code,
        ?int $timestamp = null,
        int $window = self::WINDOW,
        int $digits = self::DIGITS
    ): bool {
        $code = preg_replace('/\s+/', '', trim($code)) ?? '';
        if (!preg_match('/^\d{' . $digits . '}$/', $code)) {
            return false;
        }

        $timestamp = $timestamp ?? time();
        $counter = (int)floor($timestamp / self::PERIOD);
        $window = max(0, $window);

        try {
            for ($offset = -$window; $offset <= $window; $offset++) {
                $candidateCounter = $counter + $offset;
                if ($candidateCounter < 0) {
                    continue;
                }
                $expected = self::hotp($secret, $candidateCounter, $digits);
                if (hash_equals($expected, $code)) {
                    return true;
                }
            }
        } catch (\Throwable $exception) {
            return false;
        }

        return false;
    }

    public static function provisioningUri(
        string $secret,
        string $email,
        string $issuer = self::ISSUER,
        string $algorithm = 'SHA1',
        int $digits = self::DIGITS,
        int $period = self::PERIOD
    ): string {
        $account = rawurlencode(trim($email));

        return 'otpauth://totp/'
            . $issuer . ':' . $account
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer);
    }

    /**
     * @return string[]
     */
    public static function generateRecoveryCodes(int $count = self::RECOVERY_CODE_COUNT): array
    {
        $count = max(1, $count);
        $codes = [];
        while (count($codes) < $count) {
            $raw = '';
            for ($i = 0; $i < 8; $i++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
            }
            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $codes[$formatted] = $formatted;
        }

        return array_values($codes);
    }

    public static function normalizeRecoveryCode(string $code): string
    {
        $normalized = strtoupper($code);
        $normalized = preg_replace('/[^A-Z0-9]/', '', $normalized) ?? '';

        return $normalized;
    }

    public static function hashRecoveryCode(string $code): string
    {
        $normalized = self::normalizeRecoveryCode($code);
        if ($normalized === '') {
            return '';
        }

        return password_hash($normalized, PASSWORD_DEFAULT);
    }

    /**
     * @param string[] $codes
     * @return string[]
     */
    public static function hashRecoveryCodes(array $codes): array
    {
        $hashes = [];
        foreach ($codes as $code) {
            $hash = self::hashRecoveryCode((string)$code);
            if ($hash !== '') {
                $hashes[] = $hash;
            }
        }

        return $hashes;
    }

    /**
     * Returns remaining hashes when the code matches, or null otherwise.
     *
     * @param string[] $hashes
     * @return string[]|null
     */
    public static function consumeRecoveryCode(string $code, array $hashes): ?array
    {
        $normalized = self::normalizeRecoveryCode($code);
        if ($normalized === '') {
            return null;
        }

        $remaining = [];
        $matched = false;
        foreach ($hashes as $index => $hash) {
            if (!$matched && is_string($hash) && $hash !== '' && password_verify($normalized, $hash)) {
                $matched = true;
                continue;
            }
            $remaining[] = $hash;
        }
        unset($index);

        return $matched ? array_values($remaining) : null;
    }

    /**
     * @param string[] $hashes
     */
    public static function verifyRecoveryCode(string $code, array $hashes): bool
    {
        return self::consumeRecoveryCode($code, $hashes) !== null;
    }
}
