<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use Closure;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Meta\MetaKeyDeclaration;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use JOOservices\Core\Module\ModuleRegistration;
use JOOservices\Core\Module\SafeModuleBoot;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;

/**
 * The guard is the catch around one module: a throw is recorded, and the next module still boots.
 */
final class SafeModuleBootTest extends TestCase
{
    private string $directory = '';

    private ScriptedDatabase $database;

    private SafeModuleBoot $boot;

    private MetaKeySchemas $metaSchemas;

    private RecordingMetaKeyRegistrar $metaRegistrar;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-safe-boot-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->database = new ScriptedDatabase();
        $this->metaSchemas = new MetaKeySchemas();
        $this->metaRegistrar = new RecordingMetaKeyRegistrar();
        $this->boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            $this->metaSchemas,
            $this->metaRegistrar,
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testAThrowingModuleIsRecordedAndTheNextModuleStillBoots(): void
    {
        $started = [];
        $broken = $this->module('broken', '1.0.0', 'joos_broken_rows', static function () use (&$started): void {
            $started[] = 'broken';

            throw new \RuntimeException('broken module exploded');
        });
        $healthy = $this->module('healthy', '2.0.0', 'joos_healthy_rows', static function () use (&$started): void {
            $started[] = 'healthy';
        });

        $this->boot->boot([$broken, $healthy]);

        self::assertSame(['broken', 'healthy'], $started);
        self::assertSame(
            [
                ['wp_joos_module_state', 'broken', 'failed', '1.0.0', 'broken module exploded'],
                ['wp_joos_module_state', 'healthy', 'active', '2.0.0', ''],
            ],
            $this->saves(),
        );
    }

    public function testAModuleWithNoBootOfItsOwnIsRecordedActive(): void
    {
        $this->boot->boot([$this->module('billing', '1.0.0', 'joos_billing_rows')]);

        self::assertSame(
            [['wp_joos_module_state', 'billing', 'active', '1.0.0', '']],
            $this->saves(),
        );
    }

    public function testAFailedModuleIsSkippedUntilItsVersionChanges(): void
    {
        $started = 0;
        $module = $this->module('broken', '1.0.0', 'joos_broken_rows', static function () use (&$started): void {
            $started++;

            throw new \RuntimeException('broken module exploded');
        });
        $this->database->queuedRows = [[
            'module' => 'broken',
            'state' => 'failed',
            'version' => '1.0.0',
            'message' => 'broken module exploded',
        ]];

        $this->boot->boot([$module]);

        self::assertSame(0, $started);
        self::assertSame([], $this->saves());
    }

    public function testAFailedModuleIsTriedAgainWhenItsVersionChanges(): void
    {
        $started = 0;
        $module = $this->module('broken', '1.0.1', 'joos_broken_rows', static function () use (&$started): void {
            $started++;
        });
        $this->database->queuedRows = [[
            'state' => 'failed',
            'version' => '1.0.0',
            'message' => 'broken module exploded',
        ]];

        $this->boot->boot([$module]);

        self::assertSame(1, $started);
        self::assertSame(
            [['wp_joos_module_state', 'broken', 'active', '1.0.1', '']],
            $this->saves(),
        );
    }

