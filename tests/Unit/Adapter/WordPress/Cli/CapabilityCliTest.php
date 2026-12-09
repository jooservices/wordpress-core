<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli;

use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar;
use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCommand;
use JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityInvocation;
use JOOservices\Core\Adapter\WordPress\Cli\Capability\InputFlagMap;
use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Pipeline\ActorAuthentication;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\CapabilityExecution;
use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
use JOOservices\Core\Capability\Pipeline\PolicyEnforcement;
use JOOservices\Core\Capability\Pipeline\RecordingAuditStage;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use JOOservices\Core\Capability\RateLimit\RateLimitedExecution;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\Exception\SchemaNotFoundException;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Container\NotFoundException;
use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\FakeActorResolver;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\FakeAuthority;
use JOOservices\Core\Tests\Unit\Capability\RateLimit\CountingRateLimitCounter;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

final class CapabilityCliTest extends TestCase
{
    private const SYNOPSIS = '--name=<name> --age=<age> [--nickname=<nickname>] [--ratio=<ratio>]'
        . ' [--active=<active>] [--note=<note>] [--address=<address>] [--tags=<tags>]'
        . ' [--meta=<meta>] [--anything=<anything>] [--field=<field>] [--blocked=<blocked>]'
        . ' [--format=<format>]';

    private string $directory = '';

    private SchemaLoader $loader;

    private CapabilityDispatcher $dispatcher;

    private CapabilityCommand $echoCommand;

    private CapabilityCommand $renderCommand;

    private CapabilityCommand $badCommand;

    private CapabilityCommand $privateCommand;

    private RecordingHandler $echoHandler;

    private RecordingHandler $presetHandler;

    private RecordingHandler $badHandler;

    private RecordingHandler $privateHandler;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-cli-' . bin2hex(random_bytes(4));

        if (!mkdir($this->directory) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create a schema directory.');
        }

