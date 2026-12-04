<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

/**
 * Core's own migrations, owned by the owner key "core".
 */
final class CoreMigrations
{
    public const OWNER = 'core';

    /**
     * @return list<Migration>
     */
    public static function all(): array
    {
        return [new CreateCoreTables()];
    }
}
