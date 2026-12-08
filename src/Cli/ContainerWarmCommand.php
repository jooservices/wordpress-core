<?php

declare(strict_types=1);

namespace JOOservices\Core\Cli;

use JOOservices\Core\Container\ContainerCompiler;
use JOOservices\Core\Container\ContainerHash;
use JOOservices\Core\Container\CoreServiceGraph;
use JOOservices\Core\Container\DeclaredModules;
use JOOservices\Core\Container\ModuleServices;
use JOOservices\Core\Container\ServiceDefinition;

/**
 * Compiles the container for the modules that are active now.
 *
 * Nothing calls this during a request. `wp joos core container:warm` does, when
 * the artifact no longer matches the site. The previous hash is removed so the
 * next module change falls back until the next warm, instead of loading an
 * artifact built for a module set that is no longer running.
 */
final class ContainerWarmCommand
{
    /**
     * @param list<array{key: string, version: string}> $active
     * @param list<ServiceDefinition> $moduleServices
     */
    public function __construct(
        private readonly string $root,
        private readonly array $active,
        private readonly array $moduleServices,
    ) {
    }

    /**
     * Writes the artifact for the modules this command was given, or refuses with a
     * warning when the manifest or the build directory cannot be used.
     */
    public function execute(): ContainerWarmResult
    {
        $modules = DeclaredModules::read($this->root . '/joos-modules.json');

        if ($modules === null) {
            return ContainerWarmResult::refused(
                'The module manifest could not be read, so the container was not compiled.',
            );
        }

        $hash = ContainerHash::compute($modules, $this->active);
        $build = $this->root . '/build';

        if (!$this->prepare($build)) {
            return ContainerWarmResult::refused(
                'The build directory could not be created, so the container was not compiled.',
            );
        }

        $this->removeOtherArtifacts($build, $hash);
        $graph = CoreServiceGraph::definitions();
        $source = (new ContainerCompiler())->compile(
            array_merge($graph['services'], ModuleServices::accepted($this->moduleServices)),
            $graph['aliases'],
        );
        $out = $build . '/container-' . $hash . '.php';

        if ($this->blocked($out)) {
            return ContainerWarmResult::refused('The compiled container could not be written.');
        }

        file_put_contents($out, $source);

        return ContainerWarmResult::compiled($hash);
    }

    /**
     * A directory that is already there is kept. A file standing in its place
     * is the failure that leaves the site on the runtime container. mkdir()
     * would warn about that file, so it is refused before the call.
     */
    private function prepare(string $build): bool
    {
        if (is_dir($build)) {
            return true;
        }

        if (file_exists($build)) {
            return false;
        }

        mkdir($build, 0775, true);

        return is_dir($build);
    }

    private function removeOtherArtifacts(string $build, string $hash): void
    {
        $current = 'container-' . $hash . '.php';

        foreach (glob($build . '/container-*.php') ?: [] as $stale) {
            if (!is_file($stale) || basename($stale) === $current) {
                continue;
            }

            unlink($stale);
        }
    }

    /**
     * Writing a directory, or a file the process cannot replace, warns and
     * still returns failure. Refuse before that write.
     */
    private function blocked(string $out): bool
    {
        return is_dir($out) || (file_exists($out) && !is_writable($out));
    }
}
