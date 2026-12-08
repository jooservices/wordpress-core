<?php

declare(strict_types=1);

namespace JOOservices\Core\Transients;

/**
 * The transient keys Core answers for.
 *
 * A transient is a cache another plugin owns, and reading one by name would hand
 * every caller with the policy a way to read whatever the site happens to cache in
 * it, so the answer is an allowlist rather than a denylist: a key nobody listed is
 * refused, including one that does not exist, so the refusal never tells a caller
 * which transient keys a site holds. A key outside the list is refused with the same
 * code a settings key outside its allowlist gets.
 */
final readonly class ExposedTransients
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
