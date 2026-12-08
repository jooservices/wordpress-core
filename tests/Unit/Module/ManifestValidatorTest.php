<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Module\ClaimLedger;
use JOOservices\Core\Module\CoreVersion;
use JOOservices\Core\Module\ManifestException;
use JOOservices\Core\Module\ManifestValidator;
use JOOservices\Core\Module\ModuleManifest;
use JOOservices\Core\Module\SemVer;
use JOOservices\Core\Persistence\Migration\CoreMigrations;
use JOOservices\Core\Persistence\Migration\CoreTables;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ManifestValidatorTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/fixtures';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-manifest-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $paths = glob($this->directory . '/*');

        if ($paths !== false) {
            foreach ($paths as $path) {
                unlink($path);
            }
        }

        rmdir($this->directory);
    }

    public function testACoreRangeThatDoesNotMatchNamesTheRange(): void
    {
        $fixture = self::FIXTURES . '/core-range.json';
        $coreVersion = CoreVersion::fromPluginHeader($this->pluginFile());
        $declared = (string) file_get_contents($fixture);

        self::assertStringContainsString('"^99.0"', $declared);

        $exception = $this->refusal($this->validator($coreVersion), $fixture);

        self::assertSame(ManifestException::CODE_CORE_RANGE, $exception->errorCode());
        self::assertSame(
            sprintf(ManifestException::CORE_RANGE, '^99.0', $coreVersion),
            $exception->getMessage(),
        );
    }

    public function testARangeThatMatchesTheRunningCoreIsAccepted(): void
    {
        $coreVersion = CoreVersion::fromPluginHeader($this->pluginFile());
        $version = SemVer::parse($coreVersion);
        $payload = $this->payload();
        $payload['core'] = '^' . $version->major . '.' . $version->minor;

        $manifest = $this->validator($coreVersion)->boot($this->write($payload));

        self::assertSame('billing', $manifest->key);
        self::assertSame($payload['core'], $manifest->core);
    }

    public function testAnInjectedCoreVersionIsWhatTheRangeIsComparedWith(): void
    {
        $payload = $this->payload();
        $payload['core'] = '^1.0';
        $path = $this->write($payload);

        $accepted = $this->validator('1.4.0')->boot($path);

        self::assertSame('^1.0', $accepted->core);

        $exception = $this->refusal($this->validator('2.0.0'), $path);

        self::assertSame(sprintf(ManifestException::CORE_RANGE, '^1.0', '2.0.0'), $exception->getMessage());
    }

    public function testACapabilityAnotherModuleAlreadyRegisteredNamesBothOwners(): void
    {
        $fixture = self::FIXTURES . '/capability-collision.json';
        $declared = (string) file_get_contents($fixture);

        self::assertStringContainsString('"billing"', $declared);
        self::assertStringContainsString('"invoice.issue@v1"', $declared);

        $coreVersion = CoreVersion::fromPluginHeader($this->pluginFile());
        $registry = new CapabilityRegistry();
        $ledger = $this->accept($registry, $coreVersion, 'ledger', ['invoice.issue@v1'], []);
        $registry->register(
            $this->contract('invoice.issue@v1'),
            new RuntimeContainer([
                new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
            ]),
        );

        $exception = $this->refusal($this->validator($coreVersion, $registry, $ledger), $fixture);

        self::assertSame(ManifestException::CODE_CAPABILITY_COLLISION, $exception->errorCode());
        self::assertSame(
            sprintf(ManifestException::CAPABILITY_COLLISION, 'invoice.issue@v1', 'ledger', 'billing'),
            $exception->getMessage(),
        );
    }

    public function testACapabilityRegisteredByCoreNamesCoreAndTheAskingModule(): void
    {
        $registry = new CapabilityRegistry();
        $registry->register(
            $this->contract('invoice.issue@v1'),
            new RuntimeContainer([
                new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
            ]),
        );
        $payload = $this->payload();
        $payload['capabilities'] = ['invoice.issue@v1'];

        $exception = $this->refusal($this->validator('1.4.0', $registry), $this->write($payload));

        self::assertSame(
            sprintf(ManifestException::CAPABILITY_COLLISION, 'invoice.issue@v1', CoreMigrations::OWNER, 'billing'),
            $exception->getMessage(),
        );
    }

    public function testACapabilityClaimedByAnAcceptedModuleIsRefusedBeforeItIsRegistered(): void
    {
        $coreVersion = '1.4.0';
        $registry = new CapabilityRegistry();
        $ledger = $this->accept($registry, $coreVersion, 'ledger', ['invoice.issue@v1'], []);
        $payload = $this->payload();
        $payload['capabilities'] = ['invoice.issue@v1'];

        $exception = $this->refusal($this->validator($coreVersion, $registry, $ledger), $this->write($payload));

        self::assertSame(
            sprintf(ManifestException::CAPABILITY_COLLISION, 'invoice.issue@v1', 'ledger', 'billing'),
            $exception->getMessage(),
        );
    }

    public function testATableCoreAlreadyOwnsNamesBothOwners(): void
    {
        $fixture = self::FIXTURES . '/table-collision.json';
        $declared = (string) file_get_contents($fixture);

        self::assertStringContainsString('"joos_jobs"', $declared);
        self::assertStringContainsString('"billing"', $declared);

        $exception = $this->refusal(
            $this->validator(CoreVersion::fromPluginHeader($this->pluginFile())),
            $fixture,
        );

        self::assertSame(ManifestException::CODE_TABLE_COLLISION, $exception->errorCode());
        self::assertSame(
            sprintf(ManifestException::TABLE_COLLISION, 'joos_jobs', CoreMigrations::OWNER, 'billing'),
            $exception->getMessage(),
        );
    }

    public function testEveryCoreTableIsRefusedWithCoreAsTheOwner(): void
    {
        foreach (CoreTables::all() as $table) {
            $payload = $this->payload();
            $payload['owns']['tables'] = [$table];

            $exception = $this->refusal($this->validator('1.4.0'), $this->write($payload, $table . '.json'));

            self::assertSame(
                sprintf(ManifestException::TABLE_COLLISION, $table, CoreMigrations::OWNER, 'billing'),
                $exception->getMessage(),
                $table,
            );
        }
    }

    public function testATableAnotherModuleOwnsNamesBothOwners(): void
    {
        $ledger = $this->accept(new CapabilityRegistry(), '1.4.0', 'billing', [], ['joos_invoices']);
        $payload = $this->payload();
        $payload['key'] = 'shipping';
        $payload['owns']['tables'] = ['joos_invoices'];

        $exception = $this->refusal($this->validator('1.4.0', null, $ledger), $this->write($payload, 'shipping.json'));

        self::assertSame(
            sprintf(ManifestException::TABLE_COLLISION, 'joos_invoices', 'billing', 'shipping'),
            $exception->getMessage(),
        );
    }

    public function testAMalformedManifestNamesTheOffendingField(): void
    {
        $fixture = self::FIXTURES . '/malformed-version.json';
        $declared = (string) file_get_contents($fixture);

        self::assertStringContainsString('"latest"', $declared);

        $exception = $this->refusal($this->validator('1.4.0'), $fixture);

        self::assertSame(ManifestException::CODE_MALFORMED, $exception->errorCode());
        self::assertSame(sprintf(ManifestException::FIELD_INVALID, 'version'), $exception->getMessage());
    }

    public function testEachDocumentedFieldIsRequired(): void
    {
        foreach (ModuleManifest::FIELDS as $field) {
            $exception = $this->refusal($this->validator('1.4.0'), $this->without($field));

            self::assertSame(sprintf(ManifestException::FIELD_REQUIRED, $field), $exception->getMessage(), $field);
        }
    }

    public function testAnOptionalFieldMayBeLeftOutAndIsEmptyWhenItIs(): void
    {
        // A module that depends on nothing says nothing, so every manifest written
        // before dependencies existed is still a valid manifest.
        foreach (ModuleManifest::OPTIONAL_FIELDS as $field) {
            $manifest = $this->validator('1.4.0')->boot($this->without($field));

            self::assertSame([], $manifest->modules, $field);
        }
    }

    public function testAFieldOfTheWrongTypeOrAnEmptyFieldIsNamed(): void
    {
        /** @var array<string, array{array<string, mixed>, string}> $cases */
        $cases = [
            'key type' => [$this->replace('key', 1), sprintf(ManifestException::FIELD_TYPE, 'key')],
            'key empty' => [$this->replace('key', ''), sprintf(ManifestException::FIELD_EMPTY, 'key')],
            'version type' => [$this->replace('version', 1), sprintf(ManifestException::FIELD_TYPE, 'version')],
            'core empty' => [$this->replace('core', ''), sprintf(ManifestException::FIELD_EMPTY, 'core')],
            'requires type' => [$this->replace('requires', []), sprintf(ManifestException::FIELD_TYPE, 'requires')],
            'requires.php type' => [
                $this->replaceNested('requires', 'php', 8),
                sprintf(ManifestException::FIELD_TYPE, 'requires.php'),
            ],
            'requires.php empty' => [
                $this->replaceNested('requires', 'php', ''),
                sprintf(ManifestException::FIELD_EMPTY, 'requires.php'),
            ],
            'requires.modules type' => [
                $this->replaceNested('requires', 'modules', 'billing'),
                sprintf(ManifestException::FIELD_TYPE, 'requires.modules'),
            ],
            'requires.modules item' => [
                $this->replaceNested('requires', 'modules', [1]),
                sprintf(ManifestException::FIELD_TYPE, 'requires.modules'),
            ],
            'requires.modules empty item' => [
                $this->replaceNested('requires', 'modules', ['']),
                sprintf(ManifestException::FIELD_EMPTY, 'requires.modules'),
            ],
            'owns type' => [$this->replace('owns', []), sprintf(ManifestException::FIELD_TYPE, 'owns')],
            'owns.tables type' => [
                $this->replaceNested('owns', 'tables', 'joos_invoices'),
                sprintf(ManifestException::FIELD_TYPE, 'owns.tables'),
            ],
            'owns.tables item' => [
                $this->replaceNested('owns', 'tables', [1]),
                sprintf(ManifestException::FIELD_TYPE, 'owns.tables'),
            ],
            'owns.tables empty item' => [
                $this->replaceNested('owns', 'tables', ['']),
                sprintf(ManifestException::FIELD_EMPTY, 'owns.tables'),
            ],
            'capabilities type' => [
                $this->replace('capabilities', new stdClass()),
                sprintf(ManifestException::FIELD_TYPE, 'capabilities'),
            ],
            'capabilities item' => [
                $this->replace('capabilities', [1]),
                sprintf(ManifestException::FIELD_TYPE, 'capabilities'),
            ],
            'capabilities empty item' => [
                $this->replace('capabilities', ['']),
                sprintf(ManifestException::FIELD_EMPTY, 'capabilities'),
            ],
        ];

        foreach ($cases as $label => [$payload, $message]) {
            $exception = $this->refusal($this->validator('1.4.0'), $this->write($payload, $label . '.json'));

            self::assertSame($message, $exception->getMessage(), $label);
        }
    }

    public function testAnUnknownFieldIsNamed(): void
    {
        $payload = $this->payload();
        $payload['notes'] = 'no';
        $requires = $this->payload();
        $requires['requires']['ext'] = 'json';
        $owns = $this->payload();
        $owns['owns']['views'] = [];

        self::assertSame(
            sprintf(ManifestException::FIELD_UNKNOWN, 'notes'),
            $this->refusal($this->validator('1.4.0'), $this->write($payload, 'notes.json'))->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::FIELD_UNKNOWN, 'requires.ext'),
            $this->refusal($this->validator('1.4.0'), $this->write($requires, 'ext.json'))->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::FIELD_UNKNOWN, 'owns.views'),
            $this->refusal($this->validator('1.4.0'), $this->write($owns, 'views.json'))->getMessage(),
        );
    }

    public function testAnInvalidKeyVersionRangeCapabilityOrTableIsNamed(): void
    {
        /** @var array<string, array{array<string, mixed>, string}> $cases */
        $cases = [
            'key' => [$this->replace('key', 'Billing'), sprintf(ManifestException::FIELD_INVALID, 'key')],
            'reserved' => [
                $this->replace('key', CoreMigrations::OWNER),
                sprintf(ManifestException::FIELD_INVALID, 'key'),
            ],
            'version' => [$this->replace('version', '1.2'), sprintf(ManifestException::FIELD_INVALID, 'version')],
            'core' => [$this->replace('core', '1.2'), sprintf(ManifestException::FIELD_INVALID, 'core')],
            'php' => [
                $this->replaceNested('requires', 'php', 'nope'),
                sprintf(ManifestException::FIELD_INVALID, 'requires.php'),
            ],
            'module' => [
                $this->replaceNested('requires', 'modules', ['Billing']),
                sprintf(ManifestException::FIELD_INVALID, 'requires.modules'),
            ],
            'reserved module' => [
                $this->replaceNested('requires', 'modules', [CoreMigrations::OWNER]),
                sprintf(ManifestException::FIELD_INVALID, 'requires.modules'),
            ],
            'capability' => [
                $this->replace('capabilities', ['Invoice@v1']),
                sprintf(ManifestException::FIELD_INVALID, 'capabilities'),
            ],
            'capability version' => [
                $this->replace('capabilities', ['invoice.issue@v0']),
                sprintf(ManifestException::FIELD_INVALID, 'capabilities'),
            ],
            'table' => [
                $this->replaceNested('owns', 'tables', ['wp_posts']),
                sprintf(ManifestException::FIELD_INVALID, 'owns.tables'),
            ],
            'table shape' => [
                $this->replaceNested('owns', 'tables', ['joos_']),
                sprintf(ManifestException::FIELD_INVALID, 'owns.tables'),
            ],
        ];

        foreach ($cases as $label => [$payload, $message]) {
            $exception = $this->refusal($this->validator('1.4.0'), $this->write($payload, $label . '.json'));

            self::assertSame($message, $exception->getMessage(), $label);
        }
    }

    public function testADuplicateClaimInsideOneManifestIsNamed(): void
    {
        $capabilities = $this->payload();
        $capabilities['capabilities'] = ['invoice.issue@v1', 'invoice.issue@v1'];
        $tables = $this->payload();
        $tables['owns']['tables'] = ['joos_invoices', 'joos_invoices'];
        $modules = $this->payload();
        $modules['requires']['modules'] = ['shipping', 'shipping'];

        self::assertSame(
            sprintf(ManifestException::FIELD_DUPLICATE, 'capabilities', 'invoice.issue@v1'),
            $this->refusal($this->validator('1.4.0'), $this->write($capabilities, 'capabilities.json'))->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::FIELD_DUPLICATE, 'owns.tables', 'joos_invoices'),
            $this->refusal($this->validator('1.4.0'), $this->write($tables, 'tables.json'))->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::FIELD_DUPLICATE, 'requires.modules', 'shipping'),
            $this->refusal($this->validator('1.4.0'), $this->write($modules, 'modules.json'))->getMessage(),
        );
    }

    public function testTheModulesAManifestDependsOnAreReturnedInDeclaredOrder(): void
    {
        $payload = $this->payload();
        $payload['requires']['modules'] = ['shipping', 'joos/tax'];

        $manifest = $this->validator('1.4.0')->boot($this->write($payload));

        self::assertSame(['shipping', 'joos/tax'], $manifest->modules);
    }

    public function testAPhpRangeIsCheckedForSyntaxOnly(): void
    {
        $payload = $this->payload();
        $payload['requires']['php'] = '^9.0';
        $payload['capabilities'] = ['invoice.issue@v1'];
        $payload['owns']['tables'] = ['joos_invoices'];

        $manifest = $this->validator('1.4.0')->boot($this->write($payload));

        self::assertSame('^9.0', $manifest->php);
        self::assertSame(['invoice.issue@v1'], $manifest->capabilities);
        self::assertSame(['joos_invoices'], $manifest->tables);
        self::assertSame('1.0.0', $manifest->version);
    }

    public function testAManifestThatIsNotJsonOrNotAnObjectNamesTheDocument(): void
    {
        $object = $this->writeRaw('[1, 2]', 'array.json');
        $scalar = $this->writeRaw('null', 'null.json');
        $broken = $this->writeRaw('{', 'broken.json');
        $missing = $this->directory . '/missing.json';
        $locked = $this->writeRaw('{"key":"billing"}', 'locked.json');
        chmod($locked, 0000);

        self::assertSame(
            sprintf(ManifestException::FIELD_TYPE, 'manifest'),
            $this->refusal($this->validator('1.4.0'), $object)->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::FIELD_TYPE, 'manifest'),
            $this->refusal($this->validator('1.4.0'), $scalar)->getMessage(),
        );
        self::assertSame(
            ManifestException::NOT_JSON,
            $this->refusal($this->validator('1.4.0'), $broken)->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::UNREADABLE, $missing),
            $this->refusal($this->validator('1.4.0'), $missing)->getMessage(),
        );
        self::assertSame(
            sprintf(ManifestException::UNREADABLE, $this->directory),
            $this->refusal($this->validator('1.4.0'), $this->directory)->getMessage(),
        );

        try {
            self::assertSame(
                sprintf(ManifestException::UNREADABLE, $locked),
                $this->refusal($this->validator('1.4.0'), $locked)->getMessage(),
            );
        } finally {
            chmod($locked, 0644);
        }
    }

    public function testTheRunningCoreVersionMustBeStable(): void
    {
        try {
            $this->validator('1.4');
        } catch (ManifestException $exception) {
            self::assertSame(sprintf(ManifestException::RUNNING_CORE, '1.4'), $exception->getMessage());
            self::assertSame(ManifestException::CODE_MALFORMED, $exception->errorCode());

            return;
        }

        self::fail('An unstable running Core version should have been refused.');
    }

    public function testTheDocumentListsTheFieldsAndRefusals(): void
    {
        $document = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/module-manifest.md');
        $fields = $this->section($document, 'Fields');
        $refusals = $this->section($document, 'Refusals');

        preg_match_all('/^\| `([^`]+)` \| (yes|no) \|/m', $fields, $fieldRows, PREG_SET_ORDER);
        $required = [];
        $optional = [];

        foreach ($fieldRows as $row) {
            if ($row[2] === 'yes') {
                $required[] = $row[1];
                continue;
            }

            $optional[] = $row[1];
        }

        // The table is what a module author reads, so it says of every field whether it
        // must be declared, and both lists are the ones the validator enforces.
        self::assertSame(ModuleManifest::FIELDS, $required);
        self::assertSame(ModuleManifest::OPTIONAL_FIELDS, $optional);

        preg_match_all('/^\| `([^`]+)` \| `([^`]+)` \| `([^`]+)` \|/m', $refusals, $refusalRows, PREG_SET_ORDER);
        $parsed = [];

        foreach ($refusalRows as $row) {
            $parsed[$row[1]] = [$row[2], $row[3]];
        }

        self::assertSame(ManifestException::REFUSALS, $parsed);
        self::assertStringContainsString('`CoreVersion::fromPluginHeader()`', $document);
        self::assertStringContainsString('`jooservices-core.php`', $document);
        self::assertStringContainsString('`CoreTables::all()`', $document);
        self::assertStringContainsString('`CapabilityRegistry::resolve()`', $document);
        self::assertStringContainsString('`CoreMigrations::OWNER`', $document);
    }

    /**
     * @param list<string> $capabilities
     * @param list<string> $tables
     */
    private function accept(
        CapabilityRegistry $registry,
        string $coreVersion,
        string $key,
        array $capabilities,
        array $tables,
    ): ClaimLedger {
        $payload = $this->payload();
        $payload['key'] = $key;
        $payload['capabilities'] = $capabilities;
        $payload['owns']['tables'] = $tables;
        $manifest = $this->validator($coreVersion, $registry)->boot($this->write($payload, $key . '.json'));

        return ClaimLedger::core()->withModule($manifest);
    }

    public function testAC1AModuleDeclaresAMetaKeyWithItsObjectTypeCardinalityAndSchema(): void
    {
        $payload = $this->payload();
        $payload['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 'integer', 'minimum' => 0],
        ]];

        $manifest = $this->validator('1.4.0')->boot($this->write($payload));

        self::assertCount(1, $manifest->meta);
        self::assertSame('invoice_total', $manifest->meta[0]->key);
        self::assertSame('post', $manifest->meta[0]->objectType);
        self::assertTrue($manifest->meta[0]->single);
        self::assertSame('integer', $manifest->meta[0]->schema->type ?? null);
    }

    public function testASchemaTheValidatorCannotUseIsRefusedAtTheManifest(): void
    {
        // "type": 7 is an object, so the shape check passes it, and the schema library
        // refuses the keyword only when it first judges a value. Without this the
        // module is active and every write of that key answers with a fault.
        $payload = $this->payload();
        $payload['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 7],
        ]];

        $refusal = $this->refusal(
            $this->validator('1.4.0', null, null, $this->values()),
            $this->write($payload),
        );

        self::assertSame(ManifestException::CODE_MALFORMED, $refusal->errorCode());
        self::assertStringContainsString('owns.meta.schema', $refusal->getMessage());
        self::assertStringContainsString('type', $refusal->getMessage());
    }

    public function testASchemaTheValidatorCanUseIsAccepted(): void
    {
        $payload = $this->payload();
        $payload['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 'integer', 'minimum' => 0],
        ]];

        $manifest = $this->validator('1.4.0', null, null, $this->values())->boot($this->write($payload));

        self::assertSame('invoice_total', $manifest->meta[0]->key);
    }

    public function testWithNoValidatorTheShapeOfTheSchemaIsAllThatIsJudged(): void
    {
        // A caller that holds no engine keeps what it had before: the declaration is
        // an object, and nothing more is claimed about it.
        $payload = $this->payload();
        $payload['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 7],
        ]];

        $manifest = $this->validator('1.4.0')->boot($this->write($payload));

        self::assertSame(7, $manifest->meta[0]->schema->type ?? null);
    }

    public function testAManifestThatDeclaresNoMetaIsStillValid(): void
    {
        self::assertSame([], $this->validator('1.4.0')->boot($this->write($this->payload()))->meta);
    }

    public function testAC4TwoModulesDeclaringOneKeyForOneObjectTypeIsRefusedWithBothOwners(): void
    {
        $first = $this->payload();
        $first['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 'integer'],
        ]];
        $declared = $this->validator('1.4.0')->boot($this->write($first, 'first.json'));

        $second = $this->payload();
        $second['key'] = 'invoicing';
        $second['owns']['meta'] = [[
            'key' => 'invoice_total',
            'object_type' => 'post',
            'single' => false,
            'schema' => ['type' => 'string'],
        ]];

        $refusal = $this->refusal(
            $this->validator('1.4.0', null, ClaimLedger::core()->withModule($declared)),
            $this->write($second, 'second.json'),
        );

        self::assertSame(ManifestException::CODE_META_COLLISION, $refusal->errorCode());
        self::assertSame(
            sprintf(ManifestException::META_COLLISION, 'invoice_total', 'post', 'billing', 'invoicing'),
            $refusal->getMessage(),
        );
    }

    public function testTheSameKeyForAnotherObjectTypeIsNotACollision(): void
    {
        // post/colour and term/colour are two keys: WordPress stores them in different
        // tables and a caller names the object type on every call.
        $first = $this->payload();
        $first['owns']['meta'] = [[
            'key' => 'colour',
            'object_type' => 'post',
            'single' => true,
            'schema' => ['type' => 'string'],
        ]];
        $declared = $this->validator('1.4.0')->boot($this->write($first, 'post-colour.json'));

        $second = $this->payload();
        $second['key'] = 'tagging';
        $second['owns']['meta'] = [[
            'key' => 'colour',
            'object_type' => 'term',
            'single' => true,
            'schema' => ['type' => 'string'],
        ]];

        $manifest = $this->validator('1.4.0', null, ClaimLedger::core()->withModule($declared))
            ->boot($this->write($second, 'term-colour.json'));

        self::assertSame('term', $manifest->meta[0]->objectType);
    }

    public function testAMetaDeclarationThatIsMalformedIsRefusedAsTheFieldItIs(): void
    {
        $cases = [
            'not a list' => 'ok',
            'not an object' => ['invoice_total'],
            'no key' => [['object_type' => 'post', 'single' => true, 'schema' => ['type' => 'integer']]],
            'no object type' => [['key' => 'a_key', 'single' => true, 'schema' => ['type' => 'integer']]],
            'no single' => [['key' => 'a_key', 'object_type' => 'post', 'schema' => ['type' => 'integer']]],
            'no schema' => [['key' => 'a_key', 'object_type' => 'post', 'single' => true]],
            'object type unknown' => [[
                'key' => 'a_key',
                'object_type' => 'widget',
                'single' => true,
                'schema' => ['type' => 'integer'],
            ]],
            'single not a boolean' => [[
                'key' => 'a_key',
                'object_type' => 'post',
                'single' => 'yes',
                'schema' => ['type' => 'integer'],
            ]],
            'schema not an object' => [[
                'key' => 'a_key',
                'object_type' => 'post',
                'single' => true,
                'schema' => 'integer',
            ]],
            'unknown member' => [[
                'key' => 'a_key',
                'object_type' => 'post',
                'single' => true,
                'schema' => ['type' => 'integer'],
                'extra' => 1,
            ]],
            'key empty' => [[
                'key' => '',
                'object_type' => 'post',
                'single' => true,
                'schema' => ['type' => 'integer'],
            ]],
            'key not a string' => [[
                'key' => 7,
                'object_type' => 'post',
                'single' => true,
                'schema' => ['type' => 'integer'],
            ]],
            'object type empty' => [[
                'key' => 'a_key',
                'object_type' => '',
                'single' => true,
                'schema' => ['type' => 'integer'],
            ]],
            'object type not a string' => [[
                'key' => 'a_key',
                'object_type' => 7,
                'single' => true,
                'schema' => ['type' => 'integer'],
            ]],
        ];

        foreach ($cases as $case => $meta) {
            $payload = $this->payload();
            $payload['owns']['meta'] = $meta;

            $refusal = $this->refusal($this->validator('1.4.0'), $this->write($payload, md5($case) . '.json'));

            self::assertSame(ManifestException::CODE_MALFORMED, $refusal->errorCode(), $case);
        }
    }

    public function testOneManifestDeclaringAKeyTwiceForOneObjectTypeIsMalformed(): void
    {
        $payload = $this->payload();
        $payload['owns']['meta'] = [
            ['key' => 'colour', 'object_type' => 'post', 'single' => true, 'schema' => ['type' => 'string']],
            ['key' => 'colour', 'object_type' => 'post', 'single' => false, 'schema' => ['type' => 'integer']],
        ];

        $refusal = $this->refusal($this->validator('1.4.0'), $this->write($payload));

        self::assertSame(ManifestException::CODE_MALFORMED, $refusal->errorCode());
    }

    private function validator(
        string $coreVersion,
        ?CapabilityRegistry $registry = null,
        ?ClaimLedger $claims = null,
        ?SchemaValidator $values = null,
    ): ManifestValidator {
        return new ManifestValidator(
            $registry ?? new CapabilityRegistry(),
            $coreVersion,
            $claims ?? ClaimLedger::core(),
            $values,
        );
    }

    public function testAC1AModuleDeclaresAnIntervalWithItsNameLengthAndDisplay(): void
    {
        $payload = $this->payload();
        $payload['owns']['schedules'] = [
            ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
        ];

        $manifest = $this->validator('1.4.0')->boot($this->write($payload));

        self::assertCount(1, $manifest->schedules);
        self::assertSame('every_five_minutes', $manifest->schedules[0]->name);
        self::assertSame(300, $manifest->schedules[0]->interval);
        self::assertSame('Every five minutes', $manifest->schedules[0]->display);
    }

    public function testAManifestThatDeclaresNoScheduleIsStillValid(): void
    {
        // Every manifest written before intervals existed says nothing about them.
        $manifest = $this->validator('1.4.0')->boot($this->write($this->payload()));

        self::assertSame([], $manifest->schedules);
    }

    public function testAC3TwoModulesDeclaringOneNameWithDifferentLengthsIsRefusedWithBothOwners(): void
    {
        $first = $this->payload();
        $first['owns']['schedules'] = [
            ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
        ];
        $declared = $this->validator('1.4.0')->boot($this->write($first, 'first.json'));

        $second = $this->payload();
        $second['key'] = 'invoicing';
        $second['owns']['schedules'] = [
            ['name' => 'every_five_minutes', 'interval' => 900, 'display' => 'Every fifteen minutes'],
        ];
        $claims = ClaimLedger::core()->withModule($declared);

        $refusal = $this->refusal(
            $this->validator('1.4.0', null, $claims),
            $this->write($second, 'second.json'),
        );

        self::assertSame(ManifestException::CODE_SCHEDULE_COLLISION, $refusal->errorCode());
        self::assertSame(
            sprintf(ManifestException::SCHEDULE_COLLISION, 'every_five_minutes', 'billing', 'invoicing'),
            $refusal->getMessage(),
        );
    }

    public function testAC4AnIntervalBelowTheFloorIsRefusedWithTheFloorNamed(): void
    {
        $payload = $this->payload();
        $payload['owns']['schedules'] = [
            ['name' => 'every_thirty_seconds', 'interval' => 30, 'display' => 'Every thirty seconds'],
        ];

        $refusal = $this->refusal($this->validator('1.4.0'), $this->write($payload));

        self::assertSame(ManifestException::CODE_MALFORMED, $refusal->errorCode());
        self::assertStringContainsString('the floor is 60', $refusal->getMessage());
    }

    public function testAScheduleEntryThatIsMalformedIsRefusedAsTheFieldItIs(): void
    {
        $cases = [
            'not a list' => 'ok',
            'not an object' => ['every_five_minutes'],
            'unknown member' => [['name' => 'a_schedule', 'interval' => 300, 'display' => 'A', 'extra' => 1]],
            'no name' => [['interval' => 300, 'display' => 'A']],
            'no interval' => [['name' => 'a_schedule', 'display' => 'A']],
            'interval not a number' => [['name' => 'a_schedule', 'interval' => '300', 'display' => 'A']],
            'no display' => [['name' => 'a_schedule', 'interval' => 300]],
            'name not a schedule name' => [['name' => 'A Schedule', 'interval' => 300, 'display' => 'A']],
        ];

        foreach ($cases as $case => $schedules) {
            $payload = $this->payload();
            $payload['owns']['schedules'] = $schedules;

            $refusal = $this->refusal($this->validator('1.4.0'), $this->write($payload, md5($case) . '.json'));

            self::assertSame(ManifestException::CODE_MALFORMED, $refusal->errorCode(), $case);
        }
    }

    public function testOneManifestListingAScheduleNameTwiceIsMalformed(): void
    {
        $payload = $this->payload();
        $payload['owns']['schedules'] = [
            ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Every five minutes'],
            ['name' => 'every_five_minutes', 'interval' => 300, 'display' => 'Again'],
        ];

        $refusal = $this->refusal($this->validator('1.4.0'), $this->write($payload));

        self::assertSame(
            sprintf(ManifestException::FIELD_DUPLICATE, 'owns.schedules', 'every_five_minutes'),
            $refusal->getMessage(),
        );
    }

    /**
     * The engine Core's own container holds, so a declared schema is judged by the
     * same library that will judge the values written against it.
     */
    private function values(): SchemaValidator
    {
        $loader = new SchemaLoader('https://joos.test/schemas/', dirname(__DIR__, 3) . '/schemas');

        return new SchemaValidator($loader);
    }

    private function refusal(ManifestValidator $validator, string $file): ManifestException
    {
        try {
            $validator->boot($file);
        } catch (ManifestException $exception) {
            return $exception;
        }

        self::fail('The manifest should have been refused: ' . $file);
    }

    /**
     * @return array{
     *     key: string,
     *     version: string,
     *     core: string,
     *     requires: array{php: string, modules: list<string>},
     *     owns: array{tables: list<string>},
     *     capabilities: list<string>
     * }
     */
    private function payload(): array
    {
        return [
            'key' => 'billing',
            'version' => '1.0.0',
            'core' => '*',
            'requires' => ['php' => '^8.3', 'modules' => []],
            'owns' => ['tables' => []],
            'capabilities' => [],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function write(array $payload, string $name = 'joos-module.json'): string
    {
        return $this->writeRaw((string) json_encode($payload, JSON_THROW_ON_ERROR), $name);
    }

    private function writeRaw(string $json, string $name): string
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $json);

        return $path;
    }

    private function without(string $field): string
    {
        $payload = $this->loose();

        if ($field === 'requires.php') {
            $payload['requires'] = ['modules' => []];
        } elseif ($field === 'requires.modules') {
            $payload['requires'] = ['php' => '^8.3'];
        } elseif ($field === 'owns.tables') {
            $payload['owns'] = new stdClass();
        } else {
            unset($payload[$field]);
        }

        return $this->write($payload, str_replace('.', '-', $field) . '.json');
    }

    /** @return array<string, mixed> */
    private function replace(string $field, mixed $value): array
    {
        $payload = $this->loose();
        $payload[$field] = $value;

        return $payload;
    }

    /** @return array<string, mixed> */
    private function replaceNested(string $object, string $field, mixed $value): array
    {
        $payload = $this->loose();
        $nested = $payload[$object];

        if (!is_array($nested)) {
            self::fail($object . ' is not an object in the sample manifest.');
        }

        $nested[$field] = $value;
        $payload[$object] = $nested;

        return $payload;
    }

    /** @return array<string, mixed> */
    private function loose(): array
    {
        $loose = [];

        foreach ($this->payload() as $field => $value) {
            $loose[$field] = $value;
        }

        return $loose;
    }

    private function section(string $document, string $heading): string
    {
        $matched = preg_match(
            '/^## ' . preg_quote($heading, '/') . '\n(.*?)(?=^## |\z)/ms',
            $document,
            $matches,
        );
        self::assertSame(1, $matched, $heading);

        return $matches[1];
    }

    private function pluginFile(): string
    {
        return dirname(__DIR__, 3) . '/jooservices-core.php';
    }

    private function contract(string $key): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference('invoice/issue-input.json'),
            new SchemaReference('invoice/issue-output.json'),
            new PolicyRequirement('invoice.issue'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::OPTIONAL,
            IdempotencyRule::KEY_REQUIRED,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
    }
}
