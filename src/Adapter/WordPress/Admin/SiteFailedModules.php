<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Admin;

use JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort;
use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Module\FailedModuleReport;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use wpdb;

/**
 * The failed-module report for the site that is current now.
 * The admin notice and Site Health both read it when they render, not when they are hooked.
 */
final class SiteFailedModules
{
    public static function text(): string
    {
        $report = self::report();

        return $report === null ? '' : $report->text();
    }

    private static function report(): ?FailedModuleReport
    {
        global $wpdb;

        if (!$wpdb instanceof wpdb) {
            return null;
        }

        return new FailedModuleReport(new ModuleStateRepository(new WpdbDatabase($wpdb), new WordPressCachePort()));
    }
}
