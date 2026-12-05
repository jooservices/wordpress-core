<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Fixtures;

/**
 * What the stand-in Abilities functions were asked and what they answer.
 */
final class AbilitiesProbe
{
    /** @var list<array{0: string, 1: callable, 2: int, 3: int}> */
    public static array $actions = [];

    /** @var list<array{name: string, args: array<string, mixed>}> */
    public static array $abilities = [];

    /** @var list<array{slug: string, args: array<string, mixed>}> */
    public static array $categories = [];

    /** @var list<string> names the stand-in registry refuses, as WordPress does for a bad name */
    public static array $refused = [];

    public static bool $categoryRefused = false;

    public static string $currentAction = '';

    public static int $userId = 0;

    public static ?string $applicationPassword = null;

    public static function reset(): void
    {
        self::$actions = [];
        self::$abilities = [];
        self::$categories = [];
        self::$refused = [];
        self::$categoryRefused = false;
        self::$currentAction = '';
        self::$userId = 0;
        self::$applicationPassword = null;
    }
}
