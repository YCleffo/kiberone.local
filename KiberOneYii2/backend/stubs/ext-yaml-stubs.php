<?php

/**
 * Stubs for the ext-yaml extension for static analysis (intelephense/phpstan).
 * The file is never included at runtime; declarations are guarded so that an
 * accidental include on a machine with ext-yaml loaded cannot fatal.
 */

if (!defined('YAML_UTF8_ENCODING')) {
    define('YAML_UTF8_ENCODING', 1);
}

if (!defined('YAML_ANY_BREAK')) {
    define('YAML_ANY_BREAK', 2);
}

if (!function_exists('yaml_parse_file')) {
    /** @return array<mixed>|false */
    function yaml_parse_file(string $filename, int $encoding = YAML_UTF8_ENCODING, int $offset = 0, mixed &$error = null)
    {
        return false;
    }
}

if (!function_exists('yaml_emit')) {
    /** @param array<mixed> $data */
    function yaml_emit(array $data, int $encoding = YAML_UTF8_ENCODING, int $break = YAML_ANY_BREAK): string|false
    {
        return false;
    }
}