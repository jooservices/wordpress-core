<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli;

use JOOservices\Core\Capability\Contract\CapabilityHandler;

/**
 * A handler the CLI tests can point at a fixed body or back at the input it was given.
 */
final class RecordingHandler implements CapabilityHandler
{
    public mixed $received = null;

    public int $calls = 0;

    public mixed $body = null;

    public bool $echo = true;

    public function handle(mixed $input): mixed
    {
        $this->calls++;
        $this->received = $input;

        return $this->echo ? $input : $this->body;
    }
}
