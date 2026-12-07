<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Module;

use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\ModuleRegistry;
use JOOservices\Core\Module\ModuleRegistryException;
use Throwable;

/**
 * Fires joos_core/register_modules once and returns what plugins registered on it.
 *
 * A plugin adds a module with
 * add_action('joos_core/register_modules', fn ($registrar) => $registrar->register($key, $file)).
 * The registrar is closed whether the hook finished or a listener threw, so no reference a
 * plugin keeps can add a module afterwards.
 */
final class WordPressModuleHook
{
    public const HOOK = 'joos_core/register_modules';

    public function collect(): ModuleRegistry
    {
        if (did_action(self::HOOK) > 0) {
            throw ModuleRegistryException::alreadyFired(self::HOOK);
        }

        $registrar = new ModuleRegistrar();

        try {
            do_action(self::HOOK, $registrar);
        } catch (Throwable $failure) {
            $registrar->close();

            throw $failure;
        }

        return $registrar->close();
    }
}
