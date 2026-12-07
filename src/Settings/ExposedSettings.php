<?php

declare(strict_types=1);

namespace JOOservices\Core\Settings;

/**
 * The settings Core answers for.
 *
 * A read capability over arbitrary option names would hand every caller with the
 * policy a way to read credentials other plugins keep in options, so the answer is
 * an allowlist rather than a denylist: a key nobody listed is refused, including
 * one that does not exist, so the refusal never tells a caller which option names
 * a site holds.
 */
final readonly class ExposedSettings
{
    /** @var list<string> */
    private array $keys;

    /**
     * @param list<string> $keys
     */
    public function __construct(array $keys)
    {
        $this->keys = array_values(array_unique($keys));
    }

    public function allows(string $key): bool
    {
        return in_array($key, $this->keys, true);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return $this->keys;
    }
}
