<?php

namespace backend\services\auth;

use app\models\Admins;
use backend\components\LockedQuery;
use RuntimeException;
use Throwable;
use Yii;
use yii\db\Query;

final class TwoFactorService
{
    private const ENCRYPTION_PREFIX = 'v1:';

    public function isEnabled(Admins $admin): bool
    {
        if (!$admin->hasAttribute('totp_enabled')) {
            return false;
        }

        return (int)$admin->getAttribute('totp_enabled') === 1;
    }

    /**
     * @return array{enabled:bool,enabledAt:?string,recoveryCodesRemaining:int}
     */
    public function status(Admins $admin): array
    {
        $enabledAt = $admin->hasAttribute('totp_enabled_at')
            ? $admin->getAttribute('totp_enabled_at')
            : null;

        return [
            'enabled' => $this->isEnabled($admin),
            'enabledAt' => $enabledAt !== null && $enabledAt !== '' ? (string)$enabledAt : null,
            'recoveryCodesRemaining' => count($this->recoveryCodeHashes($admin)),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function beginSetup(Admins $admin): array
    {
        $missing = $this->missingColumns($admin);
        if ($missing !== []) {
            return $this->fail('two_factor_unavailable', 'Двухфакторная аутентификация недоступна: не применены миграции.', 503);
        }
        if ($this->isEnabled($admin)) {
            return $this->fail('two_factor_already_enabled', 'Двухфакторная аутентификация уже включена.', 409);
        }

        try {
            $secret = TotpService::generateSecret();
            $encrypted = $this->encryptSecret($secret);
        } catch (Throwable $exception) {
            Yii::warning(['event' => 'two_factor_setup_secret_failed', 'message' => $exception->getMessage()], __METHOD__);
            return $this->fail('two_factor_unavailable', 'Не удалось подготовить секрет двухфакторной аутентификации.', 503);
        }

        $admin->setAttribute('totp_secret', $encrypted);
        $admin->setAttribute('totp_enabled', 0);
        $admin->setAttribute('totp_enabled_at', null);
        $admin->setAttribute('totp_recovery_codes', null);

        if (!$admin->save(false, ['totp_secret', 'totp_enabled', 'totp_enabled_at', 'totp_recovery_codes'])) {
            return $this->fail('two_factor_save_failed', 'Не удалось сохранить настройки двухфакторной аутентификации.', 500);
        }

        return [
            'success' => true,
            'secret' => $secret,
            'otpauth_uri' => TotpService::provisioningUri($secret, (string)$admin->email, TotpService::ISSUER),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function confirmSetup(Admins $admin, string $code): array
    {
        $missing = $this->missingColumns($admin);
        if ($missing !== []) {
            return $this->fail('two_factor_unavailable', 'Двухфакторная аутентификация недоступна: не применены миграции.', 503);
        }
        if ($this->isEnabled($admin)) {
            return $this->fail('two_factor_already_enabled', 'Двухфакторная аутентификация уже включена.', 409);
        }

        $encryptedSecret = trim((string)($admin->getAttribute('totp_secret') ?? ''));
        if ($encryptedSecret === '') {
            return $this->fail('two_factor_setup_required', 'Сначала запустите настройку двухфакторной аутентификации.', 422);
        }

        $secret = $this->decryptSecret($encryptedSecret);
        if ($secret === null || !TotpService::verifyCode($secret, trim($code))) {
            return $this->fail('invalid_two_factor_code', 'Неверный код двухфакторной аутентификации.', 422);
        }

        $recoveryCodes = TotpService::generateRecoveryCodes();
        $hashes = TotpService::hashRecoveryCodes($recoveryCodes);
        $enabledAt = date('Y-m-d H:i:s');

        $admin->setAttribute('totp_recovery_codes', json_encode($hashes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $admin->setAttribute('totp_enabled', 1);
        $admin->setAttribute('totp_enabled_at', $enabledAt);

        if (!$admin->save(false, ['totp_recovery_codes', 'totp_enabled', 'totp_enabled_at'])) {
            return $this->fail('two_factor_save_failed', 'Не удалось включить двухфакторную аутентификацию.', 500);
        }

        return [
            'success' => true,
            'enabled' => true,
            'enabled_at' => $enabledAt,
            'recovery_codes' => $recoveryCodes,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function disable(Admins $admin, string $password, string $code): array
    {
        $missing = $this->missingColumns($admin);
        if ($missing !== []) {
            return $this->fail('two_factor_unavailable', 'Двухфакторная аутентификация недоступна: не применены миграции.', 503);
        }
        if (!$this->isEnabled($admin)) {
            return $this->fail('two_factor_not_enabled', 'Двухфакторная аутентификация не включена.', 409);
        }

        $password = (string)$password;
        if ($password === '' || !Yii::$app->security->validatePassword($password, (string)$admin->password)) {
            return $this->fail('invalid_password', 'Неверный пароль.', 422);
        }

        $verification = $this->verifySecondFactor($admin, $code);
        if (empty($verification['success'])) {
            return $this->fail('invalid_two_factor_code', 'Неверный код двухфакторной аутентификации.', 422);
        }

        $admin->setAttribute('totp_secret', null);
        $admin->setAttribute('totp_enabled', 0);
        $admin->setAttribute('totp_recovery_codes', null);
        $admin->setAttribute('totp_enabled_at', null);

        if (!$admin->save(false, ['totp_secret', 'totp_enabled', 'totp_recovery_codes', 'totp_enabled_at'])) {
            return $this->fail('two_factor_save_failed', 'Не удалось отключить двухфакторную аутентификацию.', 500);
        }

        return [
            'success' => true,
            'enabled' => false,
        ];
    }

    /**
     * Verifies a TOTP code or consumes a recovery code.
     *
     * @return array<string,mixed>
     */
    public function verifySecondFactor(Admins $admin, string $code): array
    {
        if (!$this->isEnabled($admin)) {
            return ['success' => false, 'message' => 'Двухфакторная аутентификация не включена.'];
        }

        $code = trim($code);
        if ($code === '') {
            return ['success' => false, 'message' => 'Требуется код двухфакторной аутентификации.'];
        }

        $db = Admins::getDb();
        return $db->transaction(function () use ($admin, $code, $db): array {
            // Read the latest state of the account while serializing recovery-code use.
            $rows = LockedQuery::all((new Query())->from(Admins::tableName())->where(['id' => (int)$admin->id]), $db);
            if ($rows === []) {
                return ['success' => false, 'message' => 'Аккаунт не найден.'];
            }
            $current = Admins::instantiate($rows[0]);
            Admins::populateRecord($current, $rows[0]);
            if (!$this->isEnabled($current) || !hash_equals((string)$admin->password, (string)$current->password)) {
                return ['success' => false, 'message' => 'Данные аутентификации изменились. Войдите заново.'];
            }

            $encryptedSecret = trim((string)($current->getAttribute('totp_secret') ?? ''));
            if ($encryptedSecret !== '') {
                $secret = $this->decryptSecret($encryptedSecret);
                if ($secret !== null && TotpService::verifyCode($secret, $code)) {
                    return ['success' => true, 'method' => 'totp'];
                }
            }

            $remaining = TotpService::consumeRecoveryCode($code, $this->recoveryCodeHashes($current));
            if ($remaining !== null) {
                $value = json_encode($remaining, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $current->setAttribute('totp_recovery_codes', $value);
                if (!$current->save(false, ['totp_recovery_codes'])) {
                    return ['success' => false, 'message' => 'Не удалось сохранить использование резервного кода.'];
                }
                $admin->setAttribute('totp_recovery_codes', $value);
                $admin->setOldAttribute('totp_recovery_codes', $value);
                return ['success' => true, 'method' => 'recovery'];
            }

            return ['success' => false, 'message' => 'Неверный код двухфакторной аутентификации.'];
        });
    }

    /**
     * @return string[]
     */
    public function recoveryCodeHashes(Admins $admin): array
    {
        if (!$admin->hasAttribute('totp_recovery_codes')) {
            return [];
        }

        $raw = $admin->getAttribute('totp_recovery_codes');
        if (is_array($raw)) {
            $decoded = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
        } else {
            return [];
        }

        if (!is_array($decoded)) {
            return [];
        }

        $hashes = [];
        foreach ($decoded as $hash) {
            if (is_string($hash) && $hash !== '') {
                $hashes[] = $hash;
            }
        }

        return $hashes;
    }

    public function encryptSecret(string $secret): string
    {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $secret,
            'aes-256-gcm',
            $this->encryptionKey(),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag
        );
        if ($ciphertext === false) {
            throw new RuntimeException('Не удалось зашифровать секрет 2FA.');
        }

        return self::ENCRYPTION_PREFIX . base64_encode($nonce . $tag . $ciphertext);
    }

    public function decryptSecret(string $encoded): ?string
    {
        $encoded = trim($encoded);
        if (!str_starts_with($encoded, self::ENCRYPTION_PREFIX)) {
            return null;
        }

        $payload = base64_decode(substr($encoded, strlen(self::ENCRYPTION_PREFIX)), true);
        if ($payload === false || strlen($payload) <= 28) {
            return null;
        }

        $nonce = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $ciphertext = substr($payload, 28);

        try {
            $plaintext = openssl_decrypt(
                $ciphertext,
                'aes-256-gcm',
                $this->encryptionKey(),
                OPENSSL_RAW_DATA,
                $nonce,
                $tag
            );
        } catch (Throwable $exception) {
            return null;
        }

        return $plaintext === false ? null : $plaintext;
    }

    private function encryptionKey(): string
    {
        $rawKey = trim((string)getenv('API_SESSION_HMAC_KEY'));
        if ($rawKey === '') {
            $rawKey = trim((string)getenv('COOKIE_VALIDATION_KEY'));
        }
        if ($rawKey === '' && Yii::$app !== null && Yii::$app->has('request') && Yii::$app->request instanceof \yii\web\Request) {
            $rawKey = trim((string)Yii::$app->request->cookieValidationKey);
        }
        if ($rawKey === '') {
            throw new RuntimeException('Ключ шифрования 2FA не настроен.');
        }

        return hash('sha256', 'kiberone-2fa-secret:' . $rawKey, true);
    }

    /**
     * @return string[]
     */
    private function missingColumns(Admins $admin): array
    {
        $missing = [];
        foreach (['totp_secret', 'totp_enabled', 'totp_recovery_codes', 'totp_enabled_at'] as $column) {
            if (!$admin->hasAttribute($column)) {
                $missing[] = $column;
            }
        }

        return $missing;
    }

    /**
     * @return array<string,mixed>
     */
    private function fail(string $code, string $message, int $status): array
    {
        return [
            'success' => false,
            'code' => $code,
            'message' => $message,
            'status' => $status,
        ];
    }
}
