<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

/**
 * Which migrations are outstanding for every registered owner.
 *
 * An empty id list means that owner is up to date. The text is what an
 * administrator and the doctor command both show; it does not apply anything.
 */
final class PendingMigrationReport
{
    /** @var list<OwnerMigrations> */
    private array $owners;

    /**
     * @param list<OwnerMigrations> $owners
     */
    public function __construct(array $owners)
    {
        $this->owners = $owners;
    }

    /**
     * @return list<OwnerMigrations>
     */
    public function owners(): array
    {
        return $this->owners;
    }

    public function hasPending(): bool
    {
        foreach ($this->owners as $owner) {
            if ($owner->ids() !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The sentence an administrator sees, or an empty string when nothing is outstanding.
     */
    public function notice(): string
    {
        if (!$this->hasPending()) {
            return '';
        }

        $parts = [];

        foreach ($this->owners as $owner) {
            if ($owner->ids() === []) {
                continue;
            }

            $parts[] = $owner->owner() . ': ' . implode(', ', $owner->ids()) . '.';
        }

        return 'Migrations are outstanding. ' . implode(' ', $parts) . ' Run wp joos core migrate.';
    }
}
