<?php

declare(strict_types=1);

/**
 * SPIKE — Symfony PHP container config (JOOWP-76 owns this harness).
 *
 * Loaded by PhpFileLoader, which is why symfony/config is a real dependency
 * (FileLocator) and not an unused package. AbsentPort is intentionally not
 * registered: Greeter takes it as an optional dependency.
 */

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Joos\Spike\Container\AbsentPort;
use Joos\Spike\Container\ClockPort;
use Joos\Spike\Container\Greeter;
use Joos\Spike\Container\Heavy;
use Joos\Spike\Container\SystemClock;
use Joos\Spike\Container\Widget;
use Joos\Spike\Container\WidgetFactory;

return static function (ContainerConfigurator $configurator): void {
    $configurator->parameters()
        ->set('joos.site_name', 'joos-spike');

    $services = $configurator->services();

    $services->set(SystemClock::class)
        ->public();

    $services->alias(ClockPort::class, SystemClock::class)
        ->public();

    $services->set(WidgetFactory::class)
        ->public();

    $services->set(Widget::class)
        ->public()
        ->factory([service(WidgetFactory::class), 'create'])
        ->args(['spike-widget']);

    $services->set(Greeter::class)
        ->public()
        ->args([
            service(ClockPort::class),
            service(AbsentPort::class)->nullOnInvalid(),
            param('joos.site_name'),
        ]);

    $services->set(Heavy::class)
        ->public()
        ->lazy()
        ->args([
            service(ClockPort::class),
        ]);
};
