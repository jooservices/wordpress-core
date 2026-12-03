<?php

declare(strict_types=1);

/**
 * SPIKE — service graph for the compiled-container measurement (JOOWP-76 owns this harness).
 *
 * Measurement only. These types are not Core production code.
 *
 * Heavy stays non-final because a Symfony dump compiled on PHP before 8.4
 * extends the class to build a ghost. Native lazy objects do not need that.
 */

namespace Joos\Spike\Container;

interface ClockPort
{
    public function now(): string;
}

interface AbsentPort
{
    public function id(): string;
}

final class SystemClock implements ClockPort
{
    public function now(): string
    {
        return 'system-clock';
    }
}

final class Greeter
{
    public function __construct(
        private readonly ClockPort $clock,
        private readonly ?AbsentPort $absent,
        private readonly string $siteName,
    ) {
    }

    /**
     * @return array{clock: string, absent: string|null, site_name: string}
     */
    public function describe(): array
    {
        return [
            'clock' => $this->clock->now(),
            'absent' => $this->absent?->id(),
            'site_name' => $this->siteName,
        ];
    }
}

final class Widget
{
    public function __construct(public string $label)
    {
    }
}

final class WidgetFactory
{
    public function create(string $label): Widget
    {
        return new Widget($label);
    }
}

class Heavy
{
    public static int $constructed = 0;

    public function __construct(private readonly ClockPort $clock)
    {
        self::$constructed++;
    }

    public function weight(): string
    {
        return 'heavy:' . $this->clock->now();
    }
}