    public function testAnActiveModuleAtTheSameVersionBootsAgain(): void
    {
        $started = 0;
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows', static function () use (&$started): void {
            $started++;
        });
        $this->database->queuedRows = [['state' => 'active', 'version' => '1.0.0']];

        $this->boot->boot([$module]);

        self::assertSame(1, $started);
    }

    public function testARowThatIsNotAFailureDoesNotSkipTheModule(): void
    {
        $started = 0;
        $boot = static function () use (&$started): void {
            $started++;
        };
        $this->database->queuedRows = [['version' => '1.0.0']];

        $this->boot->boot([$this->module('billing', '1.0.0', 'joos_billing_rows', $boot)]);

        self::assertSame(1, $started);
    }

    public function testAFailedRowWithoutAVersionIsTriedAgain(): void
    {
        $started = 0;
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows', static function () use (&$started): void {
            $started++;
        });
        $this->database->queuedRows = [['state' => 'failed', 'version' => null]];

        $this->boot->boot([$module]);

        self::assertSame(1, $started);
    }

    public function testAnUnreadableManifestIsRecordedOnceAndThenSkipped(): void
    {
        $states = new ModuleStateRepository($this->database, new ArrayCache());
        $boot = new SafeModuleBoot(
            $states,
            new CapabilityRegistry(),
            '0.1.0',
            $this->metaSchemas,
            $this->metaRegistrar,
        );
        $module = new ModuleRegistration('ghost', $this->directory . '/missing.json');

        $boot->boot([$module]);

        self::assertSame('failed', $this->saves()[0][2]);
        self::assertSame('', $this->saves()[0][3]);
        self::assertStringContainsString('could not be read', $this->savedMessage(0));

        $this->database->queuedRows = [['state' => 'failed', 'version' => '', 'message' => 'gone']];
        $this->database->statements = [];

        $boot->boot([$module]);

        self::assertSame([], $this->saves());
    }

    public function testAManifestRefusalIsRecordedAndTheNextModuleStillBoots(): void
    {
        $started = [];
        $refused = $this->module('refused', '1.0.0', 'joos_refused_rows', static function () use (&$started): void {
            $started[] = 'refused';
        });
        $this->rewrite($refused->manifestFile, ['core' => '^99.0']);
        $healthy = $this->module('healthy', '1.0.0', 'joos_healthy_rows', static function () use (&$started): void {
            $started[] = 'healthy';
        });

        $this->boot->boot([$refused, $healthy]);

        self::assertSame(['healthy'], $started);
        self::assertSame('failed', $this->saves()[0][2]);
        self::assertStringContainsString('Core range "^99.0"', $this->savedMessage(0));
        self::assertSame('healthy', $this->saves()[1][1]);
        self::assertSame('active', $this->saves()[1][2]);
    }

    public function testAManifestForADifferentKeyIsRecordedAndTheNextModuleStillBoots(): void
    {
        $started = false;
        $mismatched = new ModuleRegistration('shipping', $this->manifest('billing', '1.0.0', 'joos_billing_rows'));
        $healthy = $this->module('healthy', '1.0.0', 'joos_healthy_rows', static function () use (&$started): void {
            $started = true;
        });

        $this->boot->boot([$mismatched, $healthy]);

        self::assertTrue($started);
        self::assertSame('failed', $this->saves()[0][2]);
        self::assertStringContainsString('whose key is "billing"', $this->savedMessage(0));
    }

    public function testATableCollisionIsRecordedAndTheModuleAfterItStillBoots(): void
    {
        $started = [];
        $first = $this->module('alpha', '1.0.0', 'joos_shared_rows', static function () use (&$started): void {
            $started[] = 'alpha';
        });
        $collision = $this->module('beta', '1.0.0', 'joos_shared_rows', static function () use (&$started): void {
            $started[] = 'beta';
        });
        $later = $this->module('gamma', '1.0.0', 'joos_gamma_rows', static function () use (&$started): void {
            $started[] = 'gamma';
        });

        $this->boot->boot([$first, $collision, $later]);

        self::assertSame(['alpha', 'gamma'], $started);
        self::assertSame('failed', $this->saves()[1][2]);
        self::assertSame('beta', $this->saves()[1][1]);
        self::assertSame('active', $this->saves()[2][2]);
    }

    public function testAFailureThatCannotBeRecordedDoesNotStopTheNextModule(): void
    {
        $database = new ScriptedDatabase();
        $database->executeFailures = 1;
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            $this->metaSchemas,
            $this->metaRegistrar,
        );
        $started = [];

        $boot->boot([
            $this->module('broken', '1.0.0', 'joos_broken_rows', static function () use (&$started): void {
                $started[] = 'broken';

                throw new \RuntimeException('broken module exploded');
            }),
            $this->module('healthy', '1.0.0', 'joos_healthy_rows', static function () use (&$started): void {
                $started[] = 'healthy';
            }),
        ]);

        self::assertSame(['broken', 'healthy'], $started);
    }

    public function testAC1AndAC3AnAcceptedModuleRegistersItsMetaForValidationAndWithThePlatform(): void
    {
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($module->manifestFile, [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'meta' => [[
                    'key' => 'invoice_total',
                    'object_type' => 'post',
                    'single' => true,
                    'schema' => ['type' => 'integer'],
                ]],
            ],
        ]);

        $this->boot->boot([$module]);

        // Both halves happen together: a key validated but unregistered would not be
        // reported as registered, and one registered but unvalidated would take anything.
        self::assertSame(['post/invoice_total'], $this->metaRegistrar->keys());
        self::assertSame('integer', $this->metaSchemas->schemaFor('post', 'invoice_total')->type ?? null);
    }

    public function testAModuleThatIsRefusedRegistersNoMetaAtAll(): void
    {
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($module->manifestFile, [
            'core' => '^9.0',
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'meta' => [[
                    'key' => 'invoice_total',
                    'object_type' => 'post',
                    'single' => true,
                    'schema' => ['type' => 'integer'],
                ]],
            ],
        ]);

        $this->boot->boot([$module]);

        self::assertSame([], $this->metaRegistrar->keys());
        self::assertNull($this->metaSchemas->schemaFor('post', 'invoice_total'));
    }

    public function testAStateThatCouldNotBeWrittenLeavesNoMetaRegistered(): void
    {
        // The write of the active row is the moment the module counts, so a failure
        // there must leave the registries as they were: otherwise a later module
        // declaring the same key would replace this schema instead of colliding with a
        // claim nobody holds.
        $this->database->executeFailures = 1;
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($this->manifestOf($module), [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'meta' => [[
                    'key' => 'invoice_total',
                    'object_type' => 'post',
                    'single' => true,
                    'schema' => ['type' => 'integer'],
                ]],
            ],
        ]);

        $this->boot->boot([$module]);

        self::assertSame([], $this->metaRegistrar->keys());
        self::assertNull($this->metaSchemas->schemaFor('post', 'invoice_total'));
    }

    public function testAKeyThePlatformRefusesIsNotPublishedForValidation(): void
    {
        // The platform is asked first: a key Core would judge but nothing registered is
        // the half-registered state the two registrations exist to prevent.
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            $this->metaSchemas,
            new RefusingMetaKeyRegistrar(),
        );
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($this->manifestOf($module), [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'meta' => [[
                    'key' => 'invoice_total',
                    'object_type' => 'post',
                    'single' => true,
                    'schema' => ['type' => 'integer'],
                ]],
            ],
        ]);

        $boot->boot([$module]);

        self::assertNull($this->metaSchemas->schemaFor('post', 'invoice_total'));
        self::assertSame(SafeModuleBoot::FAILED, $this->saves()[1][2] ?? null);
    }

    public function testAHostWithTheSchemasButNoRegistrarPublishesNoMeta(): void
    {
        // One registry without the other is not half the feature: a key judged by Core
        // but registered nowhere is exactly what must not happen, so neither happens.
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            $this->metaSchemas,
        );
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($this->manifestOf($module), [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'meta' => [[
                    'key' => 'invoice_total',
                    'object_type' => 'post',
                    'single' => true,
                    'schema' => ['type' => 'integer'],
                ]],
            ],
        ]);

        $boot->boot([$module]);

        self::assertNull($this->metaSchemas->schemaFor('post', 'invoice_total'));
        self::assertSame(
            [['wp_joos_module_state', 'billing', 'active', '1.0.0', '']],
            $this->saves(),
        );
    }

    public function testAHostWithNoMetaRegistriesStillBootsItsModules(): void
    {
        // A registry a host does not hold means it declares no meta of its own; it must
        // not mean the site's modules quietly stop booting.
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
        );

        $boot->boot([$this->module('billing', '1.0.0', 'joos_billing_rows')]);

        self::assertSame(
            [['wp_joos_module_state', 'billing', 'active', '1.0.0', '']],
            $this->saves(),
        );
    }

    public function testAC1AnAcceptedModuleHandsItsIntervalsToTheRegistry(): void
    {
        $intervals = new DeclaredIntervals();
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            intervals: $intervals,
        );
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        $this->rewrite($this->manifestOf($module), [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'schedules' => [
                    ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
                ],
            ],
        ]);

        $boot->boot([$module]);

        self::assertSame(['every_five_minutes'], array_keys($intervals->all()));
        self::assertSame(300, $intervals->all()['every_five_minutes']->interval);
    }

    public function testAnIntervalIsNotYetThereWhileTheModuleIsBooting(): void
    {
        // The documented boundary (docs/module-manifest.md, "Schedules"): a declaration
        // is kept once the manifest is accepted and the callback has returned, so a
        // refused module leaves nothing behind. A module therefore creates its events
        // after boot, not inside the callback, where WordPress does not know the name.
        $intervals = new DeclaredIntervals();
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            intervals: $intervals,
        );
        $duringBoot = null;
        $module = $this->module(
            'billing',
            '1.0.0',
            'joos_billing_rows',
            static function () use ($intervals, &$duringBoot): void {
                $duringBoot = array_keys($intervals->all());
            },
        );
        $this->rewrite($this->manifestOf($module), [
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'schedules' => [
                    ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
                ],
            ],
        ]);

        $boot->boot([$module]);

        self::assertSame([], $duringBoot);
        self::assertSame(['every_five_minutes'], array_keys($intervals->all()));
    }

    public function testAModuleThatIsRefusedLeavesNoScheduleBehind(): void
    {
        $intervals = new DeclaredIntervals();
        $boot = new SafeModuleBoot(
            new ModuleStateRepository($this->database, new ArrayCache()),
            new CapabilityRegistry(),
            '0.1.0',
            intervals: $intervals,
        );
        $module = $this->module('billing', '1.0.0', 'joos_billing_rows');
        // A core range this Core does not satisfy: the manifest is refused as a whole,
        // and a site must not be left running the schedule of a module that never booted.
        $this->rewrite($this->manifestOf($module), [
            'core' => '^9.0',
            'owns' => [
                'tables' => ['joos_billing_rows'],
                'schedules' => [
                    ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
                ],
            ],
        ]);

        $boot->boot([$module]);

        self::assertSame([], $intervals->all());
    }

    private function manifestOf(ModuleRegistration $module): string
    {
        return $module->manifestFile;
    }

    /**
     * @param null|callable(): void $start
     */
    private function module(string $key, string $version, string $table, ?callable $start = null): ModuleRegistration
    {
        return new ModuleRegistration(
            $key,
            $this->manifest($key, $version, $table),
            $start === null ? null : Closure::fromCallable($start),
        );
    }

    private function manifest(string $key, string $version, string $table): string
    {
        $path = $this->directory . '/' . $key . '.json';
        $this->write($path, [
            'key' => $key,
            'version' => $version,
            'core' => '^0.1',
            'requires' => ['php' => '^8.3'],
            'owns' => ['tables' => [$table]],
            'capabilities' => [],
        ]);

        return $path;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function rewrite(string $path, array $overrides): void
    {
        $decoded = json_decode((string) file_get_contents($path), true);

        if (!is_array($decoded)) {
            throw new \RuntimeException('The manifest is not an object.');
        }

        $payload = $overrides;

        foreach ($decoded as $key => $value) {
            if (is_string($key) && !array_key_exists($key, $payload)) {
                $payload[$key] = $value;
            }
        }

        $this->write($path, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function write(string $path, array $payload): void
    {
        file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function savedMessage(int $index): string
    {
        $message = $this->saves()[$index][4] ?? null;

        if (!is_string($message)) {
            throw new \RuntimeException('The failure message was not recorded.');
        }

        return $message;
    }

    /**
     * @return list<list<int|string>>
     */
    private function saves(): array
    {
        $saves = [];

        foreach ($this->database->statements as $statement) {
            if (str_starts_with($statement[0], 'INSERT')) {
                $saves[] = $statement[1];
            }
        }

        return $saves;
    }
}
