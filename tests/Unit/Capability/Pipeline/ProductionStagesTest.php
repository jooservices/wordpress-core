<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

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
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\Pipeline\CapabilityExecution;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\RecordingAuditStage as ProductionRecordingAuditStage;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Capability\Pipeline\SchemaValidation;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use PHPUnit\Framework\TestCase;

final class ProductionStagesTest extends TestCase
{
    private const SCHEMAS = __DIR__ . '/../Schema/fixtures';

    public function testSchemaValidationRefusesEachViolationWithItsJsonPointer(): void
    {
        $loader = $this->loader();
        $context = new PipelineContext($this->contract(), ['name' => 'A', 'age' => -1], 'test-request-id');

        $response = (new SchemaValidation($loader, new SchemaValidator($loader)))->process($context);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame(['/name', '/age'], array_map(
            static fn (FieldError $error): string => $error->path(),
            $response->fieldErrors,
        ));
        self::assertCount(2, $response->fieldErrors);
    }

    public function testSchemaValidationPassesAnInputThatMatchesTheContract(): void
    {
        $loader = $this->loader();
        $context = new PipelineContext(
            $this->contract(),
            ['name' => 'Ada Lovelace', 'age' => 36, 'address' => ['street' => '1 Main', 'zip' => '12345']],
            'test-request-id',
        );

        self::assertNull((new SchemaValidation($loader, new SchemaValidator($loader)))->process($context));
    }

    public function testPagingMembersAreNotJudgedByTheCapabilitySchema(): void
    {
        // The cursor and the page size belong to the paging layer, which reads them
        // after validation. A schema that closes its object would otherwise refuse
        // every page but the first, and the caller would be told the input was invalid.
        $loader = $this->loader();
        $validation = new SchemaValidation($loader, new SchemaValidator($loader));
        $paged = $this->contract('closed-object.json', new Pagination(20, 100));
        $input = ['name' => 'Ada', 'cursor' => 'abc', 'pageSize' => '2'];
        $context = new PipelineContext($paged, $input, 'test-request-id');

        self::assertNull($validation->process($context));
        // Validation must not consume them: the paging layer still has to read both.
        self::assertSame($input, $context->input);

        $closed = $this->contract('closed-object.json');
        $withoutPaging = $validation->process(new PipelineContext($closed, $input, 'test-request-id'));
        self::assertInstanceOf(PipelineResponse::class, $withoutPaging);
        self::assertSame('joos.validation_failed', $withoutPaging->problemCode);

        $extra = $validation->process(new PipelineContext(
            $paged,
            ['name' => 'Ada', 'cursor' => 'abc', 'other' => 1],
            'test-request-id',
        ));
        self::assertInstanceOf(PipelineResponse::class, $extra);
        self::assertSame(['/other'], array_map(
            static fn (FieldError $error): string => $error->path(),
            $extra->fieldErrors,
        ));

        $notAnObject = $validation->process(new PipelineContext($paged, 'Ada', 'test-request-id'));
        self::assertInstanceOf(PipelineResponse::class, $notAnObject);
        self::assertSame('joos.validation_failed', $notAnObject->problemCode);

        $onlyPaging = $validation->process(new PipelineContext(
            $paged,
            ['cursor' => 'abc', 'pageSize' => 2, 'name' => 'Ada'],
            'test-request-id',
        ));
        self::assertNull($onlyPaging);
        self::assertNull($validation->process(new PipelineContext($paged, ['name' => 'Ada'], 'test-request-id')));
        // A page that carries nothing but the paging members is an empty object, not a
        // JSON array, which is what an empty PHP array would be judged as.
        self::assertNull($validation->process(new PipelineContext($paged, [], 'test-request-id')));
        self::assertNull($validation->process(new PipelineContext(
            $paged,
            ['cursor' => 'abc', 'pageSize' => 2],
            'test-request-id',
        )));

        // The same is true of a capability that takes nothing and does not page: a GET
        // with no query hands over an empty PHP array, and judging that as a JSON array
        // would refuse a call that carried exactly what the capability asks for.
        $takesNothing = $this->contract('closed-object.json');
        self::assertNull($validation->process(new PipelineContext($takesNothing, [], 'test-request-id')));
    }

    public function testExecutionResolvesTheHandlerAndReturnsOnlyAValidOutput(): void
    {
        $loader = $this->loader();
        $registry = $this->registry(['name' => 'Ada Lovelace', 'age' => 36]);
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36], 'test-request-id');

        $response = (new CapabilityExecution($registry, $loader, new SchemaValidator($loader)))->process($context);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame(['name' => 'Ada Lovelace', 'age' => 36], $response->body);
        self::assertNull($response->problemCode);
    }

    public function testExecutionRefusesAnOutputThatViolatesTheContract(): void
    {
        $loader = $this->loader();
        $registry = $this->registry(['name' => 'Ada Lovelace']);
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36], 'test-request-id');

        $response = (new CapabilityExecution($registry, $loader, new SchemaValidator($loader)))->process($context);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.internal', $response->problemCode);
        self::assertNull($response->body);
        self::assertSame([], $response->fieldErrors);
    }

    public function testRecordingAuditKeepsTheActorRequestIdAndDurationOfTheDispatch(): void
    {
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36], 'test-request-id');
        $response = PipelineResponse::refusal('joos.forbidden');
        $actors = new ResolvedActors();
        $actor = Actor::authenticated(7, Mechanism::COOKIE);
        $actors->remember($context, $actor);
        $audit = new ProductionRecordingAuditStage($actors);

        $audit->record($context, $response, 1234);

        $records = $audit->records();
        self::assertCount(1, $records);
        self::assertSame('test-request-id', $records[0]->requestId);
        self::assertSame('profile.lookup@v1', $records[0]->capability);
        self::assertSame($actor, $records[0]->actor);
        self::assertSame('joos.forbidden', $records[0]->refusal);
        self::assertSame(1234, $records[0]->microseconds);
    }

    public function testRecordingAuditRecordsNoActorWhenTheChainEndedBeforeAuthentication(): void
    {
        $context = new PipelineContext($this->contract(), [], 'test-request-id');
        $audit = new ProductionRecordingAuditStage(new ResolvedActors());

        $audit->record($context, PipelineResponse::refusal('joos.internal'), 7);

        self::assertNull($audit->records()[0]->actor);
    }

    private function loader(): SchemaLoader
    {
        return new SchemaLoader('https://joos.test/schemas/', self::SCHEMAS);
    }

    /** @param array<string, mixed> $result */
    private function registry(array $result): CapabilityRegistry
    {
        $registry = new CapabilityRegistry();
        $registry->register(
            $this->contract(),
            new RuntimeContainer([
                new ServiceDefinition(
                    StaticCapabilityHandler::class,
                    StaticCapabilityHandler::class,
                    [$result],
                ),
            ]),
        );

        return $registry;
    }

    private function contract(string $schema = 'root.json', ?Pagination $pagination = null): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('profile.lookup@v1'),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference($schema),
            new SchemaReference($schema),
            new PolicyRequirement('public'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
            pagination: $pagination,
        );
    }
}
