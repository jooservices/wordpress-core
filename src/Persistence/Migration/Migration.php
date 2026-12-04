<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

use JOOservices\Core\Persistence\Database;

/**
 * One additive schema step owned by Core or by a module.
 *
 * An id is unique within its owner and sorts in application order. A migration
 * must be safe to run again, because the record that it ran is written after it.
 */
interface Migration
{
    public function id(): string;

    public function up(Database $database): void;
}
