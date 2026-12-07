<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use Closure;
use JOOservices\Core\Adapter\WordPress\Abilities\AbilityDefinition;
use JOOservices\Core\Adapter\WordPress\Abilities\AbilityRegistrationException;
use JOOservices\Core\Adapter\WordPress\Abilities\CallerScopedAbility;
use JOOservices\Core\Adapter\WordPress\Abilities\WordPressAbilities;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Tests\Unit\Fixtures\AbilitiesProbe;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Each test runs in its own process: the stand-ins are global functions, and the test that
 * proves the Abilities API can be absent needs a process where they were never defined.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressAbilitiesTest extends TestCase
{
    private string $directory = '';

    private RecordingPolicyAuthority $authority;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../Fixtures/AbilitiesProbe.php';
        AbilitiesProbe::reset();
        $this->authority = new RecordingPolicyAuthority();
        $this->directory = sys_get_temp_dir() . '/joos-abilities-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        file_put_contents($this->directory . '/input.json', '{"type":"object"}');
        file_put_contents($this->directory . '/output.json', '{"type":"object"}');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testListeningHooksTheCategoryAndTheAbilitiesAndNothingIsRegisteredYet(): void
    {
        $this->defineWordPress();

        $listening = $this->adapter([AbilityContracts::make()])->listen();

        self::assertTrue($listening);
        self::assertSame(
            ['wp_abilities_api_categories_init', 'wp_abilities_api_init'],
            array_column(AbilitiesProbe::$actions, 0),
        );
        self::assertSame([], AbilitiesProbe::$abilities);
        self::assertSame([], AbilitiesProbe::$categories);
    }

    public function testWithoutTheAbilitiesApiListeningHooksNothingAndSaysSo(): void
    {
        $this->defineWordPress(withAbilities: false);

        self::assertFalse($this->adapter([AbilityContracts::make()])->listen());
        self::assertSame([], AbilitiesProbe::$actions);
    }

    public function testRegisteringTheCategoryTwiceLeavesTheFirstOneAlone(): void
    {
        // The kernel registers on every request and two plugins may each ship Core, so a
        // category that is already there must be left alone rather than refused.
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_categories_init';
        $adapter = $this->adapter([]);

        $adapter->registerCategory();
        $adapter->registerCategory();

        self::assertCount(1, AbilitiesProbe::$categories);
    }

    public function testTheCategoryIsRegisteredOnItsOwnHook(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_categories_init';

        $this->adapter([])->registerCategory();

        self::assertCount(1, AbilitiesProbe::$categories);
        self::assertSame('joos', AbilitiesProbe::$categories[0]['slug']);
        self::assertSame(
            ['label' => 'JOOservices Core', 'description' => 'Capabilities declared through JOOservices Core.'],
            AbilitiesProbe::$categories[0]['args'],
        );
    }

    public function testTheCategoryIsRefusedOutsideItsHook(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'init';

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('wp_abilities_api_categories_init');

        try {
            $this->adapter([])->registerCategory();
        } finally {
            self::assertSame([], AbilitiesProbe::$categories);
        }
    }

    public function testACategoryWordPressRefusesIsReportedNotSwallowed(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_categories_init';
        AbilitiesProbe::$categoryRefused = true;

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('category');

        $this->adapter([])->registerCategory();
    }

    public function testRegisteringOutsideTheAbilitiesHookIsRefusedAndRegistersNothing(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'init';

        try {
            $this->adapter([AbilityContracts::make()])->registerAbilities();
            self::fail('Registering outside wp_abilities_api_init must be refused.');
        } catch (AbilityRegistrationException $refusal) {
            self::assertStringContainsString('wp_abilities_api_init', $refusal->getMessage());
        }

        self::assertSame([], AbilitiesProbe::$abilities);
    }

    public function testRegisteringWithNoActionRunningIsRefusedToo(): void
    {
        $this->defineWordPress();

        $this->expectException(AbilityRegistrationException::class);

        $this->adapter([AbilityContracts::make()])->registerAbilities();
    }

    public function testRegisteringAnAbilityTwiceLeavesTheFirstOneAlone(): void
    {
        // Same reason as the category: the kernel registers on every request. What a
        // caller may see is decided per request by CallerScopedAbility, not by which
        // registration won.
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $adapter = $this->adapter([AbilityContracts::make('profile.get@v1')]);

        $adapter->registerAbilities();
        $adapter->registerAbilities();

        self::assertCount(1, AbilitiesProbe::$abilities);
    }

    public function testAnExistingHiddenAbilityDoesNotBlockTheFollowingRegistration(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $hidden = AbilityContracts::make('profile.internal@v1', showInRest: false);
        $new = AbilityContracts::make('profile.new@v1');
        wp_register_ability('joos/profile-internal-v1', ['meta' => ['show_in_rest' => false]]);

        $this->adapter([$hidden, $new])->registerAbilities();

        self::assertSame(
            ['joos/profile-internal-v1', 'joos/profile-new-v1'],
            array_column(AbilitiesProbe::$abilities, 'name'),
        );
        self::assertFalse(self::showsInRest(0));
    }

    public function testNoAbilitiesAreRegisteredWhenTheContractListIsEmpty(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';

        $this->adapter([])->registerAbilities();

        self::assertSame([], AbilitiesProbe::$abilities);
    }

    public function testAListContainingOnlyDisabledAbilitiesRegistersNothing(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';

        $this->adapter([
            AbilityContracts::make('profile.hidden@v1', enabled: false, showInRest: false),
        ])->registerAbilities();

        self::assertSame([], AbilitiesProbe::$abilities);
    }

    public function testARefusedAbilityAfterAnExistingOneNamesTheRefusedCapability(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $existing = AbilityContracts::make('profile.existing@v1');
        $refused = AbilityContracts::make('profile.refused@v1');
        wp_register_ability('joos/profile-existing-v1', ['meta' => ['show_in_rest' => true]]);
        AbilitiesProbe::$refused = ['joos/profile-refused-v1'];

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('profile.refused@v1');

        $this->adapter([$existing, $refused])->registerAbilities();
    }

    public function testMixedAbilityStatesAreHandledInOneRegistrationPass(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $existing = AbilityContracts::make('profile.internal@v1', showInRest: false);
        $disabled = AbilityContracts::make('profile.disabled@v1', enabled: false, showInRest: false);
        $new = AbilityContracts::make('profile.new@v1');
        $refused = AbilityContracts::make('profile.refused@v1');
        wp_register_ability('joos/profile-internal-v1', ['meta' => ['show_in_rest' => false]]);
        AbilitiesProbe::$refused = ['joos/profile-refused-v1'];

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('profile.refused@v1');

        try {
            $this->adapter([$existing, $disabled, $new, $refused])->registerAbilities();
        } finally {
            self::assertSame(
                ['joos/profile-internal-v1', 'joos/profile-new-v1'],
                array_column(AbilitiesProbe::$abilities, 'name'),
            );
            self::assertFalse(self::showsInRest(0));
        }
    }

    public function testAnExistingExposedAbilityDoesNotPreventAHiddenAbilityFromBeingRegistered(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $existing = AbilityContracts::make('profile.visible@v1');
        $internal = AbilityContracts::make('profile.internal@v1', showInRest: false);
        $new = AbilityContracts::make('profile.new@v1');
        wp_register_ability('joos/profile-visible-v1', ['meta' => ['show_in_rest' => true]]);

        $this->adapter([$existing, $internal, $new])->registerAbilities();

        self::assertSame(
            ['joos/profile-visible-v1', 'joos/profile-internal-v1', 'joos/profile-new-v1'],
            array_column(AbilitiesProbe::$abilities, 'name'),
        );
        self::assertFalse(self::showsInRest(1));
    }

    public function testARegisteredAbilityIsSkippedWhenItAppearsAfterANewAbilityInTheList(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $new = AbilityContracts::make('profile.new@v1');
        $existingHidden = AbilityContracts::make('profile.internal@v1', showInRest: false);
        $following = AbilityContracts::make('profile.following@v1');
        wp_register_ability('joos/profile-internal-v1', ['meta' => ['show_in_rest' => false]]);

        $this->adapter([$new, $existingHidden, $following])->registerAbilities();

        self::assertSame(
            ['joos/profile-internal-v1', 'joos/profile-new-v1', 'joos/profile-following-v1'],
            array_column(AbilitiesProbe::$abilities, 'name'),
        );
        self::assertFalse(self::showsInRest(0));
    }

    public function testOnlyCapabilitiesThatEnabledAbilitiesExposureAreRegistered(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';

        $this->adapter([
            AbilityContracts::make('profile.get@v1'),
            AbilityContracts::make('profile.hidden@v1', enabled: false, showInRest: false),
            AbilityContracts::make('profile.internal@v1', showInRest: false),
        ])->registerAbilities();

        self::assertSame(
            ['joos/profile-get-v1', 'joos/profile-internal-v1'],
            array_column(AbilitiesProbe::$abilities, 'name'),
        );
    }

    public function testEachAbilityCarriesCategoryClassSchemasAndTheShowInRestTheContractDeclares(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';

        $this->adapter([
            AbilityContracts::make('profile.get@v1'),
            AbilityContracts::make('profile.internal@v1', showInRest: false),
        ])->registerAbilities();

        [$shown, $kept] = array_column(AbilitiesProbe::$abilities, 'args');
        self::assertSame('joos', $shown['category']);
        self::assertSame(CallerScopedAbility::class, $shown['ability_class']);
        self::assertSame(['type' => 'object'], $shown['input_schema']);
        self::assertSame(['type' => 'object'], $shown['output_schema']);
        self::assertSame(
            [
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
                'show_in_rest' => true,
            ],
            $shown['meta'],
        );
        self::assertSame(
            [
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
                'show_in_rest' => false,
            ],
            $kept['meta'],
        );
    }

    public function testAnAbilityWordPressRefusesIsReportedWithItsCapabilityKey(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        AbilitiesProbe::$refused = ['joos/profile-get-v1'];

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('profile.get@v1');

        $this->adapter([AbilityContracts::make('profile.get@v1')])->registerAbilities();
    }

    public function testPermissionIsAskedOfThePolicyAuthorityForTheCurrentUser(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter([AbilityContracts::make('admin.only@v1', policy: 'manage_options')])->registerAbilities();
        $permission = $this->permissionCallback(0);

        AbilitiesProbe::$userId = 7;
        $subscriber = $permission();
        AbilitiesProbe::$userId = 1;
        $administrator = $permission();

        self::assertFalse($subscriber);
        self::assertTrue($administrator);
        self::assertSame(7, $this->authority->asked[0]['actor']->id);
        self::assertSame(1, $this->authority->asked[1]['actor']->id);
        self::assertSame('manage_options', $this->authority->asked[0]['policy']);
    }

    public function testThePermissionIsEvaluatedAtCallTimeNotAtRegistration(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        AbilitiesProbe::$userId = 1;
        $this->adapter([AbilityContracts::make('admin.only@v1', policy: 'manage_options')])->registerAbilities();
        $permission = $this->permissionCallback(0);

        AbilitiesProbe::$userId = 7;

        self::assertFalse($permission());
    }

    public function testNobodyIsTheAnonymousActor(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter([AbilityContracts::make('admin.only@v1', policy: 'manage_options')])->registerAbilities();

        AbilitiesProbe::$userId = 0;

        self::assertFalse($this->permissionCallback(0)());
        self::assertTrue($this->authority->asked[0]['actor']->isAnonymous());
    }

    public function testAnApplicationPasswordRequestIsRecordedAsSuch(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter([AbilityContracts::make('admin.only@v1', policy: 'manage_options')])->registerAbilities();
        $permission = $this->permissionCallback(0);

        AbilitiesProbe::$userId = 3;
        AbilitiesProbe::$applicationPassword = 'uuid-1';
        $permission();
        AbilitiesProbe::$applicationPassword = null;
        $permission();

        self::assertSame(Mechanism::APPLICATION_PASSWORD, $this->authority->asked[0]['actor']->mechanism);
        self::assertSame(Mechanism::COOKIE, $this->authority->asked[1]['actor']->mechanism);
    }

    public function testAPublicCapabilityNeedsNoPolicyForAnyCaller(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter([AbilityContracts::make('open.thing@v1', policy: 'public')])->registerAbilities();

        AbilitiesProbe::$userId = 0;

        self::assertTrue($this->permissionCallback(0)());
        self::assertSame([], $this->authority->asked);
    }

    public function testASuccessfulCapabilityReturnsItsBody(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter(
            [AbilityContracts::make()],
            PipelineResponse::success(['name' => 'Ada']),
        )->registerAbilities();

        self::assertSame(['name' => 'Ada'], $this->executeCallback(0)(['id' => 1]));
    }

    public function testARefusedCapabilityBecomesAWordPressErrorWithTheCatalogueStatus(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter(
            [AbilityContracts::make()],
            PipelineResponse::refusal('joos.forbidden'),
        )->registerAbilities();

        $error = $this->executeCallback(0)(null);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame('joos.forbidden', $error->get_error_code());
        self::assertSame('Permission denied', $error->get_error_message());
        self::assertSame(
            [
                'status' => 403,
                'detail' => 'The caller is not permitted to perform this action.',
                'errors' => [],
            ],
            $error->get_error_data(),
        );
    }

    public function testAValidationRefusalCarriesOneEntryPerFieldError(): void
    {
        $this->defineWordPress();
        AbilitiesProbe::$currentAction = 'wp_abilities_api_init';
        $this->adapter(
            [AbilityContracts::make()],
            PipelineResponse::refusal('joos.validation_failed', [new FieldError('/name', 'type', 'Must be a string.')]),
        )->registerAbilities();

        $error = $this->executeCallback(0)(['name' => 1]);

        self::assertInstanceOf(\WP_Error::class, $error);
        self::assertSame(
            [
                'status' => 422,
                'detail' => 'The request did not pass validation. See the errors member for each field.',
                'errors' => [['path' => '/name', 'code' => 'type', 'message' => 'Must be a string.']],
            ],
            $error->get_error_data(),
        );
    }

    /**
     * Reads the meta flag the way a reader of the registry must: the recorded arguments are
     * whatever the caller passed, so nothing guarantees the shape until it is checked.
     */
    private static function showsInRest(int $index): mixed
    {
        $meta = AbilitiesProbe::$abilities[$index]['args']['meta'] ?? null;

        return is_array($meta) ? ($meta['show_in_rest'] ?? null) : null;
    }

    private function defineWordPress(bool $withAbilities = true): void
    {
        require_once __DIR__ . '/../../../Fixtures/wordpress-hooks.php';

        if ($withAbilities) {
            require_once __DIR__ . '/../../../Fixtures/wordpress-abilities.php';
        }
    }

    /**
     * @param list<CapabilityContract> $contracts
     */
    private function adapter(array $contracts, ?PipelineResponse $answer = null): WordPressAbilities
    {
        return new WordPressAbilities(
            static fn (): array => $contracts,
            new AbilityDefinition(new SchemaLoader('https://schemas.example.test/core/', $this->directory)),
            $this->authority,
            $this->dispatcher($answer ?? PipelineResponse::success([])),
        );
    }

    private function dispatcher(PipelineResponse $answer): CapabilityDispatcher
    {
        $pass = new class implements AuthenticationStage, ValidationStage, PolicyStage {
            public function process(PipelineContext $context): ?PipelineResponse
            {
                return null;
            }
        };
        $execution = new class ($answer) implements ExecutionStage {
            public function __construct(private readonly PipelineResponse $answer)
            {
            }

            public function process(PipelineContext $context): PipelineResponse
            {
                return $this->answer;
            }
        };
        $audit = new class implements AuditStage {
            public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
            {
            }
        };
        $registry = new CapabilityRegistry();
        $handlers = new class implements \Psr\Container\ContainerInterface {
            public function get(string $id): mixed
            {
                return new class implements \JOOservices\Core\Capability\Contract\CapabilityHandler {
                    public function handle(mixed $input): mixed
                    {
                        return $input;
                    }
                };
            }

            public function has(string $id): bool
            {
                return true;
            }
        };

        $contracts = [
            AbilityContracts::make(),
            AbilityContracts::make('admin.only@v1', policy: 'manage_options'),
            AbilityContracts::make('open.thing@v1', policy: 'public'),
            AbilityContracts::make('profile.hidden@v1', enabled: false, showInRest: false),
            AbilityContracts::make('profile.internal@v1', showInRest: false),
        ];

        foreach ($contracts as $contract) {
            $registry->register($contract, $handlers);
        }

        return new CapabilityDispatcher($registry, $pass, $pass, $pass, $execution, $audit);
    }

    private function permissionCallback(int $index): Closure
    {
        $callback = AbilitiesProbe::$abilities[$index]['args']['permission_callback'];
        self::assertInstanceOf(Closure::class, $callback);

        return $callback;
    }

    private function executeCallback(int $index): Closure
    {
        $callback = AbilitiesProbe::$abilities[$index]['args']['execute_callback'];
        self::assertInstanceOf(Closure::class, $callback);

        return $callback;
    }
}
