<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

/**
 * The migration ids that belong to one owner, either outstanding or just applied.
 */
final class OwnerMigrations
{
    private string $owner;

    /** @var list<string> */
    private array $ids;

    /**
     * @param list<string> $ids
     */
    public function __construct(string $owner, array $ids)
    {
        $this->owner = $owner;
        $this->ids = $ids;
    }

    public function owner(): string
    {
        return $this->owner;
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return $this->ids;
    }
}
