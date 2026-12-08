<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * JOOWP-135 on a disposable WordPress: a module declares a cron interval in its
 * manifest, WordPress offers it like one of its own, schedule.create@v1 accepts it and
 * schedule.list@v1 reports it as the event's recurrence.
 *
 * Everything runs inside the site, because a declaration takes effect while the modules
 * boot and the proof is what WordPress's own cron array holds afterwards.
 */
final class CustomIntervalsTest extends TestCase
{
    private const MU_DIRECTORY = '/var/www/html/wp-content/mu-plugins';

    private const MODULE_DIRECTORY = '/var/www/html/wp-content/joos-interval-module';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        // The module boots while Core boots, so Core has to be active for any of this
        // to happen at all.
        Site::activatePlugin();
    }

    public static function tearDownAfterClass(): void
    {
        Site::evaluate(
            "@unlink('" . self::MU_DIRECTORY . "/joos-interval-module.php');\n"
            . "@unlink('" . self::MODULE_DIRECTORY . "/timing.json');\n"
            . "@rmdir('" . self::MODULE_DIRECTORY . "');\njoos_result([]);",
        );
        Site::uninstall();
        parent::tearDownAfterClass();
    }

    public function testAC1AndAC2ADeclaredIntervalSchedulesAnEventAndIsReportedAsItsRecurrence(): void
    {
        Site::evaluate(self::writeModule(300));
        $result = Site::evaluate(self::useIt());

        // AC1: WordPress offers the declared interval beside its own three.
        self::assertSame(
            ['interval' => 300, 'display' => 'Every five minutes'],
            $result['schedule'] ?? null,
        );
        // WordPress's own schedules are still there; the order is its business.
        $names = $result['names'] ?? null;
        self::assertIsArray($names);
        self::assertContains('every_five_minutes', $names);
        foreach (['hourly', 'twicedaily', 'daily'] as $wordPressOwn) {
            self::assertContains($wordPressOwn, $names);
        }

        // AC1: schedule.create@v1 accepts it, and WordPress's own cron array holds it.
        self::assertArrayHasKey('createCode', $result);
        self::assertNull($result['createCode']);
        self::assertSame('every_five_minutes', $result['storedSchedule'] ?? null);
        self::assertSame(300, $result['storedInterval'] ?? null);

        // AC2: schedule.list@v1 reports it as the recurrence of that event.
        self::assertSame(
            ['schedule' => 'every_five_minutes', 'interval' => 300],
            $result['listedRecurrence'] ?? null,
        );
    }

    public function testAC4AnIntervalBelowTheFloorLeavesTheModuleRefusedAndTheScheduleAbsent(): void
    {
        Site::evaluate(self::writeModule(30));
        $result = Site::evaluate(self::useIt());

        $schedules = $result['schedules'] ?? null;
        self::assertIsArray($schedules);
        self::assertArrayNotHasKey('every_five_minutes', $schedules);
        self::assertSame('failed', $result['moduleState'] ?? null);

        // The refusal an operator reads names the floor and why it exists.
        $message = $result['moduleError'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString('the floor is 60', $message);
        self::assertStringContainsString('lock', $message);
    }

    /**
     * Write the module and the must-use plugin that registers it. A must-use plugin is
     * how a real site registers a module: it loads before the plugins, so the hook Core
     * fires while it boots already has the registration.
     */
    private static function writeModule(int $seconds): string
    {
        $directory = self::MODULE_DIRECTORY;
        $loader = self::MU_DIRECTORY . '/joos-interval-module.php';
        $source = "<?php\nadd_action('joos_core/register_modules', static function (\$registrar): void {\n"
            . "    \$registrar->register('timing', '{$directory}/timing.json');\n});\n";

        return '$seconds = ' . var_export($seconds, true) . ";\n"
            . "require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';\n"
            . "\$version = \\JOOservices\\Core\\Module\\SemVer::parse("
            . "\\JOOservices\\Core\\Module\\CoreVersion::fromPluginHeader("
            . "WP_PLUGIN_DIR . '/jooservices-core/jooservices-core.php'));\n"
            . "if (!is_dir('{$directory}')) { mkdir('{$directory}', 0777, true); }\n"
            . "file_put_contents('{$directory}/timing.json', json_encode([\n"
            . "    'key' => 'timing', 'version' => '1.0.0',\n"
            . "    'core' => '^' . \$version->major . '.' . \$version->minor,\n"
            . "    'requires' => ['php' => '^8.3'],\n"
            . "    'owns' => ['tables' => [], 'schedules' => [[\n"
            . "        'name' => 'every_five_minutes', 'interval' => \$seconds,\n"
            . "        'display' => 'Every five minutes',\n"
            . "    ]]],\n"
            . "    'capabilities' => [],\n"
            . "]));\n"
            . 'file_put_contents(' . var_export($loader, true) . ', ' . var_export($source, true) . ");\n"
            . "chmod(" . var_export($loader, true) . ", 0644);\n"
            . "\\JOOservices\\Core\\Adapter\\WordPress\\Activation::activate();\n"
            // A module recorded as failed at the version that is installed is skipped on
            // the next boot, which is the right behaviour and would hide the case that
            // follows. Each case starts from a site that has never seen this module.
            . "\\JOOservices\\Core\\Kernel\\Kernel::container()->get("
            . "\\JOOservices\\Core\\Persistence\\Repository\\ModuleStateRepository::class)->remove('timing');\n"
            . "joos_result(['written' => true]);";
    }

    /**
     * A later request: the must-use plugin has registered the module, Core has booted
     * it, and WordPress knows whatever it declared. The event is then scheduled through
     * the capability and read back from WordPress's own cron array.
     */
    private static function useIt(): string
    {
        return <<<'PHP'
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

        use JOOservices\Core\Capability\Contract\CapabilityKey;
        use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
        use JOOservices\Core\Kernel\Kernel;
        use JOOservices\Core\Persistence\Repository\ModuleStateRepository;

        // The dispatch needs a caller with a mechanism behind it, which is what the
        // WP-CLI constant gives this process.
        define('WP_CLI', true);
        wp_set_current_user(1);

        $out = [];
        $schedules = wp_get_schedules();
        $out['schedules'] = $schedules;
        $out['names'] = array_keys($schedules);
        $out['schedule'] = $schedules['every_five_minutes'] ?? null;

        $states = Kernel::container()->get(ModuleStateRepository::class);
        $state = $states->find('timing');
        $out['moduleState'] = $state['state'] ?? null;
        $out['moduleError'] = $state['message'] ?? '';


        if (isset($schedules['every_five_minutes'])) {
            $hook = 'joos135_event';
            wp_clear_scheduled_hook($hook, ['x']);
            $dispatcher = Kernel::container()->get(CapabilityDispatcher::class);
            $created = $dispatcher->dispatch(CapabilityKey::fromString('schedule.create@v1'), [
                'hook' => $hook,
                'args' => ['x'],
                'nextRun' => time() + 600,
                'recurrence' => 'every_five_minutes',
            ]);
            $out['createCode'] = $created->problemCode;

            foreach (_get_cron_array() ?: [] as $timestamp => $hooks) {
                foreach ($hooks[$hook] ?? [] as $entry) {
                    $out['storedSchedule'] = $entry['schedule'] ?? null;
                    $out['storedInterval'] = $entry['interval'] ?? null;
                }
            }

            $listed = $dispatcher->dispatch(CapabilityKey::fromString('schedule.list@v1'), []);
            foreach (($listed->body['items'] ?? []) as $event) {
                if (($event['hook'] ?? null) === $hook) {
                    $out['listedRecurrence'] = $event['recurrence'] ?? null;
                }
            }

            wp_clear_scheduled_hook($hook, ['x']);
        }

        joos_result($out);
        PHP;
    }
}
