<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Settings\SettingsWriter;

/**
 * Keeps what the handler asked to store or remove, so a test can say that nothing was.
 */
final class RecordingSettingsWriter implements SettingsWriter
{
    /** @var list<array{0: string, 1: mixed}> */
    public array $writes = [];

    /** @var list<string> */
    public array $deletes = [];

    public function __construct(
        private readonly bool $changed = true,
        private readonly bool $removed = true,
    ) {
    }

    public function write(string $key, mixed $value): bool
    {
        $this->writes[] = [$key, $value];

        return $this->changed;
    }

    public function delete(string $key): bool
    {
        $this->deletes[] = $key;

        return $this->removed;
    }
}
