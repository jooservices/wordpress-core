<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\OpenApi;

use JOOservices\Core\OpenApi\Contracts;
use PHPUnit\Framework\TestCase;

final class ContractsTest extends TestCase
{
    public function testEnumeratesAnEmptyRegistryAsAnEmptyList(): void
    {
        self::assertSame([], Contracts::fromRegistry(Fixtures::registry()));
    }

    public function testEnumeratesContractsInStableKeyOrder(): void
    {
        $registry = Fixtures::registry(
            Fixtures::contract('zeta.run@v1', rest: false),
            Fixtures::contract('alpha.run@v2'),
            Fixtures::contract('alpha.run@v1'),
        );

        $keys = array_map(
            static fn ($contract): string => $contract->key->toString(),
            Contracts::fromRegistry($registry),
        );

        self::assertSame(['alpha.run@v1', 'alpha.run@v2', 'zeta.run@v1'], $keys);
    }
}
