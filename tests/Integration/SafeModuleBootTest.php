<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * One broken module on a real WordPress is recorded, skipped on the next request,
 * reported to the administrator, and still leaves a Core capability able to answer.
 * The three requests are one test because the skip is only visible after the failure,
 * and the retry only after the installed version changes.
 */
final class SafeModuleBootTest extends TestCase
{
    private const MODULE_DIRECTORY = '/var/www/html/wp-content/joos-safe-boot';

    private const MU_PLUGIN = '/var/www/html/wp-content/mu-plugins/joos-safe-module-boot.php';

    private const PLUGIN_FILE = '/var/www/html/wp-content/plugins/jooservices-core/jooservices-core.php';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        Site::deactivatePlugin();

        try {
            // The plugin is inactive, so this request writes the modules without booting them.
            // Activation then creates the tables. plugins_loaded has already passed, so the
            // first boot is the first request the test itself makes.
            Site::evaluate(self::installModules());
            Site::activatePlugin();
        } catch (Throwable $failure) {
            Site::evaluate(self::removeModules());
            Site::uninstall();

            throw $failure;
        }
    }

    public static function tearDownAfterClass(): void
    {
        try {
            Site::evaluate(self::removeModules());
            Site::deactivatePlugin();
        } finally {
            Site::uninstall();
            parent::tearDownAfterClass();
        }
    }

    /**
     * The failure has to be visible, and it has to stop being attempted, without Core going down.
     */
    public function testAThrowingModuleIsRecordedSkippedAndReportedWhileCoreStillAnswers(): void
    {
        $first = Site::evaluate(self::observe(false));

        self::assertSame(1, $first['brokenBoots']);
        self::assertSame(1, $first['healthyBoots']);
        $this->assertModule($first, 'broken', 'failed', '1.0.0', 'broken module exploded');
        $this->assertModule($first, 'healthy', 'active', '1.0.0', null);
        $this->assertCoreAnswers($first);
        $this->assertFailureIsReported($first);

        $second = Site::evaluate(self::observe(true));

        self::assertSame(1, $second['brokenBoots']);
        self::assertSame(2, $second['healthyBoots']);
        $this->assertModule($second, 'broken', 'failed', '1.0.0', 'broken module exploded');
        $this->assertFailureIsReported($second);

        $third = Site::evaluate(self::observe(false));

        self::assertSame(2, $third['brokenBoots']);
        self::assertSame(3, $third['healthyBoots']);
        $this->assertModule($third, 'broken', 'failed', '1.0.1', 'broken module exploded');
        $this->assertModule($third, 'healthy', 'active', '1.0.0', null);
        $this->assertCoreAnswers($third);
        $this->assertFailureIsReported($third);
    }

    public function testAnInstalledSiteGainsTheColumnTheFailureMessageNeeds(): void
    {
        // The column arrived with its own migration, not as a line added to the one that
        // created the table: a site records which migrations it ran, so a changed
        // definition under an applied id reaches a fresh install and never reaches an
        // installed one, which would then write a message into a column it does not have.
        $result = Site::evaluate(<<<'PHP'
        require_once '/var/www/html/wp-content/plugins/jooservices-core/vendor/autoload.php';
        global $wpdb;
        $table = $wpdb->get_blog_prefix() . 'joos_module_state';
        $versions = $wpdb->get_blog_prefix() . 'joos_schema_versions';

        // Put the site back to what it looked like before this ticket: the column gone
        // and only the first migration recorded as applied.
        $wpdb->query('ALTER TABLE `' . $table . '` DROP COLUMN `message`');
        $wpdb->query(
            "DELETE FROM `" . $versions . "` WHERE migration = '2026120801_module_state_message'"
        );
        $before = $wpdb->get_col('SHOW COLUMNS FROM `' . $table . '`');

        \JOOservices\Core\Adapter\WordPress\Activation::activate();

        joos_result([
            'before' => $before,
            'after' => $wpdb->get_col('SHOW COLUMNS FROM `' . $table . '`'),
        ]);
        PHP);

        self::assertIsArray($result['before'] ?? null);
        self::assertIsArray($result['after'] ?? null);
        self::assertNotContains('message', $result['before']);
        self::assertContains('message', $result['after']);
    }

    /**
     * @param array<string, mixed> $seen
     */
    private function assertModule(
        array $seen,
        string $name,
        string $state,
        string $version,
        ?string $message,
    ): void {
        $row = $seen[$name] ?? null;

        if (!is_array($row)) {
            throw new RuntimeException($name . ' has no recorded state.');
        }

        self::assertSame($state, $row['state'] ?? null);
        self::assertSame($version, $row['version'] ?? null);
        self::assertSame($message, $row['message'] ?? null);
        $updatedAt = $row['updated_at'] ?? null;
        self::assertIsString($updatedAt);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $updatedAt);
    }

    /**
     * @param array<string, mixed> $seen
     */
    private function assertCoreAnswers(array $seen): void
    {
        self::assertNull($seen['problemCode']);
        self::assertSame('blogname', $seen['settingKey']);
        self::assertIsString($seen['settingValue']);
    }

    /**
     * @param array<string, mixed> $seen
     */
    private function assertFailureIsReported(array $seen): void
    {
        $notice = $seen['notice'] ?? null;
        self::assertIsString($notice);
        self::assertStringContainsString('class="notice notice-warning"', $notice);
        self::assertStringContainsString('broken module exploded', $notice);
        self::assertStringContainsString('&quot;broken&quot;', $notice);
        self::assertStringNotContainsString('healthy', $notice);

        $health = $seen['health'] ?? null;

        if (!is_array($health)) {
            throw new RuntimeException('Site Health returned no result.');
        }

        self::assertSame('critical', $health['status'] ?? null);
        self::assertSame('joos_failed_modules', $health['test'] ?? null);
        $description = $health['description'] ?? null;
        self::assertIsString($description);
        self::assertStringContainsString('broken module exploded', $description);
        self::assertStringContainsString('&quot;broken&quot;', $description);
        self::assertStringNotContainsString('healthy', $description);
    }

    private static function installModules(): string
    {
        $directory = var_export(self::MODULE_DIRECTORY, true);
        $pluginFile = var_export(self::PLUGIN_FILE, true);
        $muPlugin = var_export(self::MU_PLUGIN, true);
        $loader = var_export(self::loader(), true);

        return <<<PHP
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
        \$version = \JOOservices\Core\Module\SemVer::parse(
            \JOOservices\Core\Module\CoreVersion::fromPluginHeader({$pluginFile}),
        );
        \$directory = {$directory};
        if (!is_dir(\$directory)) {
            mkdir(\$directory, 0777, true);
        }
        foreach (['broken' => 'joos_safe_boot_broken', 'healthy' => 'joos_safe_boot_healthy'] as \$key => \$table) {
            file_put_contents(\$directory . '/' . \$key . '.json', json_encode([
                'key' => \$key,
                'version' => '1.0.0',
                'core' => '^' . \$version->major . '.' . \$version->minor,
                'requires' => ['php' => '^8.3'],
                'owns' => ['tables' => [\$table]],
                'capabilities' => [],
            ], JSON_THROW_ON_ERROR));
        }
        file_put_contents({$muPlugin}, {$loader});
        chmod({$muPlugin}, 0644);
        joos_result([]);
        PHP;
    }

    /**
     * The must-use plugin two extensions would be: one boot throws, the other only counts.
     */
    private static function loader(): string
    {
        $directory = self::MODULE_DIRECTORY;

        return <<<PHP
        <?php

        declare(strict_types=1);

        add_action('joos_core/register_modules', static function (\$registrar): void {
            \$directory = '{$directory}';
            \$registrar->register('broken', \$directory . '/broken.json', static function () use (\$directory): void {
                \$file = \$directory . '/broken.count';
                \$count = is_file(\$file) ? (int) file_get_contents(\$file) : 0;
                file_put_contents(\$file, (string) (\$count + 1));

                throw new RuntimeException('broken module exploded');
            });
            \$registrar->register('healthy', \$directory . '/healthy.json', static function () use (\$directory): void {
                \$file = \$directory . '/healthy.count';
                \$count = is_file(\$file) ? (int) file_get_contents(\$file) : 0;
                file_put_contents(\$file, (string) (\$count + 1));
            });
        });
        PHP;
    }

    private static function observe(bool $bumpVersion): string
    {
        $directory = var_export(self::MODULE_DIRECTORY, true);
        $bump = $bumpVersion ? self::bumpBrokenVersion() : '';

        return <<<PHP
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
        if (!defined('WP_CLI')) {
            define('WP_CLI', true);
        }
        \$admin = get_user_by('login', 'joos_core_admin');
        if (!\$admin instanceof WP_User) {
            fwrite(STDERR, "The disposable site has no joos_core_admin user.\\n");
            exit(1);
        }
        wp_set_current_user((int) \$admin->ID);
        global \$wpdb;
        \$states = new \JOOservices\Core\Persistence\Repository\ModuleStateRepository(
            new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase(\$wpdb),
            new \JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort(),
        );
        \$dispatcher = \JOOservices\Core\Kernel\Kernel::container()->get(
            \JOOservices\Core\Capability\Pipeline\CapabilityDispatcher::class,
        );
        if (!\$dispatcher instanceof \JOOservices\Core\Capability\Pipeline\CapabilityDispatcher) {
            fwrite(STDERR, "The container has no capability dispatcher.\\n");
            exit(1);
        }
        \$answer = \$dispatcher->dispatch(
            \JOOservices\Core\Capability\Contract\CapabilityKey::fromString('settings.get@v1'),
            ['key' => 'blogname'],
        );
        \$body = is_array(\$answer->body) ? \$answer->body : [];
        ob_start();
        do_action('admin_notices');
        \$notice = (string) ob_get_clean();
        \$tests = apply_filters('site_status_tests', ['direct' => [], 'async' => []]);
        \$direct = is_array(\$tests) ? (\$tests['direct'] ?? null) : null;
        \$entry = is_array(\$direct) ? (\$direct['joos_failed_modules'] ?? null) : null;
        \$callback = is_array(\$entry) ? (\$entry['test'] ?? null) : null;
        if (!is_callable(\$callback)) {
            fwrite(STDERR, "Site Health has no joos_failed_modules test.\\n");
            exit(1);
        }
        \$health = \$callback();
        \$directory = {$directory};
        \$brokenCount = \$directory . '/broken.count';
        \$brokenBoots = is_file(\$brokenCount) ? (int) file_get_contents(\$brokenCount) : 0;
        \$healthyBoots = is_file(\$directory . '/healthy.count')
            ? (int) file_get_contents(\$directory . '/healthy.count')
            : 0;
        \$broken = \$states->find('broken');
        \$healthy = \$states->find('healthy');
        PHP
            . "\n" . $bump . "\n" . <<<PHP
        joos_result([
            'brokenBoots' => \$brokenBoots,
            'healthyBoots' => \$healthyBoots,
            'broken' => \$broken,
            'healthy' => \$healthy,
            'problemCode' => \$answer->problemCode,
            'settingKey' => \$body['key'] ?? null,
            'settingValue' => \$body['value'] ?? null,
            'notice' => \$notice,
            'health' => \$health,
        ]);
        PHP;
    }

    /**
     * The installed version changes after this request has already booted, so the next one retries.
     */
    private static function bumpBrokenVersion(): string
    {
        $manifest = var_export(self::MODULE_DIRECTORY . '/broken.json', true);

        return <<<PHP
        \$manifest = json_decode((string) file_get_contents({$manifest}), true);
        if (!is_array(\$manifest)) {
            fwrite(STDERR, "broken.json is not a manifest.\\n");
            exit(1);
        }
        \$manifest['version'] = '1.0.1';
        file_put_contents({$manifest}, json_encode(\$manifest, JSON_THROW_ON_ERROR));
        PHP;
    }

    private static function removeModules(): string
    {
        $directory = var_export(self::MODULE_DIRECTORY, true);
        $muPlugin = var_export(self::MU_PLUGIN, true);

        return <<<PHP
        \$directory = {$directory};
        if (is_dir(\$directory)) {
            foreach (glob(\$directory . '/*') ?: [] as \$file) {
                unlink(\$file);
            }
            rmdir(\$directory);
        }
        if (is_file({$muPlugin})) {
            unlink({$muPlugin});
        }
        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';
        global \$wpdb;
        if (\$wpdb instanceof wpdb) {
            \$table = \$wpdb->get_blog_prefix() . 'joos_module_state';
            \$found = \$wpdb->get_var(\$wpdb->prepare('SHOW TABLES LIKE %s', \$wpdb->esc_like(\$table)));
            if (is_string(\$found) && \$found !== '') {
                \$states = new \JOOservices\Core\Persistence\Repository\ModuleStateRepository(
                    new \JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase(\$wpdb),
                    new \JOOservices\Core\Adapter\WordPress\Persistence\WordPressCachePort(),
                );
                \$states->remove('broken');
                \$states->remove('healthy');
            }
        }
        joos_result([]);
        PHP;
    }
}
