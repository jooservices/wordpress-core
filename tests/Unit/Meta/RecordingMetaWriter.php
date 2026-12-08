<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Meta\MetaWriter;

/**
 * Keeps what the handler asked to store or remove, so a test can say that nothing
 * was written and that redaction did not change the stored value.
 */
final class RecordingMetaWriter implements MetaWriter
{
    /** @var list<array{0: string, 1: int, 2: string, 3: mixed}> */
    public array $writes = [];

    /** @var list<array{0: string, 1: int, 2: string, 3: mixed, 4: bool}> */
    public array $deletes = [];

    public function __construct(
        private readonly bool $changed = true,
        private readonly bool $deleted = true,
    ) {
    }

    public function write(string $objectType, int $objectId, string $key, mixed $value): bool
    {
        $this->writes[] = [$objectType, $objectId, $key, $value];

        return $this->changed;
    }

    public function delete(
        string $objectType,
        int $objectId,
        string $key,
        mixed $value,
        bool $hasValue,
    ): bool {
        $this->deletes[] = [$objectType, $objectId, $key, $value, $hasValue];

        return $this->deleted;
    }
}
