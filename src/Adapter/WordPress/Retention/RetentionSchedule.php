<?php

declare(strict_types=1);

namespace JOOservices\Core\Adapter\WordPress\Retention;

/**
 * Runs retention from WordPress's scheduler, once a day, because the tables only stay
 * bounded if something removes the rows without an operator remembering to.
 */
final class RetentionSchedule
{
    public const HOOK = 'joos_core_retention_run';

    /**
     * Connect the hook and make sure one daily event exists. Registering twice finds the
     * event already scheduled and adds nothing, so every request may call it.
     */
    public static function register(): void
    {
        \add_action(self::HOOK, [self::class, 'run']);

        if (\wp_next_scheduled(self::HOOK) === false) {
            \wp_schedule_event(time(), 'daily', self::HOOK);
        }
    }

    /**
     * What the scheduled event does: one bounded run.
     */
    public static function run(): void
    {
        SiteRetention::service()->run();
    }
}
