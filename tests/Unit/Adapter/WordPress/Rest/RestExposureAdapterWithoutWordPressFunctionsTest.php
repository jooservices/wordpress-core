<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Adapter\WordPress\Rest\RestExposureAdapter;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RestExposureAdapterWithoutWordPressFunctionsTest extends TestCase
{
    public function testAnEmptyRegistryCanBeWalkedBeforeWordPressFunctionsExist(): void
    {
        self::assertFalse(function_exists('doing_action'));
        $definitions = CoreServiceGraph::definitions();
        $container = new RuntimeContainer($definitions['services'], $definitions['aliases']);
        $registry = $container->get(CapabilityRegistry::class);
        $dispatcher = $container->get(CapabilityDispatcher::class);
        $problems = $container->get(ProblemRenderer::class);

        if (
            !$registry instanceof CapabilityRegistry
            || !$dispatcher instanceof CapabilityDispatcher
            || !$problems instanceof ProblemRenderer
        ) {
            self::fail('The Core service graph did not provide the REST adapter dependencies.');
        }

        (new RestExposureAdapter(static fn (): array => [], $dispatcher, $problems))->registerRoutes();
    }
}
