<?php

namespace backend\components\audit;

final class AuditRedactor
{
    private const SENSITIVE_KEY_PATTERN = '/password|pass|token|hash|auth_key|secret|code|key|cookie|authorization|body|message|content|storage_key/i';
    private const MAX_DEPTH = 5;
    private const MAX_STRING_LENGTH = 500;
    private const MAX_JSON_BYTES = 12000;

    /**
     * @param mixed $value
     * @param int $depth
     * @return mixed
     */
    public function redact($value, int $depth = 0)
    {
        if ($depth > self::MAX_DEPTH) {
            return '[depth-limit]';
        }

        if (is_array($value)) {
            $clean = [];
            foreach ($value as $key => $item) {
                $keyString = is_string($key) ? $key : (string)$key;
                if (preg_match(self::SENSITIVE_KEY_PATTERN, $keyString)) {
                    $clean[$key] = '[redacted]';
                    continue;
                }
                $clean[$key] = $this->redact($item, $depth + 1);
            }

            return $this->trimPayload($clean);
        }

        if (is_string($value)) {
            return mb_substr($value, 0, self::MAX_STRING_LENGTH);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return '[unsupported]';
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    public function encode($value): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode($this->redact($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function hmac(?string $value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        $key = (string)getenv('AUDIT_HMAC_KEY');
        if ($key === '') {
            $key = (string)getenv('COOKIE_VALIDATION_KEY');
        }
        if ($key === '') {
            $key = 'local-audit-development-key';
        }

        return hash_hmac('sha256', $value, $key);
    }

    private function trimPayload(array $payload): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false && strlen($json) <= self::MAX_JSON_BYTES) {
            return $payload;
        }

        return ['truncated' => true, 'keys' => array_slice(array_keys($payload), 0, 50)];
    }
}
