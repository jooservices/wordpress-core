<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaKey;
use JOOservices\Core\Meta\MetaReader;

/**
 * Remembers each read and each protection check, so a test can say which of the
 * two a refusal reached.
 */
final class RecordingMetaReader implements MetaReader
{
    public int $reads = 0;

    public int $checks = 0;

    public int $required = 0;

    /** @var list<array{0: string, 1: int, 2: string}> */
    public array $calls = [];

    /** @var list<array{0: string, 1: int}> */
    public array $lists = [];

    /**
     * @param list<MetaKey> $keys
     */
    public function __construct(
        private readonly bool $protected = false,
        private readonly mixed $value = null,
        private readonly array $keys = [],
        private readonly bool $missing = false,
    ) {
    }

    public function read(string $objectType, int $objectId, string $key): mixed
    {
        $this->reads++;
        $this->calls[] = [$objectType, $objectId, $key];

        return $this->value;
    }

    public function keys(string $objectType, int $objectId): array
    {
        $this->lists[] = [$objectType, $objectId];

        return $this->keys;
    }

    public function requireExists(string $objectType, int $objectId): void
    {
        $this->required++;

        if ($this->missing) {
            throw new ProblemException('joos.not_found');
        }
    }

    public function isProtected(string $objectType, string $key): bool
    {
        $this->checks++;

        return $this->protected;
    }
}
