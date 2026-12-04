<?php

declare(strict_types=1);

namespace JOOservices\Core\Persistence\Migration;

/**
 * The logical names of the tables Core owns. The site prefix is added at call
 * time by the Database, never here.
 */
final class CoreTables
{
    public const JOBS = 'joos_jobs';

    public const AUDIT = 'joos_audit';

    public const TOKENS = 'joos_tokens';

    public const IDEMPOTENCY = 'joos_idempotency';

    public const SCHEMA_VERSIONS = 'joos_schema_versions';

    public const MODULE_STATE = 'joos_module_state';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::JOBS,
            self::AUDIT,
            self::TOKENS,
            self::IDEMPOTENCY,
            self::SCHEMA_VERSIONS,
            self::MODULE_STATE,
        ];
    }
}
