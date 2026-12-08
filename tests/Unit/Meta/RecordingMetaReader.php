<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Meta\MetaReader;

/**
 * Remembers each read and each protection check, so a test can say which of the
 * two a refusal reached.
 */
final class RecordingMetaReader implements MetaReader
{
    public int $reads = 0;

    public int $checks = 0;

    /** @var list<array{0: string, 1: int, 2: string}> */
    public array $calls = [];

    public function __construct(
        private readonly bool $protected = false,
        private readonly mixed $value = null,
    ) {
    }

    public function read(string $objectType, int $objectId, string $key): mixed
    {
        $this->reads++;
        $this->calls[] = [$objectType, $objectId, $key];

        return $this->value;
    }

    public function isProtected(string $objectType, string $key): bool
    {
        $this->checks++;

        return $this->protected;
    }
}
