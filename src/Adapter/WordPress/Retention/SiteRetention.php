<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Retention;

use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Persistence\Repository\JobRepository;
use JOOservices\Core\Retention\RetentionPolicy;
use JOOservices\Core\Retention\RetentionService;
use wpdb;

/**
 * Builds the retention service against the database and the options WordPress holds, so
 * the scheduled run and the command are the same service with the same windows.
 */
final class SiteRetention
{
    /**
     * The option that overrides the defaults: an array of days by logical table name,
     * for example {"joos_audit": 365}. A missing or unusable entry keeps the default.
     */
    public const OPTION = 'joos_core_retention_days';

    public static function policy(): RetentionPolicy
    {
        $days = \get_option(self::OPTION, []);

        return new RetentionPolicy(is_array($days) ? $days : []);
    }

    public static function service(): RetentionService
    {
        /** @var wpdb $wpdb */
        global $wpdb;

        $database = new WpdbDatabase($wpdb);

        return new RetentionService(
            new AuditRepository($database),
            new JobRepository($database),
            new IdempotencyRepository($database, new WordPressCachePort()),
            self::policy(),
        );
    }
}
