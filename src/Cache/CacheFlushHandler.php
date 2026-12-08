<?php

declare(strict_types=1);

namespace JOOservices\Core\Cache;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Persistence\Cache\CachePort;

/**
 * cache.flush@v1: flush one cache group, or every exposed group, after showing what
 * would be flushed.
 *
 * It is the first dangerous operation Core ships, so it refuses by default: the switch
 * belongs to the deployment, is off until the site turns it on, and the refusal names
 * it so an operator knows what to set. A dry run answers what would be flushed without touching the
 * cache, so an operator can see the effect before committing to it. The port cannot
 * enumerate a group, so the answer names each group and reports its count as null
 * rather than inventing a number.
 */
final readonly class CacheFlushHandler implements CapabilityHandler
{
    public function __construct(
        private ExposedCacheGroups $exposed,
        private FlushSwitch $guard,
        private CachePort $cache,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        // The schema guarantees the shape, so anything else here means the capability
        // was dispatched without validation, which is a fault and not a refusal.
        if (!is_array($input)) {
            throw new ProblemException('joos.internal');
        }

        $group = $input['group'] ?? null;
        $all = $input['all'] ?? false;
        $dryRun = $input['dry_run'] ?? null;

        if (!is_bool($dryRun) || !is_bool($all)) {
            throw new ProblemException('joos.internal');
        }

        if (!$this->guard->enabled()) {
            throw new ProblemException('joos.cache.flush_disabled');
        }

        if ($all === true) {
            $groups = $this->exposed->groups();
        } else {
            if (!is_string($group)) {
                throw new ProblemException('joos.internal');
            }

            if (!$this->exposed->allows($group)) {
                throw new ProblemException('joos.cache.not_exposed');
            }

            $groups = [$group];
        }

        if (!$dryRun) {
            foreach ($groups as $name) {
                $this->cache->invalidate($name);
            }
        }

        return $this->report($groups, $dryRun);
    }

    /**
     * What the flush did, or would do, as one row per group.
     *
     * The count is null because neither the port nor WordPress offers a way to count
     * what a group holds: reporting a number here would be a guess, and a guess is
     * worse than saying the count is unknown.
     *
     * @param list<string> $groups
     * @return array{dry_run: bool, groups: list<array{group: string, count: null}>}
     */
    private function report(array $groups, bool $dryRun): array
    {
        $rows = [];

        foreach ($groups as $name) {
            $rows[] = ['group' => $name, 'count' => null];
        }

        return ['dry_run' => $dryRun, 'groups' => $rows];
    }
}
