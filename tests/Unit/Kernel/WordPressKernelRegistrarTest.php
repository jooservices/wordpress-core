<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Kernel;

use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Kernel\KernelBootRegistrarResolver;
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
        $graph = CoreServiceGraph::definitions();
        $services = new RuntimeContainer($graph['services'], $graph['aliases']);

        // Resolved the way the kernel resolves it, so this covers the real path and the
        // container is what declares the four service types.
        (new KernelBootRegistrarResolver())->resolve($services)->register(false, $services);

        self::assertSame([], $GLOBALS['joos_actions'] ?? []);
    }

}
