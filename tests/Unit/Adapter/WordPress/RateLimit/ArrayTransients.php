<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\RateLimit;

use JOOservices\Core\Transients\TransientReader;
use JOOservices\Core\Transients\TransientWriter;

/**
 * A transient store in memory: one value for whichever key was asked for, which is all
 * these tests need, plus a record of what was written.
 */
final class ArrayTransients implements TransientReader, TransientWriter
{
    public mixed $stored = false;

    /** Whether a write is kept, as a site whose store refuses one answers false. */
    public bool $keepsWrites = true;

    /** @var array<array-key, mixed> the members of the last value written */
    public array $values = [];

    /** @var list<array{key: string, value: array<array-key, mixed>, expiration: int}> */
    public array $written = [];

    /** @var array<string, mixed> */
    private array $byKey = [];

    public function read(string $key): mixed
    {
        return $this->byKey[$key] ?? $this->stored;
    }

    public function write(string $key, mixed $value, int $expiration): bool
    {
        if (!$this->keepsWrites) {
            return false;
        }

        $this->byKey[$key] = $value;
        $this->values = is_array($value) ? $value : [];
        $this->written[] = ['key' => $key, 'value' => $this->values, 'expiration' => $expiration];

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->byKey[$key]);

        return true;
    }
}
