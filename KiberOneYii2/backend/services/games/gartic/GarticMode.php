<?php

namespace backend\services\games\gartic;

/**
 * Конфигурация режимов Gartic Phone: цепочка шагов (write/draw/guess),
 * скрытность промежуточных результатов и лимиты времени на шаг в секундах
 * (0 — без ограничения).
 */
final class GarticMode
{
    public const NORMAL = 'normal';
    public const SECRET = 'secret';
    public const STORY = 'story';
    public const ICEBREAKER = 'icebreaker';
    public const SANDWICH = 'sandwich';
    public const MASTERPIECE = 'masterpiece';
    public const SOLO = 'solo';

    public const STEP_WRITE = 'write';
    public const STEP_DRAW = 'draw';
    public const STEP_GUESS = 'guess';

    public const MAX_PLAYERS = 16;

    private const CONFIGS = [
        self::NORMAL => [
            'label' => 'Обычный',
            'steps' => [self::STEP_WRITE, self::STEP_DRAW, self::STEP_GUESS],
            'hidden' => false,
            'chain' => true,
            'time_limits' => [self::STEP_WRITE => 80, self::STEP_DRAW => 100, self::STEP_GUESS => 60],
            'min_players' => 3,
        ],
        self::SECRET => [
            'label' => 'Секрет',
            'steps' => [self::STEP_WRITE, self::STEP_DRAW, self::STEP_GUESS],
            'hidden' => true,
            'chain' => true,
            'time_limits' => [self::STEP_WRITE => 80, self::STEP_DRAW => 100, self::STEP_GUESS => 60],
            'min_players' => 3,
        ],
        self::STORY => [
            'label' => 'История',
            'steps' => [self::STEP_WRITE, self::STEP_WRITE, self::STEP_WRITE],
            'hidden' => false,
            'chain' => true,
            'time_limits' => [self::STEP_WRITE => 80],
            'min_players' => 3,
        ],
        self::ICEBREAKER => [
            'label' => 'Ледокол',
            'steps' => [self::STEP_WRITE, self::STEP_DRAW],
            'hidden' => false,
            'chain' => true,
            'time_limits' => [self::STEP_WRITE => 80, self::STEP_DRAW => 100],
            'min_players' => 3,
        ],
        self::SANDWICH => [
            'label' => 'Сендвич',
            'steps' => [self::STEP_WRITE, self::STEP_DRAW, self::STEP_DRAW, self::STEP_GUESS],
            'hidden' => false,
            'chain' => true,
            'time_limits' => [self::STEP_WRITE => 80, self::STEP_DRAW => 100, self::STEP_GUESS => 60],
            'min_players' => 3,
        ],
        self::MASTERPIECE => [
            'label' => 'Шедевр',
            'steps' => [self::STEP_DRAW],
            'hidden' => false,
            'chain' => false,
            'time_limits' => [self::STEP_DRAW => 0],
            'min_players' => 1,
        ],
        self::SOLO => [
            'label' => 'Соло',
            'steps' => [self::STEP_DRAW, self::STEP_DRAW, self::STEP_DRAW, self::STEP_DRAW, self::STEP_DRAW],
            'hidden' => false,
            'chain' => true,
            'time_limits' => [self::STEP_DRAW => 100],
            'min_players' => 1,
        ],
    ];

    private const STEP_LABELS = [
        self::STEP_WRITE => 'Напишите предложение',
        self::STEP_DRAW => 'Нарисуйте по описанию',
        self::STEP_GUESS => 'Угадайте, что нарисовано',
    ];

    public static function exists(string $mode): bool
    {
        return isset(self::CONFIGS[$mode]);
    }

    /**
     * @return string[]
     */
    public static function ids(): array
    {
        return array_keys(self::CONFIGS);
    }

    public static function label(string $mode): string
    {
        return self::CONFIGS[$mode]['label'] ?? $mode;
    }

    /**
     * @return string[]
     */
    public static function steps(string $mode): array
    {
        return self::CONFIGS[$mode]['steps'];
    }

    public static function stepLabel(string $type): string
    {
        return self::STEP_LABELS[$type] ?? $type;
    }

    public static function hidden(string $mode): bool
    {
        return (bool)self::CONFIGS[$mode]['hidden'];
    }

    public static function chain(string $mode): bool
    {
        return (bool)self::CONFIGS[$mode]['chain'];
    }

    public static function timeLimit(string $mode, string $type): int
    {
        return (int)(self::CONFIGS[$mode]['time_limits'][$type] ?? 0);
    }

    public static function minPlayers(string $mode): int
    {
        return (int)(self::CONFIGS[$mode]['min_players'] ?? 3);
    }

    /**
     * @return array{steps: array<int, string>, hidden: bool, chain: bool, label: string}
     */
    public static function config(string $mode): array
    {
        $config = self::CONFIGS[$mode];
        return [
            'steps' => $config['steps'],
            'hidden' => (bool)$config['hidden'],
            'chain' => (bool)$config['chain'],
            'label' => $config['label'],
        ];
    }
}