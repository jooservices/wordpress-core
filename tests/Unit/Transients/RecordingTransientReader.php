<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Transients\TransientReader;

/**
 * Remembers which keys were read, so a test can say that a refusal happened before a
 * read and that an answer came from the reader rather than the handler.
 */
final class RecordingTransientReader implements TransientReader
{
    /** @var list<string> */
    public array $reads = [];

    public function __construct(private readonly mixed $value = null)
    {
    }

    public function read(string $key): mixed
    {
        $this->reads[] = $key;

        return $this->value;
    }
}
