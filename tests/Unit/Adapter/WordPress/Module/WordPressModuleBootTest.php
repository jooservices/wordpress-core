<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Module;

use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleBoot;
use JOOservices\Core\Adapter\WordPress\Module\WordPressModuleHook;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Module\ActiveModuleSet;
use JOOservices\Core\Module\ModuleBootOrder;
use JOOservices\Core\Module\ModuleRegistrar;
use JOOservices\Core\Module\ModuleRegistry;
use JOOservices\Core\Persistence\Database;
use JOOservices\Core\Meta\MetaKeyRegistrar;
use JOOservices\Core\Meta\MetaKeySchemas;
use JOOservices\Core\Tests\Unit\Module\RecordingMetaKeyRegistrar;
use JOOservices\Core\Persistence\Repository\ModuleStateRepository;
use JOOservices\Core\Schedule\DeclaredIntervals;
use JOOservices\Core\Tests\Unit\Module\HookRecorder;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

final class WordPressModuleBootTest extends TestCase
{
    private string $directory = '';

    /** @var list<string> */
    private array $booted = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/Module/stubs/wordpress-hooks.php';
    }

    protected function setUp(): void
    {
        HookRecorder::reset();
        ActiveModuleSet::forget();
        $this->directory = sys_get_temp_dir() . '/joos-wp-boot-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->booted = [];
    }

    protected function tearDown(): void
    {
        HookRecorder::reset();
        ActiveModuleSet::forget();

        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testAThrowingModuleIsRecordedInRegistrationOrderAndTheNextOneBoots(): void
    {
        $database = new ScriptedDatabase();
        $this->listen();

        (new WordPressModuleBoot())->boot($this->container($database));

        self::assertSame(['broken', 'healthy'], $this->booted);
        self::assertSame('failed', $this->saved($database)[0][2]);
        self::assertSame('broken module exploded', $this->saved($database)[0][4]);
        self::assertSame('active', $this->saved($database)[1][2]);
    }

    public function testABootOrderFromTheContainerReplacesRegistrationOrder(): void
    {
        $database = new ScriptedDatabase();
        $this->listen();
        $order = new class implements ModuleBootOrder {
            public function order(ModuleRegistry $registry): array
            {
                return array_reverse($registry->all());
            }
        };

        (new WordPressModuleBoot())->boot($this->container($database, [ModuleBootOrder::class => $order]));

        self::assertSame(['healthy', 'broken'], $this->booted);
    }

    public function testAContainerOrderOfTheWrongTypeLeavesRegistrationOrder(): void
    {
        $database = new ScriptedDatabase();
        $this->listen();

        (new WordPressModuleBoot())->boot($this->container($database, [ModuleBootOrder::class => new stdClass()]));

        self::assertSame(['broken', 'healthy'], $this->booted);
    }

    public function testModulesAreNotCollectedWhenTheStateTableIsMissing(): void
    {
        $database = new ScriptedDatabase();
        $database->tablesFound = false;

        (new WordPressModuleBoot())->boot($this->container($database));

        self::assertArrayNotHasKey(WordPressModuleHook::HOOK, HookRecorder::$fired);
    }

    public function testADatabaseTheContainerCannotSupplyDoesNotBootModules(): void
    {
        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            Database::class => new stdClass(),
        ]));

        self::assertArrayNotHasKey(WordPressModuleHook::HOOK, HookRecorder::$fired);
    }

    public function testAStateRepositoryOfTheWrongTypeDoesNotBootModules(): void
    {
        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            ModuleStateRepository::class => new stdClass(),
        ]));

        self::assertArrayNotHasKey(WordPressModuleHook::HOOK, HookRecorder::$fired);
    }

    public function testACapabilityRegistryOfTheWrongTypeDoesNotBootModules(): void
    {
        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            CapabilityRegistry::class => new stdClass(),
        ]));

        self::assertArrayNotHasKey(WordPressModuleHook::HOOK, HookRecorder::$fired);
    }

    public function testARegistryCollectedBeforeBootIsWhatBoots(): void
    {
        $manifest = $this->manifest('remembered', 'joos_remembered_rows');
        $booted = false;
        $registrar = new ModuleRegistrar();
        $registrar->register('remembered', $manifest, static function () use (&$booted): void {
            $booted = true;
        });
        ActiveModuleSet::remember($registrar->close());

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase()));

        self::assertTrue($booted);
        self::assertArrayNotHasKey(WordPressModuleHook::HOOK, HookRecorder::$fired);
    }

    public function testAPluginThatThrowsWhileRegisteringDoesNotEscapeTheBoot(): void
    {
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (): void {
            throw new RuntimeException('registration exploded');
        };

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase()));

        self::assertSame(1, HookRecorder::$fired[WordPressModuleHook::HOOK]);
    }

    private function listen(): void
    {
        $broken = $this->manifest('broken', 'joos_broken_rows');
        $healthy = $this->manifest('healthy', 'joos_healthy_rows');
        /** @var list<string> $booted */
        $booted = &$this->booted;
        HookRecorder::$listeners[WordPressModuleHook::HOOK][] = static function (ModuleRegistrar $registrar) use (
            $broken,
            $healthy,
            &$booted,
        ): void {
            $registrar->register('broken', $broken, static function () use (&$booted): void {
                $booted[] = 'broken';

                throw new RuntimeException('broken module exploded');
            });
            $registrar->register('healthy', $healthy, static function () use (&$booted): void {
                $booted[] = 'healthy';
            });
        };
    }

    private function manifest(string $key, string $table): string
    {
        $path = $this->directory . '/' . $key . '.json';
        file_put_contents($path, json_encode([
            'key' => $key,
            'version' => '1.0.0',
            'core' => '^0.1',
            'requires' => ['php' => '^8.3'],
            'owns' => ['tables' => [$table]],
            'capabilities' => [],
        ], JSON_THROW_ON_ERROR));

        return $path;
    }

    public function testAC1TheMetaRegistriesOfTheContainerAreTheOnesTheModulesFill(): void
    {
        $schemas = new MetaKeySchemas();
        $registrar = new RecordingMetaKeyRegistrar();
        $manifest = $this->manifest('billing', 'joos_billing_rows');
        $this->declareMeta($manifest);
        $modules = new ModuleRegistrar();
        $modules->register('billing', $manifest);
        ActiveModuleSet::remember($modules->close());

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            MetaKeySchemas::class => $schemas,
            MetaKeyRegistrar::class => $registrar,
        ]));

        self::assertSame(['post/invoice_total'], $registrar->keys());
        self::assertSame('integer', $schemas->schemaFor('post', 'invoice_total')->type ?? null);
    }

    public function testTheValidatorOfTheContainerJudgesADeclaredSchemaBeforeTheModuleIsActive(): void
    {
        // The engine the container holds is the one that will judge the values, so a
        // declaration it cannot use refuses the manifest instead of leaving a module
        // active whose every write would answer with a fault.
        $schemas = new MetaKeySchemas();
        $registrar = new RecordingMetaKeyRegistrar();
        $manifest = $this->manifest('billing', 'joos_billing_rows');
        $this->declareMetaSchema($manifest, ['type' => 7]);
        $modules = new ModuleRegistrar();
        $modules->register('billing', $manifest);
        ActiveModuleSet::remember($modules->close());
        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            MetaKeySchemas::class => $schemas,
            MetaKeyRegistrar::class => $registrar,
            SchemaValidator::class => new SchemaValidator(
                new SchemaLoader('https://joos.test/schemas/', dirname(__DIR__, 4) . '/schemas'),
            ),
        ]));

        self::assertSame([], $registrar->keys());
        self::assertNull($schemas->schemaFor('post', 'invoice_total'));
    }

    public function testAContainerWithoutTheMetaRegistriesStillBootsItsModules(): void
    {
        // They are Core's own services, but a host that does not hold them declares no
        // meta rather than losing its modules.
        $booted = false;
        $manifest = $this->manifest('billing', 'joos_billing_rows');
        $modules = new ModuleRegistrar();
        $modules->register('billing', $manifest, static function () use (&$booted): void {
            $booted = true;
        });
        ActiveModuleSet::remember($modules->close());

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase()));

        self::assertTrue($booted);
    }

    public function testAC1TheIntervalRegistryOfTheContainerIsTheOneTheModulesFill(): void
    {
        $intervals = new DeclaredIntervals();
        $manifest = $this->manifest('timing', 'joos_timing_rows');
        $this->declareInterval($manifest);
        $registrar = new ModuleRegistrar();
        $registrar->register('timing', $manifest);
        ActiveModuleSet::remember($registrar->close());

        (new WordPressModuleBoot())->boot($this->container(
            new ScriptedDatabase(),
            [DeclaredIntervals::class => $intervals],
        ));

        self::assertSame(['every_five_minutes'], array_keys($intervals->all()));
    }

    public function testAContainerWithoutAnIntervalRegistryStillBootsItsModules(): void
    {
        // The registry is Core's own service, but a host that does not hold it declares
        // no interval rather than losing its modules.
        $booted = false;
        $manifest = $this->manifest('timing', 'joos_timing_rows');
        $registrar = new ModuleRegistrar();
        $registrar->register('timing', $manifest, static function () use (&$booted): void {
            $booted = true;
        });
        ActiveModuleSet::remember($registrar->close());

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase()));

        self::assertTrue($booted);
    }

    public function testMetaRegistriesOfTheWrongTypeAreIgnored(): void
    {
        $booted = false;
        $manifest = $this->manifest('billing', 'joos_billing_rows');
        $modules = new ModuleRegistrar();
        $modules->register('billing', $manifest, static function () use (&$booted): void {
            $booted = true;
        });
        ActiveModuleSet::remember($modules->close());

        (new WordPressModuleBoot())->boot($this->container(new ScriptedDatabase(), [
            MetaKeySchemas::class => new ArrayCache(),
            MetaKeyRegistrar::class => new ArrayCache(),
        ]));

        self::assertTrue($booted);
    }

    public function testAnIntervalRegistryOfTheWrongTypeIsIgnored(): void
    {
        $booted = false;
        $manifest = $this->manifest('timing', 'joos_timing_rows');
        $registrar = new ModuleRegistrar();
        $registrar->register('timing', $manifest, static function () use (&$booted): void {
            $booted = true;
        });
        ActiveModuleSet::remember($registrar->close());

        (new WordPressModuleBoot())->boot($this->container(
            new ScriptedDatabase(),
            [DeclaredIntervals::class => new ArrayCache()],
        ));

        self::assertTrue($booted);
    }

    /**
     * Rewrites a written manifest so it declares one interval.
     */
    private function declareInterval(string $manifest): void
    {
        $decoded = json_decode((string) file_get_contents($manifest), true);
        $decoded = is_array($decoded) ? $decoded : [];
        $owns = is_array($decoded['owns'] ?? null) ? $decoded['owns'] : [];
        $owns['schedules'] = [
            ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
        ];
        $decoded['owns'] = $owns;
        file_put_contents($manifest, (string) json_encode($decoded, JSON_THROW_ON_ERROR));
    }

    /**
     * Rewrites a written manifest so it declares one meta key.
     */
    /**
     * Rewrites a written manifest so it declares one meta key with the given schema.
     */
    private function declareMetaSchema(string $manifest, mixed $schema): void
    {
        $decoded = json_decode((string) file_get_contents($manifest), true);
        $decoded = is_array($decoded) ? $decoded : [];
        $owns = is_array($decoded['owns'] ?? null) ? $decoded['owns'] : [];
        $owns['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => $schema,
        ]];
        $decoded['owns'] = $owns;
        file_put_contents($manifest, (string) json_encode($decoded, JSON_THROW_ON_ERROR));
    }

    private function declareMeta(string $manifest): void
    {
        $decoded = json_decode((string) file_get_contents($manifest), true);
        $decoded = is_array($decoded) ? $decoded : [];
        $owns = is_array($decoded['owns'] ?? null) ? $decoded['owns'] : [];
        $owns['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 'integer'],
        ]];
        $decoded['owns'] = $owns;
        file_put_contents($manifest, (string) json_encode($decoded, JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<class-string, object> $replacements
     */
    private function container(Database $database, array $replacements = []): ContainerInterface
    {
        $services = [
            Database::class => $database,
            ModuleStateRepository::class => new ModuleStateRepository($database, new ArrayCache()),
            CapabilityRegistry::class => new CapabilityRegistry(),
        ];

        foreach ($replacements as $id => $service) {
            $services[$id] = $service;
        }

        return new class ($services) implements ContainerInterface {
            /** @param array<string, object> $services */
            public function __construct(private array $services)
            {
            }

            public function get(string $id): mixed
            {
                return $this->services[$id];
            }

            public function has(string $id): bool
            {
                return array_key_exists($id, $this->services);
            }
        };
    }

    /**
     * @return list<list<int|string>>
     */
    private function saved(ScriptedDatabase $database): array
    {
        $saves = [];

        foreach ($database->statements as $statement) {
            if (str_starts_with($statement[0], 'INSERT')) {
                $saves[] = $statement[1];
            }
        }

        return $saves;
    }
}
