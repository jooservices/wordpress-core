<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Adapter\WordPress\Admin\WordPressKernelRegistrar;
use JOOservices\Core\Container\RuntimeContainer;
use PHPUnit\Framework\TestCase;

final class WordPressKernelRegistrarTest extends TestCase
{
    protected function setUp(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['joos_actions']);
    }

    public function testItDoesNotRegisterWordPressServicesWithoutTheWordPressDatabase(): void
    {
        (new WordPressKernelRegistrar())->register(false, new RuntimeContainer([]));

        self::assertSame([], $GLOBALS['joos_actions'] ?? []);
    }
}
