<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Etag;

use JOOservices\Core\Capability\Etag\ConditionalStateReader;

/**
 * Answers one fixed current state and records the inputs it was given, so a test can say
 * the write's own input was what the reader read.
 */
final class RecordingStateReader implements ConditionalStateReader
{
    /** @var list<mixed> */
    public array $inputs = [];

    public function __construct(private readonly mixed $state)
    {
    }

    public function currentState(mixed $input): mixed
    {
        $this->inputs[] = $input;

        return $this->state;
    }
}
