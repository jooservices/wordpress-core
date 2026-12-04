<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Persistence\Transaction;

use Throwable;

/**
 * Work that throws. The flag keeps static analysis from deciding the call never
 * returns, which would make the assertions after it look unreachable.
 */
final class FailingWork
{
    public bool $fails = true;

    public function __construct(private readonly Throwable $failure)
    {
    }

    public function __invoke(): int
    {
        if ($this->fails) {
            throw $this->failure;
        }

        return 0;
    }
}
