<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Transients\TransientWriter;

/**
 * Keeps what the handler asked to store or remove, so a test can say that nothing was
 * written and that the lifetime the handler carried reached the writer unchanged.
 */
final class RecordingTransientWriter implements TransientWriter
{
    /** @var list<array{0: string, 1: mixed, 2: int}> */
    public array $writes = [];

    /** @var list<string> */
    public array $deletes = [];

    public function __construct(private readonly bool $written = true)
    {
    }

    public function write(string $key, mixed $value, int $expiration): bool
    {
        $this->writes[] = [$key, $value, $expiration];

        return $this->written;
    }

    public function delete(string $key): bool
    {
        $this->deletes[] = $key;

        return $this->written;
    }
}
