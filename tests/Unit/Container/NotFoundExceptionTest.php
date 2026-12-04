<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Container;

use JOOservices\Core\Container\NotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

final class NotFoundExceptionTest extends TestCase
{
    public function testItImplementsThePsrContainerInterfaces(): void
    {
        $exception = new NotFoundException('nope');

        self::assertInstanceOf(NotFoundExceptionInterface::class, $exception);
        self::assertInstanceOf(ContainerExceptionInterface::class, $exception);
    }

    public function testForNamesTheMissingService(): void
    {
        $exception = NotFoundException::for('joos.missing');

        self::assertSame('No service "joos.missing" is defined.', $exception->getMessage());
    }
}
