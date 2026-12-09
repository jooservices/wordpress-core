<?php

declare(strict_types=1);

namespace JOOservices\Core\Module;

use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Schedule\ScheduleInterval;

/**
 * A manifest that has already been accepted. The field list is the contract
 * docs/module-manifest.md is checked against.
 */
final readonly class ModuleManifest
{
    /** @var list<string> */
    /**
     * The fields a manifest must declare.
     *
     * @var list<string>
     */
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
     * The fields a manifest may declare. A module that depends on no other module, or
     * owns no meta key, says nothing, which is what every manifest written before either
     * existed does.
     *
     * @var list<string>
     */
    public const OPTIONAL_FIELDS = ['requires.modules', 'owns.meta', 'owns.schedules'];

    /**
     * @param list<string> $capabilities
     * @param list<string> $tables
     * @param list<string> $modules keys of the modules this one must boot after
     * @param list<MetaKeyDeclaration> $meta the meta keys this module declares it owns
     * @param list<ScheduleInterval> $schedules the cron intervals this module declares
     */
    public function __construct(
        public string $key,
        public string $version,
        public string $core,
        public string $php,
        public array $capabilities,
        public array $tables,
        public array $modules,
        public array $meta,
        public array $schedules = [],
    ) {
    }
}
