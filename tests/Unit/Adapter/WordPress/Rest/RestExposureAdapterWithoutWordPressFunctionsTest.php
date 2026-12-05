<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Rest;

use JOOservices\Core\Adapter\WordPress\Rest\RestExposureAdapter;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\IdentityFixtures;
use JOOservices\Core\Tests\Unit\Fixtures\RestRouteRecorder;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RestExposureAdapterWithoutWordPressFunctionsTest extends TestCase
{
    public function testAnEmptyRegistryCanBeWalkedBeforeWordPressFunctionsExist(): void
    {
        self::assertFalse(function_exists('doing_action'));

        $adapter = new RestExposureAdapter(
            static fn (): array => [],
            StubbedDispatcher::over(new CapabilityRegistry()),
            new ProblemRenderer(),
        );

        $adapter->registerRoutes();
    }

    public function testRoutesAreRegisteredWithoutTheHookCheckBeforeWordPressFunctionsExist(): void
    {
        require_once __DIR__ . '/../../../Fixtures/RestRouteRecorder.php';
        self::assertFalse(function_exists('doing_action'));

        $this->adapter()->registerRoutes();

        self::assertSame(['joos/v1/capabilities/profile/get/v1'], RestRouteRecorder::$routes);
    }

    public function testARefusedRouteIsStillReportedBeforeWordPressFunctionsExist(): void
    {
        require_once __DIR__ . '/../../../Fixtures/RestRouteRecorder.php';
        self::assertFalse(function_exists('doing_action'));
        RestRouteRecorder::$accepts = false;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('profile.get@v1');

        $this->adapter()->registerRoutes();
    }

    private function adapter(): RestExposureAdapter
    {
        return new RestExposureAdapter(
            static fn (): array => [IdentityFixtures::contract('manage_options')],
            StubbedDispatcher::over(new CapabilityRegistry()),
            new ProblemRenderer(),
        );
    }
}
