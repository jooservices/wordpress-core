<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

/**
 * A manifest that has already been accepted. The field list is the contract
 * docs/module-manifest.md is checked against.
 */
final readonly class ModuleManifest
{
    /** @var list<string> */
    public const FIELDS = [
        'key',
        'version',
        'core',
        'requires',
        'requires.php',
        'owns',
        'owns.tables',
        'capabilities',
    ];

    /**
     * @param list<string> $capabilities
     * @param list<string> $tables
     */
    public function __construct(
        public string $key,
        public string $version,
        public string $core,
        public string $php,
        public array $capabilities,
        public array $tables,
    ) {
    }
}
