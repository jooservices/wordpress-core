<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

final class RecordingLog
{
    /** @var list<string> */
    private array $events = [];

    public function append(string $event): void
    {
        $this->events[] = $event;
    }

    /** @return list<string> */
    public function events(): array
    {
        return $this->events;
    }
}
