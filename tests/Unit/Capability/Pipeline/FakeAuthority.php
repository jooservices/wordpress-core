<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;

/**
 * Stands in for WordPress: it holds the policies each actor id has, and counts the
 * questions it was asked so a test can prove a stage asked rather than decided.
 */
final class FakeAuthority implements PolicyAuthority
{
    /** @var list<string> */
    public array $asked = [];

    /**
     * @param array<int, list<string>> $grants policies by actor id
     */
    public function __construct(private readonly array $grants)
    {
    }

    public function permits(Actor $actor, PolicyRequirement $requirement): bool
    {
        $this->asked[] = $actor->id . ':' . $requirement->name;

        return in_array($requirement->name, $this->grants[$actor->id] ?? [], true);
    }
}
