<?php

namespace backend\services\chat;

use RuntimeException;

final class ChatKeyEnvelopeService
{
    public const CRYPTO_VERSION = 1;

    private const CIPHER = 'aes-256-gcm';
    private const NONCE_BYTES = 12;
    private const TAG_BYTES = 16;
    private const ACTIVE_KEY_ENV = 'CHAT_KEY_ENCRYPTION_KEY';
    private const ACTIVE_KID_ENV = 'CHAT_KEY_ENCRYPTION_KID';
    private const KEYRING_ENV = 'CHAT_KEY_ENCRYPTION_KEYS';

    /**
     * @return array{ciphertext:string,kid:string,crypto_version:int}
     */
    public function wrap(string $plainKey): array
    {
        $plainKey = trim($plainKey);
        if ($plainKey === '') {
            throw new RuntimeException('Ключ шифрования чата пустой.');
        }

        $kid = $this->activeKid();
        $nonce = random_bytes(self::NONCE_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plainKey,
            self::CIPHER,
            $this->activeKey(),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $this->aad($kid),
            self::TAG_BYTES
        );

        if ($ciphertext === false || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('Не удалось зашифровать ключ чата.');
        }

        return [
            'ciphertext' => implode('.', [
                'v' . self::CRYPTO_VERSION,
                self::base64UrlEncode($nonce),
                self::base64UrlEncode($tag),
                self::base64UrlEncode($ciphertext),
            ]),
            'kid' => $kid,
            'crypto_version' => self::CRYPTO_VERSION,
        ];
    }

    public function unwrap(string $envelope, string $kid, int $cryptoVersion): string
    {
        if ($cryptoVersion !== self::CRYPTO_VERSION) {
            throw new RuntimeException('Unsupported chat key crypto version.');
        }

        $parts = explode('.', $envelope);
        if (count($parts) !== 4 || $parts[0] !== 'v' . self::CRYPTO_VERSION) {
            throw new RuntimeException('Malformed chat key envelope.');
        }

        $nonce = self::base64UrlDecode($parts[1]);
        $tag = self::base64UrlDecode($parts[2]);
        $ciphertext = self::base64UrlDecode($parts[3]);
        if ($nonce === null || $tag === null || $ciphertext === null) {
            throw new RuntimeException('Malformed chat key envelope encoding.');
        }

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->keyForKid($kid),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $this->aad($kid)
        );

        if ($plain === false) {
            throw new RuntimeException('Не удалось расшифровать ключ чата.');
        }

        return $plain;
    }

    private function activeKid(): string
    {
        $kid = trim((string)getenv(self::ACTIVE_KID_ENV));
        if ($kid === '') {
            if ($this->isDevFallbackAllowed()) {
                return 'local-dev';
            }
            throw new RuntimeException(self::ACTIVE_KID_ENV . ' is not configured.');
        }
        if (strlen($kid) > 64) {
            throw new RuntimeException(self::ACTIVE_KID_ENV . ' is too long.');
        }

        return $kid;
    }

    private function activeKey(): string
    {
        $key = trim((string)getenv(self::ACTIVE_KEY_ENV));
        if ($key === '') {
            if ($this->isDevFallbackAllowed()) {
                return hash('sha256', 'kiberone-local-dev-chat-key', true);
            }
            throw new RuntimeException(self::ACTIVE_KEY_ENV . ' is not configured.');
        }

        return $this->parseKey($key, self::ACTIVE_KEY_ENV);
    }

    private function keyForKid(string $kid): string
    {
        if (hash_equals($this->activeKid(), $kid)) {
            return $this->activeKey();
        }

        if ($kid === 'local-dev' && $this->isDevFallbackAllowed()) {
            return hash('sha256', 'kiberone-local-dev-chat-key', true);
        }

        $keyringJson = trim((string)getenv(self::KEYRING_ENV));
        if ($keyringJson === '') {
            throw new RuntimeException('ID ключа чата недоступен в хранилище ключей.');
        }

        $keyring = json_decode($keyringJson, true);
        if (!is_array($keyring) || !isset($keyring[$kid]) || !is_string($keyring[$kid])) {
            throw new RuntimeException('ID ключа чата недоступен в хранилище ключей.');
        }

        return $this->parseKey($keyring[$kid], self::KEYRING_ENV . '[' . $kid . ']');
    }

    private function isDevFallbackAllowed(): bool
    {
        $enabled = getenv('CHAT_KEY_ALLOW_DEV_FALLBACK');
        if ($enabled !== false && $enabled !== '') {
            return filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
        }

        $env = getenv('YII_ENV') ?: (defined('YII_ENV') ? YII_ENV : 'prod');
        return $env === 'dev' || $env === 'test';
    }

    private function parseKey(string $value, string $source): string
    {
        if (strpos($value, 'base64:') === 0) {
            $decoded = base64_decode(substr($value, 7), true);
            if ($decoded === false) {
                throw new RuntimeException($source . ' is not valid base64.');
            }
            $value = $decoded;
        } elseif (strpos($value, 'hex:') === 0) {
            $decoded = hex2bin(substr($value, 4));
            if ($decoded === false) {
                throw new RuntimeException($source . ' is not valid hex.');
            }
            $value = $decoded;
        }

        if (strlen($value) !== 32) {
            throw new RuntimeException($source . ' должен декодироваться ровно в 32 байта.');
        }

        return $value;
    }

    private function aad(string $kid): string
    {
        return 'kiberone.chat-key-envelope.v1|' . $kid;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $padding = strlen($value) % 4;
        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
