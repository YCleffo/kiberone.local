<?php

namespace backend\services\security;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Yii;

final class CaptchaService
{
    public const TTL_SECONDS = 600;
    private const MIN_ANSWER = 0;

    private static array $usedNonces = [];

    private int $ttl;

    public function __construct(int $ttl = self::TTL_SECONDS)
    {
        if ($ttl < 0) {
            throw new InvalidArgumentException('Некорректный срок действия капчи.');
        }
        $this->ttl = $ttl;
    }

    /**
     * @return array{captcha_token: string, question: string, expires_in: int, expires_at: string}
     */
    public function issue(): array
    {
        $left = random_int(0, 9);
        $right = random_int(0, 9);
        $isSubtraction = random_int(0, 1) === 1;

        if ($isSubtraction) {
            if ($right > $left) {
                [$left, $right] = [$right, $left];
            }
            $answer = $left - $right;
            $operator = '-';
        } else {
            $answer = $left + $right;
            $operator = '+';
        }

        $now = time();
        $expiresAt = $now + $this->ttl;
        $payload = [
            'ah' => $this->answerHash($answer),
            'exp' => $expiresAt,
            'iat' => $now,
            'nonce' => bin2hex(random_bytes(16)),
        ];
        $encodedPayload = $this->base64UrlEncode(
            json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
        $signature = hash_hmac('sha256', $encodedPayload, $this->signingKey(), true);
        $token = $encodedPayload . '.' . $this->base64UrlEncode($signature);

        return [
            'captcha_token' => $token,
            'question' => sprintf('Сколько будет %d %s %d?', $left, $operator, $right),
            'expires_in' => $this->ttl,
            'expires_at' => date('c', $expiresAt),
        ];
    }

    /**
     * @return array{ok: bool, code?: string, message?: string}
     */
    public function verify(string $token, string $answer): array
    {
        $payload = $this->decodeToken($token);
        if ($payload === null) {
            return $this->failure('invalid_captcha', 'Неверный ответ на защитный вопрос. Обновите вопрос и попробуйте снова.');
        }

        if ((int) $payload['exp'] <= time()) {
            return $this->failure('captcha_expired', 'Срок действия вопроса истёк. Обновите вопрос.');
        }

        $nonce = (string) $payload['nonce'];
        if ($this->isNonceUsed($nonce)) {
            return $this->failure('captcha_replayed', 'Вопрос уже использован. Обновите вопрос.');
        }

        $normalized = trim($answer);
        if ($normalized === '' || !preg_match('/^-?\d+$/D', $normalized)) {
            return $this->failure('invalid_captcha', 'Неверный ответ на защитный вопрос. Обновите вопрос и попробуйте снова.');
        }

        $intAnswer = (int) $normalized;
        if ($intAnswer < self::MIN_ANSWER) {
            return $this->failure('invalid_captcha', 'Неверный ответ на защитный вопрос. Обновите вопрос и попробуйте снова.');
        }

        $providedHash = $this->answerHash($intAnswer);
        if (!hash_equals((string) $payload['ah'], $providedHash)) {
            return $this->failure('invalid_captcha', 'Неверный ответ на защитный вопрос. Обновите вопрос и попробуйте снова.');
        }

        if (!$this->consumeNonce($nonce, (int) $payload['exp'])) {
            return $this->failure('captcha_replayed', 'Вопрос уже использован. Обновите вопрос.');
        }

        return ['ok' => true];
    }

    private function decodeToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$encodedPayload, $encodedSignature] = $parts;
        $providedSignature = $this->base64UrlDecode($encodedSignature);
        if ($providedSignature === null) {
            return null;
        }

        try {
            $expectedSignature = hash_hmac('sha256', $encodedPayload, $this->signingKey(), true);
        } catch (Throwable $exception) {
            return null;
        }
        if (!hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $json = $this->base64UrlDecode($encodedPayload);
        if ($json === null) {
            return null;
        }

        $payload = json_decode($json, true);
        if (!is_array($payload)) {
            return null;
        }

        foreach (['ah', 'exp', 'iat', 'nonce'] as $requiredKey) {
            if (!array_key_exists($requiredKey, $payload)) {
                return null;
            }
        }

        if (!is_string($payload['ah']) || strlen($payload['ah']) !== 64) {
            return null;
        }
        if (!is_int($payload['exp']) || !is_int($payload['iat']) || $payload['exp'] <= 0 || $payload['iat'] <= 0) {
            return null;
        }
        if (!is_string($payload['nonce']) || strlen($payload['nonce']) < 16) {
            return null;
        }

        return $payload;
    }

    private function answerHash(int $answer): string
    {
        return hash_hmac('sha256', 'answer:' . $answer, $this->signingKey());
    }

    private function failure(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
        ];
    }

    private function isNonceUsed(string $nonce): bool
    {
        if (isset(self::$usedNonces[$nonce]) && self::$usedNonces[$nonce] > time()) {
            return true;
        }

        if (Yii::$app !== null && Yii::$app->has('cache')) {
            try {
                return (bool) Yii::$app->cache->get($this->nonceCacheKey($nonce));
            } catch (Throwable $exception) {
                return false;
            }
        }

        return false;
    }

    private function consumeNonce(string $nonce, int $expiresAt): bool
    {
        $ttl = max(1, $expiresAt - time() + 60);
        $cacheKey = $this->nonceCacheKey($nonce);

        if (Yii::$app !== null && Yii::$app->has('cache')) {
            try {
                if (!Yii::$app->cache->add($cacheKey, 1, $ttl)) {
                    return false;
                }
            } catch (Throwable $exception) {
                // Fall back to the in-process store below.
            }
        }

        if (isset(self::$usedNonces[$nonce]) && self::$usedNonces[$nonce] > time()) {
            return false;
        }
        self::$usedNonces[$nonce] = time() + $ttl;

        return true;
    }

    private function nonceCacheKey(string $nonce): string
    {
        return 'captcha:nonce:' . hash('sha256', $nonce);
    }

    private function signingKey(): string
    {
        $rawKey = trim((string) getenv('EMAIL_CHANGE_HMAC_KEY'));
        if ($rawKey === '') {
            $rawKey = trim((string) getenv('AUDIT_HMAC_KEY'));
        }
        if ($rawKey === '') {
            $rawKey = trim((string) getenv('API_SESSION_HMAC_KEY'));
        }
        if ($rawKey === '') {
            $rawKey = trim((string) getenv('COOKIE_VALIDATION_KEY'));
        }
        if ($rawKey === '' && Yii::$app !== null && Yii::$app->has('request')) {
            try {
                $request = Yii::$app->request;
                if ($request instanceof \yii\web\Request) {
                    $rawKey = trim((string) $request->cookieValidationKey);
                }
            } catch (Throwable $exception) {
                $rawKey = '';
            }
        }
        if ($rawKey === '') {
            throw new RuntimeException('Ключ подписи капчи не настроен.');
        }

        return hash('sha256', 'kiberone-captcha:' . $rawKey, true);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $padded = strtr($data, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder !== 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }
}
