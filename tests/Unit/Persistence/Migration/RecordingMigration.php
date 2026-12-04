<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Migration;

use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Persistence\Migration\Migration;

final class RecordingMigration implements Migration
{
    public int $runs = 0;

    private string $id;

    public function __construct(string $id)
    {
        $this->id = $id;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function up(Database $database): void
    {
        ++$this->runs;
    }
}
