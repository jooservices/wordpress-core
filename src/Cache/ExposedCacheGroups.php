<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

/**
 * The cache groups Core answers for.
 *
 * A read capability over arbitrary cache groups would hand every caller with the
 * policy a way to read the internals other plugins keep in the shared object cache,
 * so the answer is an allowlist rather than a denylist: a group nobody listed is
 * refused, including one that does not exist, so the refusal never tells a caller
 * which groups a site holds.
 */
final readonly class ExposedCacheGroups
{
    /** @var list<string> */
    private array $groups;

    /**
     * @param list<string> $groups
     */
    public function __construct(array $groups)
    {
        $this->groups = array_values(array_unique($groups));
    }

    public function allows(string $group): bool
    {
        return in_array($group, $this->groups, true);
    }

    /** @return list<string> */
    public function groups(): array
    {
        return $this->groups;
    }
}
