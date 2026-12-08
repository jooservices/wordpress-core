<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Module;

use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Module\ModuleRegistry;
use Throwable;

/**
 * Collects the modules that are active on this request before the kernel
 * chooses a container.
 *
 * The register_modules hook fires once. Collecting here, ahead of boot, is what
 * lets the container hash include those modules; the boot then reads the
 * registry instead of firing the hook again.
 */
final class WordPressModuleCatalog
{
    /**
     * Fires the hook once. A listener that throws still leaves an empty registry, so
     * the boot does not collect again and report the same failure twice.
     */
    public static function collect(): void
    {
        if (did_action(WordPressModuleHook::HOOK) > 0) {
            return;
        }

        try {
            ActiveModuleSet::remember((new WordPressModuleHook())->collect());
        } catch (Throwable) {
            // The listener already closed the registrar, and the hook will not
            // fire again. An empty set keeps the boot from collecting a second
            // time and reporting the same failure twice.
            ActiveModuleSet::remember(new ModuleRegistry([]));
        }
    }
}