        $this->writeSchemas();
        $this->loader = new SchemaLoader('https://joos.test/cli/', $this->directory);
        $this->echoHandler = new RecordingHandler();
        $this->presetHandler = new RecordingHandler();
        $this->presetHandler->echo = false;
        $this->badHandler = new RecordingHandler();
        $this->badHandler->echo = false;
        $this->badHandler->body = ['unexpected' => true];
        $this->privateHandler = new RecordingHandler();
        $handlers = $this->handlers();
        $registry = new CapabilityRegistry();
        $registry->register($this->contract('profile.echo@v1', 'rich.json', 'true.json', 'echo', true), $handlers);
        $registry->register($this->contract('profile.render@v1', 'true.json', 'true.json', 'preset', true), $handlers);
        $registry->register($this->contract('profile.bad@v1', 'true.json', 'strict.json', 'bad', true), $handlers);
        $registry->register(
            $this->contract('profile.private@v1', 'true.json', 'true.json', 'private', true, 'settings.read'),
            $handlers,
        );
        $actors = new ResolvedActors();
        $authority = new FakeAuthority([]);
        $validator = new SchemaValidator($this->loader);
        $this->dispatcher = new CapabilityDispatcher(
            $registry,
            new ActorAuthentication(new FakeActorResolver(Actor::anonymous()), $actors, new CallerUnderWay()),
            new SchemaValidation($this->loader, $validator),
            new PolicyEnforcement($actors, $authority),
            new FieldPolicyExecution(
                new CapabilityExecution($registry, $this->loader, $validator),
                $actors,
                $authority,
            ),
            new RecordingAuditStage($actors),
        );
        $this->echoCommand = new CapabilityCommand(
            CapabilityKey::fromString('profile.echo@v1'),
            $this->dispatcher,
            InputFlagMap::fromSchema($this->loader->load('rich.json')),
        );
        $this->renderCommand = new CapabilityCommand(
            CapabilityKey::fromString('profile.render@v1'),
            $this->dispatcher,
            InputFlagMap::fromSchema($this->loader->load('true.json')),
        );
        $this->badCommand = new CapabilityCommand(
            CapabilityKey::fromString('profile.bad@v1'),
            $this->dispatcher,
            InputFlagMap::fromSchema($this->loader->load('true.json')),
        );
        $this->privateCommand = new CapabilityCommand(
            CapabilityKey::fromString('profile.private@v1'),
            $this->dispatcher,
            InputFlagMap::fromSchema($this->loader->load('true.json')),
        );
        CapabilityCliProbe::reset();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        CapabilityCliProbe::reset();
        parent::tearDown();
    }

    public function testSynopsisMarksRequiredPropertiesAndAppendsFormat(): void
    {
        $map = InputFlagMap::fromSchema($this->loader->load('rich.json'));

        self::assertSame(self::SYNOPSIS, $map->synopsis());
    }

    public function testASchemaWithoutPropertiesExposesOnlyTheFormatFlag(): void
    {
        self::assertSame(
            '[--format=<format>]',
            InputFlagMap::fromSchema($this->loader->load('true.json'))->synopsis(),
        );
        self::assertSame(
            '[--format=<format>]',
            InputFlagMap::fromSchema($this->loader->load('empty.json'))->synopsis(),
        );
    }

    public function testARequiredNameWithoutAPropertySchemaIsStillARequiredFlag(): void
    {
        $map = InputFlagMap::fromSchema($this->loader->load('extra.json'));

        self::assertSame('--name=<name> --extra=<extra> [--format=<format>]', $map->synopsis());
        self::assertSame(
            ['name' => 'Ada', 'extra' => ['id' => 1]],
            $map->payload(['name' => 'Ada', 'extra' => '{"id":1}']),
        );
    }

    public function testAnUnknownSchemaTypeIsParsedAsJson(): void
    {
        $map = InputFlagMap::fromSchema($this->loader->load('widget.json'));

        self::assertSame('[--widget=<widget>] [--format=<format>]', $map->synopsis());
        self::assertSame(['widget' => ['a' => 1]], $map->payload(['widget' => '{"a":1}']));
    }

    public function testAPropertyNamedFormatCannotBecomeAFlag(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('reserved');

        InputFlagMap::fromSchema($this->loader->load('format.json'));
    }

    public function testAPropertyNameThatCannotBeAFlagIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('city name');

        InputFlagMap::fromSchema($this->loader->load('bad-name.json'));
    }

    public function testLiteralsAreParsedIntoTheJsonTypeTheSchemaDeclares(): void
    {
        $parsed = $this->richMap()->payload([
            'name' => 'Ada',
            'age' => '36',
            'nickname' => 'A',
            'ratio' => '1.5',
            'active' => 'true',
            'note' => 'null',
            'address' => '{"city":"Hanoi","child":{}}',
            'tags' => '["a",true,null]',
            'meta' => '{"id":"a"}',
            'anything' => '"text"',
            'field' => '12',
        ]);

        self::assertSame('Ada', $parsed['name']);
        self::assertSame(36, $parsed['age']);
        self::assertSame('A', $parsed['nickname']);
        self::assertSame(1.5, $parsed['ratio']);
        self::assertTrue($parsed['active']);
        self::assertNull($parsed['note']);
        self::assertEquals(['city' => 'Hanoi', 'child' => new stdClass()], $parsed['address']);
        self::assertSame(['a', true, null], $parsed['tags']);
        self::assertSame(['id' => 'a'], $parsed['meta']);
        self::assertSame('text', $parsed['anything']);
        self::assertSame(12, $parsed['field']);
    }

    public function testMoreJsonLiteralsKeepTheirJsonTypes(): void
    {
        $map = $this->richMap();

        self::assertFalse($map->payload(['active' => 'false'])['active']);
        self::assertTrue($map->payload(['active' => true])['active']);
        self::assertFalse($map->payload(['active' => false])['active']);
        self::assertSame(2, $map->payload(['ratio' => '2'])['ratio']);
        self::assertSame(2, $map->payload(['ratio' => 2])['ratio']);
        self::assertSame(1.25, $map->payload(['ratio' => 1.25])['ratio']);
        self::assertSame(100.0, $map->payload(['ratio' => '1e2'])['ratio']);
        self::assertSame(-15.0, $map->payload(['ratio' => '-1.5e+1'])['ratio']);
        self::assertSame(-2, $map->payload(['age' => '-2'])['age']);
        self::assertSame(36, $map->payload(['age' => 36])['age']);
        self::assertSame([], $map->payload(['tags' => '[]'])['tags']);
        self::assertEquals(new stdClass(), $map->payload(['address' => '{}'])['address']);
        self::assertNull($map->payload(['note' => null])['note']);
        self::assertTrue($map->payload(['field' => 'true'])['field']);
        self::assertSame(1, $map->payload(['field' => '1'])['field']);
        self::assertNull($map->payload(['meta' => 'null'])['meta']);
    }

    public function testATokenThatIsNotTheDeclaredTypeIsLeftUntouched(): void
    {
        $map = $this->richMap();
        $huge = str_repeat('9', 400);

        self::assertSame('nope', $map->payload(['age' => 'nope'])['age']);
        self::assertSame('08', $map->payload(['age' => '08'])['age']);
        self::assertSame($huge, $map->payload(['age' => $huge])['age']);
        self::assertSame(36.0, $map->payload(['age' => 36.0])['age']);
        self::assertSame(['x'], $map->payload(['age' => ['x']])['age']);
        self::assertSame('nope', $map->payload(['ratio' => 'nope'])['ratio']);
        self::assertSame(['x'], $map->payload(['ratio' => ['x']])['ratio']);
        $overflow = $map->payload(['ratio' => $huge])['ratio'];

        if (!is_float($overflow)) {
            throw new \RuntimeException('An overflowing number token is a float.');
        }

        self::assertTrue(is_infinite($overflow));
        self::assertSame('yes', $map->payload(['active' => 'yes'])['active']);
        self::assertSame('nope', $map->payload(['note' => 'nope'])['note']);
        self::assertSame(12, $map->payload(['name' => 12])['name']);
        self::assertSame('Hanoi', $map->payload(['address' => 'Hanoi'])['address']);
        self::assertSame(['city' => 'Hanoi'], $map->payload(['address' => ['city' => 'Hanoi']])['address']);
        self::assertSame('not-json', $map->payload(['tags' => 'not-json'])['tags']);
        self::assertSame('hi', $map->payload(['field' => 'hi'])['field']);
    }

    public function testNestedJsonKeepsAnEmptyObjectDistinctFromAnEmptyArray(): void
    {
        $parsed = $this->richMap()->payload([
            'address' => '{"items":[{"id":1}],"child":{}}',
        ]);

        self::assertEquals(['items' => [['id' => 1]], 'child' => new stdClass()], $parsed['address']);
    }

    public function testFlagsThatWereNotPassedAreOmitted(): void
    {
        self::assertSame(['name' => 'Ada'], $this->richMap()->payload(['name' => 'Ada']));
    }

    public function testAnUndeclaredFlagIsKeptSoValidationCanRefuseIt(): void
    {
        self::assertSame(
            ['name' => 'Ada', 'spare' => '1'],
            $this->richMap()->payload(['name' => 'Ada', 'spare' => '1']),
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAMissingSchemaIsRefusedBeforeACommandIsRegistered(): void
    {
        // The registration only reads schemas under WP-CLI, so the refusal is what an
        // operator running the command sees; a web request does not read them at all.
        $this->defineWpCli();
        $this->expectException(SchemaNotFoundException::class);

        CapabilityCliRegistrar::register(
            [$this->contract('profile.missing@v1', 'missing.json', 'true.json', 'echo', true)],
            $this->loader,
            $this->dispatcher,
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testAnIllegalFlagStopsRegistration(): void
    {
        $this->defineWpCli();
        $this->expectException(\InvalidArgumentException::class);

        CapabilityCliRegistrar::register(
            [$this->contract('profile.badname@v1', 'bad-name.json', 'true.json', 'echo', true)],
            $this->loader,
            $this->dispatcher,
        );
    }

    public function testTheCommandDispatchesTheParsedPayloadAndDefaultsToATable(): void
    {
        $result = $this->echoCommand->__invoke([], [
            'name' => 'Ada',
            'age' => '36',
            'ratio' => '1.5',
            'active' => 'false',
            'note' => 'null',
            'address' => '{"city":"Hanoi"}',
            'tags' => '["a","b"]',
            'meta' => '{"id":"a"}',
            'field' => '12',
        ]);
        $direct = $this->dispatcher->dispatch($this->echoCommand->key(), $result->body);

        self::assertSame(0, $result->exitCode);
        self::assertNull($result->problemCode);
        $body = $result->body;

        if (!is_array($body)) {
            throw new \RuntimeException('The command returned an object.');
        }

        self::assertSame(36, $body['age']);
        self::assertFalse($body['active']);
        self::assertNull($body['note']);
        self::assertSame(['city' => 'Hanoi'], $body['address']);
        self::assertSame(['a', 'b'], $body['tags']);
        self::assertSame(['id' => 'a'], $body['meta']);
        self::assertSame(12, $body['field']);
        self::assertArrayNotHasKey('format', $body);
        self::assertSame($result->body, $direct->body);
        self::assertSame(2, $this->echoHandler->calls);
        self::assertStringContainsString('Ada', $result->output);
        self::assertStringNotContainsString('"age"', $result->output);
        self::assertSame(
            $result->body,
            $this->echoCommand->__invoke(['ignored positional'], [
                'name' => 'Ada',
                'age' => '36',
                'ratio' => '1.5',
                'active' => 'false',
                'note' => 'null',
                'address' => '{"city":"Hanoi"}',
                'tags' => '["a","b"]',
                'meta' => '{"id":"a"}',
                'field' => '12',
            ])->body,
        );
    }

    public function testJsonFormatIsTheCapabilityBody(): void
    {
        $this->presetHandler->body = ['message' => 'Hello'];

        $result = $this->renderCommand->__invoke([], ['format' => 'json']);

        self::assertSame(0, $result->exitCode);
        self::assertSame("{\n    \"message\": \"Hello\"\n}", $result->output);
        self::assertSame(['message' => 'Hello'], $result->body);
    }

    public function testTableFormatRendersRowsAndLeavesEmptyResultsBlank(): void
    {
        $this->presetHandler->body = [
            [
                'name' => 'Ada',
                'ok' => false,
                'note' => null,
                'tags' => ['a'],
                'count' => 2,
                'ratio' => 1.5,
                'on' => true,
            ],
            ['name' => 'Grace'],
        ];

        self::assertSame(
            "name   ok     note  tags   count  ratio  on\n"
            . "Ada    false        [\"a\"]  2      1.5    true\n"
            . 'Grace',
            $this->renderCommand->__invoke([], [])->output,
        );

        $this->presetHandler->body = ['message' => 'Hello'];
        self::assertSame("message\nHello", $this->renderCommand->__invoke([], ['format' => 'table'])->output);

        $this->presetHandler->body = (object) ['message' => 'Hello'];
        self::assertSame("message\nHello", $this->renderCommand->__invoke([], [])->output);

        $this->presetHandler->body = 'hello';
        self::assertSame("value\nhello", $this->renderCommand->__invoke([], [])->output);

        $this->presetHandler->body = true;
        self::assertSame("value\ntrue", $this->renderCommand->__invoke([], [])->output);

        $this->presetHandler->body = [1, true];
        self::assertSame("value\n1\ntrue", $this->renderCommand->__invoke([], [])->output);

        $this->presetHandler->body = [[1]];
        self::assertSame("value\n[1]", $this->renderCommand->__invoke([], [])->output);

        $this->presetHandler->body = [];
        $empty = $this->renderCommand->__invoke([], []);
        self::assertSame('', $empty->output);
        self::assertSame(0, $empty->exitCode);

        $this->presetHandler->body = new stdClass();
        self::assertSame('', $this->renderCommand->__invoke([], ['format' => 'table'])->output);
        self::assertSame('{}', $this->renderCommand->__invoke([], ['format' => 'json'])->output);
    }

    public function testAnEmptyListIsJsonAndATablePrintsNothing(): void
    {
        $this->presetHandler->body = [];

        self::assertSame('[]', $this->renderCommand->__invoke([], ['format' => 'json'])->output);
        self::assertSame('', $this->renderCommand->__invoke([], ['format' => 'table'])->output);
    }

    public function testATypeMismatchIsRefusedByTheValidationStageWithTheCatalogueStatus(): void
    {
        $callsBefore = $this->echoHandler->calls;
        $result = $this->echoCommand->__invoke([], ['name' => 'Ada', 'age' => 'nope', 'format' => 'json']);
        $direct = $this->dispatcher->dispatch(
            $this->echoCommand->key(),
            ['name' => 'Ada', 'age' => 'nope'],
        );

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.echo@v1');
        self::assertSame('joos.validation_failed', $result->problemCode);
        self::assertSame(422, $result->exitCode);
        self::assertSame(Catalogue::entry('joos.validation_failed')['status'], $result->exitCode);
        self::assertSame($callsBefore, $this->echoHandler->calls);
        self::assertStringContainsString('joos.validation_failed', $result->output);
    }

    public function testAMissingRequiredFlagIsRefusedByValidationRatherThanByTheCommand(): void
    {
        $result = $this->echoCommand->__invoke([], ['age' => '36']);
        $direct = $this->dispatcher->dispatch($this->echoCommand->key(), ['age' => 36]);

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.echo@v1');
        self::assertSame('joos.validation_failed', $result->problemCode);
    }

    public function testANestedObjectThatIsNotJsonIsRefusedAtThatPointer(): void
    {
        $result = $this->echoCommand->__invoke([], [
            'name' => 'Ada',
            'age' => '36',
            'address' => 'Hanoi',
        ]);
        $direct = $this->dispatcher->dispatch(
            $this->echoCommand->key(),
            ['name' => 'Ada', 'age' => 36, 'address' => 'Hanoi'],
        );

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.echo@v1');
        $decoded = json_decode($result->output, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(['/address'], array_map(
            static function (mixed $error): string {
                if (!is_array($error) || !is_string($error['path'] ?? null)) {
                    return '';
                }

                return $error['path'];
            },
            is_array($decoded['errors'] ?? null) ? $decoded['errors'] : [],
        ));
    }

    public function testAnUndeclaredFlagFailsTheSameWayAsADirectDispatch(): void
    {
        $result = $this->echoCommand->__invoke([], ['name' => 'Ada', 'age' => '36', 'spare' => '1']);
        $direct = $this->dispatcher->dispatch(
            $this->echoCommand->key(),
            ['name' => 'Ada', 'age' => 36, 'spare' => '1'],
        );

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.echo@v1');
    }

    public function testAnUnauthenticatedCapabilityExitsWithTheCatalogueStatus(): void
    {
        $result = $this->privateCommand->__invoke([], []);
        $direct = $this->dispatcher->dispatch($this->privateCommand->key(), []);

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.private@v1');
        self::assertSame('joos.unauthenticated', $result->problemCode);
        self::assertSame(401, $result->exitCode);
        self::assertSame(0, $this->privateHandler->calls);
    }

    public function testAnInvalidHandlerResultExitsWithTheInternalStatus(): void
    {
        $result = $this->badCommand->__invoke([], []);
        $direct = $this->dispatcher->dispatch($this->badCommand->key(), []);

        $this->assertSameFailure($direct->problemCode, $direct->fieldErrors, $result, 'profile.bad@v1');
        self::assertSame('joos.internal', $result->problemCode);
        self::assertSame(500, $result->exitCode);
    }

    public function testAnUnknownFormatIsValidationFailedAndDoesNotDispatch(): void
    {
        $callsBefore = $this->echoHandler->calls;
        $result = $this->echoCommand->__invoke([], ['format' => 'csv', 'name' => 'Ada', 'age' => '36']);
        $expected = (new ProblemRenderer())->render(
            new ProblemException('joos.validation_failed', [
                new FieldError('/format', 'invalid', 'Use table or json.'),
            ]),
            'wp joos core profile.echo@v1',
        );

        self::assertSame('joos.validation_failed', $result->problemCode);
        self::assertSame($expected->status(), $result->exitCode);
        self::assertSame($expected->toJson(), $result->output);
        self::assertSame($callsBefore, $this->echoHandler->calls);
        self::assertSame(422, $result->exitCode);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCommandsAreRegisteredOnlyWhenWpCliIsPresent(): void
    {
        self::assertFalse(class_exists('WP_CLI', false));

        CapabilityCliRegistrar::register($this->exposedContracts(), $this->loader, $this->dispatcher);

        self::assertSame([], CapabilityCliProbe::$commands);
        self::assertSame([], CapabilityCliProbe::$lines);
        self::assertSame([], CapabilityCliProbe::$halts);
        // Nor is a schema read: a loader with no schema directory behind it would throw
        // if the registration tried to describe a command, and nothing throws.
        CapabilityCliRegistrar::register(
            $this->exposedContracts(),
            new SchemaLoader('https://schemas.jooservices.com/core/', __DIR__ . '/no-such-directory'),
            $this->dispatcher,
        );

        $withoutCli = $this->echoCommand->__invoke([], ['name' => 'Ada', 'age' => '1', 'format' => 'json']);

        self::assertSame(0, $withoutCli->exitCode);
        self::assertSame(['name' => 'Ada', 'age' => 1], $withoutCli->body);
        self::assertSame([], CapabilityCliProbe::$lines);

        $this->defineWpCli();
        CapabilityCliRegistrar::register($this->exposedContracts(), $this->loader, $this->dispatcher);
        $commands = $this->registeredCommands();

        self::assertSame(
            ['joos core profile.echo@v1', 'joos core profile.echo@v2'],
            array_keys($commands),
        );
        self::assertSame(self::SYNOPSIS, $this->synopsisOf('joos core profile.echo@v1'));
        self::assertSame(self::SYNOPSIS, $this->synopsisOf('joos core profile.echo@v2'));

        $success = $commands['joos core profile.echo@v1']([], ['name' => 'Ada', 'age' => '1', 'format' => 'json']);
        self::assertInstanceOf(CapabilityInvocation::class, $success);
        self::assertSame([$success->output], CapabilityCliProbe::$lines);
        self::assertSame([], CapabilityCliProbe::$halts);

        $this->presetHandler->body = [];
        $render = $this->registeredRenderCommand();
        $blank = $render([], []);
        self::assertInstanceOf(CapabilityInvocation::class, $blank);
        self::assertSame('', $blank->output);
        self::assertSame([$success->output], CapabilityCliProbe::$lines);

        $failure = $commands['joos core profile.echo@v1']([], ['name' => 'Ada', 'age' => 'nope']);
        self::assertInstanceOf(CapabilityInvocation::class, $failure);
        self::assertSame(
            [$success->output, $failure->output],
            CapabilityCliProbe::$lines,
        );
        self::assertSame([$failure->exitCode], CapabilityCliProbe::$halts);
        self::assertSame(Catalogue::entry('joos.validation_failed')['status'], $failure->exitCode);
    }

    /**
     * @param list<FieldError> $fieldErrors
     */
    private function assertSameFailure(
        ?string $problemCode,
        array $fieldErrors,
        CapabilityInvocation $result,
        string $key,
    ): void {
        self::assertNotNull($problemCode);
        $expected = (new ProblemRenderer())->render(
            new ProblemException($problemCode, $fieldErrors),
            'wp joos core ' . $key,
        );

        self::assertSame($problemCode, $result->problemCode);
        self::assertSame($expected->status(), $result->exitCode);
        self::assertSame($expected->toJson(), $result->output);
        self::assertSame(Catalogue::entry($problemCode)['status'], $result->exitCode);
    }

    private function richMap(): InputFlagMap
    {
        return InputFlagMap::fromSchema($this->loader->load('rich.json'));
    }

    /**
     * @return list<CapabilityContract>
     */
    private function exposedContracts(): array
    {
        return [
            $this->contract('profile.echo@v1', 'rich.json', 'true.json', 'echo', true),
            $this->contract('profile.hidden@v1', 'rich.json', 'true.json', 'echo', false),
            $this->contract('profile.echo@v2', 'rich.json', 'true.json', 'echo', true),
        ];
    }

    public function testAC2ARefusalCarriesTheRetryHintTheResponseHolds(): void
    {
        // The hint travels in the problem document, because WP-CLI has no headers to put
        // it in. A command that dropped it would leave an operator guessing how long the
        // window still has to run.
        $handlers = $this->handlers();
        $registry = new CapabilityRegistry();
        $registry->register(
            $this->contract(
                'profile.limited@v1',
                'true.json',
                'true.json',
                'echo',
                true,
                rateLimit: new RateLimit(1, 60),
            ),
            $handlers,
        );
        $actors = new ResolvedActors();
        $authority = new FakeAuthority([]);
        $validator = new SchemaValidator($this->loader);
        $caller = new CallerUnderWay();
        $command = new CapabilityCommand(
            CapabilityKey::fromString('profile.limited@v1'),
            new CapabilityDispatcher(
                $registry,
                new ActorAuthentication(new FakeActorResolver(Actor::anonymous()), $actors, $caller),
                new SchemaValidation($this->loader, $validator),
                new PolicyEnforcement($actors, $authority),
                new RateLimitedExecution(
                    new FieldPolicyExecution(
                        new CapabilityExecution($registry, $this->loader, $validator),
                        $actors,
                        $authority,
                    ),
                    new CountingRateLimitCounter(37),
                    $caller,
                ),
                new RecordingAuditStage($actors),
            ),
            InputFlagMap::fromSchema($this->loader->load('true.json')),
        );

        $command([], ['format' => 'json']);
        $refused = $command([], ['format' => 'json']);

        self::assertSame('joos.rate_limited', $refused->problemCode);
        self::assertSame(429, $refused->exitCode);

        $document = json_decode($refused->output, true);

        self::assertIsArray($document);
        self::assertSame(37, $document['retry_after'] ?? null);
    }

    private function contract(
        string $key,
        string $input,
        string $output,
        string $handler,
        bool $wpCli,
        string $policy = 'public',
        ?RateLimit $rateLimit = null,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference($handler),
            new SchemaReference($input),
            new SchemaReference($output),
            new PolicyRequirement($policy),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), $wpCli),
            rateLimit: $rateLimit,
        );
    }

    private function handlers(): ContainerInterface
    {
        return new class (
            $this->echoHandler,
            $this->presetHandler,
            $this->badHandler,
            $this->privateHandler,
        ) implements ContainerInterface {
            public function __construct(
                private readonly RecordingHandler $echo,
                private readonly RecordingHandler $preset,
                private readonly RecordingHandler $bad,
                private readonly RecordingHandler $privateHandler,
            ) {
            }

            public function get(string $id): mixed
            {
                return match ($id) {
                    'echo' => $this->echo,
                    'preset' => $this->preset,
                    'bad' => $this->bad,
                    'private' => $this->privateHandler,
                    default => throw NotFoundException::for($id),
                };
            }

            public function has(string $id): bool
            {
                return in_array($id, ['echo', 'preset', 'bad', 'private'], true);
            }
        };
    }

    /**
     * @return array<string, callable>
     */
    private function registeredCommands(): array
    {
        $commands = [];

        foreach (CapabilityCliProbe::$commands as $command) {
            $commands[$command['name']] = $command['command'];
        }

        return $commands;
    }

    private function synopsisOf(string $name): string
    {
        foreach (CapabilityCliProbe::$commands as $command) {
            if ($command['name'] === $name) {
                return $command['synopsis'];
            }
        }

        self::fail($name . ' was not registered.');
    }

    private function registeredRenderCommand(): callable
    {
        $render = new CapabilityCommand(
            CapabilityKey::fromString('profile.render@v1'),
            $this->dispatcher,
            InputFlagMap::fromSchema($this->loader->load('true.json')),
        );

        return $render;
    }

    private function defineWpCli(): void
    {
        if (class_exists('WP_CLI', false)) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'joos-wpcli-');

        if (!is_string($path)) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        $script = $path . '.php';

        if (!rename($path, $script)) {
            throw new RuntimeException('Could not name the temporary WP-CLI file.');
        }

        file_put_contents(
            $script,
            <<<'PHP'
            <?php

            declare(strict_types=1);

            class WP_CLI
            {
                /**
                 * @param array<mixed> $args
                 */
                public static function add_command(string $name, callable $callable, array $args = []): void
                {
                    $synopsis = $args['synopsis'] ?? '';

                    JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli\CapabilityCliProbe::addCommand(
                        $name,
                        $callable,
                        is_string($synopsis) ? $synopsis : '',
                    );
                }

                public static function line(string $message): void
                {
                    JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli\CapabilityCliProbe::line($message);
                }

                public static function halt(int $code): void
                {
                    JOOservices\Core\Tests\Unit\Adapter\WordPress\Cli\CapabilityCliProbe::halt($code);
                }
            }
            PHP,
        );

        try {
            require $script;
        } finally {
            unlink($script);
        }
    }

    private function writeSchemas(): void
    {
        $this->writeJson('rich.json', [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string'],
                'age' => ['type' => 'integer'],
                'nickname' => ['type' => 'string'],
                'ratio' => ['type' => 'number'],
                'active' => ['type' => 'boolean'],
                'note' => ['type' => 'null'],
                'address' => [
                    'type' => 'object',
                    'properties' => ['city' => ['type' => 'string']],
                    'required' => ['city'],
                ],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
                'meta' => ['$ref' => 'meta.json'],
                'anything' => true,
                'field' => ['type' => ['string', 'integer']],
                'blocked' => false,
            ],
            'required' => ['name', 'age'],
            'additionalProperties' => false,
        ]);
        $this->writeJson('meta.json', [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'string']],
            'required' => ['id'],
            'additionalProperties' => false,
        ]);
        $this->writeJson('extra.json', [
            'type' => 'object',
            'properties' => ['name' => ['type' => 'string']],
            'required' => ['name', 'extra'],
        ]);
        $this->writeJson('widget.json', [
            'type' => 'object',
            'properties' => ['widget' => ['type' => 'widget']],
        ]);
        $this->writeJson('format.json', [
            'type' => 'object',
            'properties' => ['format' => ['type' => 'string']],
        ]);
        $this->writeJson('bad-name.json', [
            'type' => 'object',
            'properties' => ['city name' => ['type' => 'string']],
        ]);
        $this->writeJson('empty.json', ['type' => 'object']);
        $this->writeJson('true.json', true);
        $this->writeJson('strict.json', [
            'type' => 'object',
            'properties' => ['message' => ['type' => 'string']],
            'required' => ['message'],
            'additionalProperties' => false,
        ]);
    }

    private function writeJson(string $file, mixed $document): void
    {
        $written = file_put_contents(
            $this->directory . '/' . $file,
            json_encode($document, JSON_THROW_ON_ERROR),
        );

        if ($written === false) {
            throw new RuntimeException('Could not write ' . $file);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);

        foreach ($entries === false ? [] : $entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . '/' . $entry;

            if (is_dir($path)) {
                $this->removeDirectory($path);
                continue;
            }

            unlink($path);
        }

        rmdir($directory);
    }
}
