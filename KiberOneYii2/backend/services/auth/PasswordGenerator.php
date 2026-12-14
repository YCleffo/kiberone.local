<?php

namespace backend\services\auth;

use InvalidArgumentException;
use RuntimeException;

final class PasswordGenerator
{
    public const DEFAULT_LENGTH = 12;

    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz';
    private const DIGITS = '23456789';

    public static function generate(int $length = self::DEFAULT_LENGTH): string
    {
        if ($length < 8) {
            throw new InvalidArgumentException('Длина временного пароля должна быть не менее 8 символов.');
        }

        $chars = [
            self::randomChar(self::LETTERS),
            self::randomChar(self::DIGITS),
        ];
        while (count($chars) < $length) {
            $chars[] = self::randomChar(self::LETTERS . self::DIGITS);
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            $tmp = $chars[$i];
            $chars[$i] = $chars[$j];
            $chars[$j] = $tmp;
        }

        $password = implode('', $chars);
        if (!self::isValid($password, $length)) {
            throw new RuntimeException('Не удалось сгенерировать надежный временный пароль.');
        }

        return $password;
    }

    public static function isValid(string $password, int $minLength = 8): bool
    {
        return mb_strlen($password, 'UTF-8') >= $minLength
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/\d/', $password) === 1;
    }

    private static function randomChar(string $alphabet): string
    {
        return $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
}
