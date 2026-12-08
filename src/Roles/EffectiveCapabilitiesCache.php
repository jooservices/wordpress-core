<?php

declare(strict_types=1);

namespace JOOservices\Core\Roles;

use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * The cached answer to capability.effective@v1, keyed by the user it describes.
 *
 * The answer is a credential-shaped thing — it is a full statement of what one user
 * can do — so it belongs in a group of its own, not in a group an operator can flush.
 * The group name is private to this class on purpose: every writer that changes a
 * capability or a role goes through this one door, and a caller that could invent the
 * name could drop the cache the read depends on.
 */
final readonly class EffectiveCapabilitiesCache
{
    private const GROUP = 'joos_effective_capabilities';

    public function __construct(private CachePort $cache)
    {
    }

    /**
     * The cached answer for one user, or null when there is none.
     *
     * @return array<string, 'role'|'user'|'filter'>|null
     */
    public function lookup(int $userId): ?array
    {
        $cached = $this->cache->get(self::GROUP, (string) $userId);

        if (!is_array($cached)) {
            return null;
        }

        // Anything the cache hands back that is not the shape this class stored is read
        // as a miss: an entry another writer left under this group is not an answer
        // about what a user may do, and recomputing is always safe.
        $answer = [];

        foreach ($cached as $capability => $source) {
            if (!is_string($capability) || !in_array($source, ['role', 'user', 'filter'], true)) {
                return null;
            }

            $answer[$capability] = $source;
        }

        return $answer;
    }

    /**
     * Store the answer for one user, so the next read of that user is not recomputed.
     *
     * @param array<string, 'role'|'user'|'filter'> $capabilities
     */
    public function remember(int $userId, array $capabilities): void
    {
        $this->cache->set(self::GROUP, (string) $userId, $capabilities);
    }

    /**
     * Drop every cached answer. A grant, a revoke or a role change moves a capability
     * across an unknown set of holders, so the whole group is forgotten rather than
     * guessing which users were affected.
     */
    public function invalidate(): void
    {
        $this->cache->invalidate(self::GROUP);
    }
}
