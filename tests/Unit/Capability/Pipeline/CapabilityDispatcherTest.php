<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use InvalidArgumentException;
use RuntimeException;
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
use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\AuthenticationStage;
use JOOservices\Core\Capability\Pipeline\CapabilityDispatcher;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\Pipeline;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\PolicyStage;
use JOOservices\Core\Capability\Pipeline\ValidationStage;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Container\RuntimeContainer;
use JOOservices\Core\Container\ServiceDefinition;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\Fixtures\StaticCapabilityHandler;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Error\FieldError;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Throwable;

final class CapabilityDispatcherTest extends TestCase
{
    public function testDispatcherRunsTheDocumentedFixedOrderAndAuditsACompletedResponse(): void
    {
        $calls = new RecordingLog();
        $dispatcher = $this->dispatcher(
            $calls,
            ['execution' => PipelineResponse::success(['saved' => true])],
        );

        $response = $dispatcher->dispatch(CapabilityKey::fromString('settings.save@v1'), ['enabled' => true]);

        self::assertSame(CapabilityDispatcher::STAGE_ORDER, $this->documentedStageOrder());
        self::assertSame(['authentication', 'validation', 'policy', 'execution', 'audit'], $calls->events());
        self::assertSame(['saved' => true], $response->body);
        self::assertNull($response->problemCode);
    }

    public function testShortCircuitSkipsLaterStagesAndStillAuditsTheRefusal(): void
    {
        $calls = new RecordingLog();
        $dispatcher = $this->dispatcher(
            $calls,
            ['policy' => PipelineResponse::refusal('joos.forbidden')],
        );

        $response = $dispatcher->dispatch(CapabilityKey::fromString('settings.save@v1'), []);

        self::assertSame(['authentication', 'validation', 'policy', 'audit'], $calls->events());
        self::assertSame('joos.forbidden', $response->problemCode);
    }

    public function testThrownStageSkipsLaterStagesAndStillAuditsACodedRefusal(): void
    {
        $calls = new RecordingLog();
        $dispatcher = $this->dispatcher(
            $calls,
            failures: ['validation' => new RuntimeException('private backend detail')],
        );

        $response = $dispatcher->dispatch(CapabilityKey::fromString('settings.save@v1'), []);

        self::assertSame(['authentication', 'validation', 'audit'], $calls->events());
        self::assertSame('joos.internal', $response->problemCode);
        self::assertNull($response->body);
    }

    public function testProblemExceptionKeepsItsStableCatalogueCode(): void
    {
        $calls = new RecordingLog();
        $dispatcher = $this->dispatcher(
            $calls,
            failures: ['authentication' => new ProblemException('joos.unauthenticated')],
        );

        $response = $dispatcher->dispatch(CapabilityKey::fromString('settings.save@v1'), []);

        self::assertSame(['authentication', 'audit'], $calls->events());
        self::assertSame('joos.unauthenticated', $response->problemCode);
    }

    public function testProblemExceptionKeepsItsValidationFieldErrorsInThePipelineResponse(): void
    {
        $calls = new RecordingLog();
        $fieldError = new FieldError('/email', 'invalid', 'The email is not valid.');
        $dispatcher = $this->dispatcher(
            $calls,
            failures: ['validation' => ProblemException::validation([$fieldError])],
        );

        $response = $dispatcher->dispatch(CapabilityKey::fromString('settings.save@v1'), []);

        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame([$fieldError], $response->fieldErrors);
    }

    public function testSubsetPipelineCanBeComposedForTests(): void
    {
        $calls = new RecordingLog();
        $pipeline = new Pipeline(
            [
                new RecordingStage('first', $calls),
                new RecordingStage('second', $calls, PipelineResponse::success('subset complete')),
            ],
            new RecordingAuditStage($calls),
        );

        $response = $pipeline->dispatch($this->context());

        self::assertSame(['first', 'second', 'audit'], $calls->events());
        self::assertSame('subset complete', $response->body);
    }

    public function testAChainThatProducesNoResponseIsAFaultAndNotASilentSuccess(): void
    {
        // Every stage returning null used to yield success with an empty body, so a
        // capability whose execution stage never answered looked like it had worked.
        $calls = new RecordingLog();
        $pipeline = new Pipeline(
            [
                new RecordingStage('first', $calls),
                new RecordingStage('second', $calls),
            ],
            new RecordingAuditStage($calls),
        );

        $response = $pipeline->dispatch($this->context());

        self::assertSame(['first', 'second', 'audit'], $calls->events());
        self::assertSame('joos.internal', $response->problemCode);
        self::assertNull($response->body);
    }

    public function testDispatcherAcceptsNamedStagePortsInsteadOfATransportSuppliedChain(): void
    {
        $parameterTypes = array_map(
            static fn ($parameter): string => (string) $parameter->getType(),
            (new ReflectionMethod(CapabilityDispatcher::class, '__construct'))->getParameters(),
        );

        self::assertSame(
            [
                CapabilityRegistry::class,
                AuthenticationStage::class,
                ValidationStage::class,
                PolicyStage::class,
                ExecutionStage::class,
                AuditStage::class,
            ],
            $parameterTypes,
        );
    }

    public function testUnknownCapabilityReturnsItsCatalogueCode(): void
    {
        $calls = new RecordingLog();
        $dispatcher = $this->dispatcher($calls, registry: new CapabilityRegistry());

        $response = $dispatcher->dispatch(CapabilityKey::fromString('unknown.run@v1'), []);

        self::assertSame([], $calls->events());
        self::assertSame('joos.capability.unknown', $response->problemCode);
    }

    public function testInvalidRefusalCodeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PipelineResponse::refusal('unknown.error');
    }

    public function testAnEmptyChainIsAFaultAndAuditStillRuns(): void
    {
        // A chain with no stages has nothing that could answer, so it is reported as a
        // fault rather than as a success with an empty body. Audit runs even then,
        // which is the part of AC2 that holds whatever the chain did.
        $calls = new RecordingLog();
        $pipeline = new Pipeline([], new RecordingAuditStage($calls));

        $response = $pipeline->dispatch($this->context());

        self::assertSame(['audit'], $calls->events());
        self::assertSame('joos.internal', $response->problemCode);
        self::assertNull($response->body);
    }

    public function testAuditFailureReturnsACodedRefusal(): void
    {
        $calls = new RecordingLog();
        $pipeline = new Pipeline(
            [new RecordingStage('execution', $calls, PipelineResponse::success('done'))],
            new RecordingAuditStage($calls, new RuntimeException('private audit detail')),
        );

        $response = $pipeline->dispatch($this->context());

        self::assertSame(['execution', 'audit'], $calls->events());
        self::assertSame('joos.internal', $response->problemCode);
    }

    /**
     * @param array<string, PipelineResponse> $responses
     * @param array<string, Throwable> $failures
     */
    private function dispatcher(
        RecordingLog $calls,
        array $responses = [],
        array $failures = [],
        ?CapabilityRegistry $registry = null,
    ): CapabilityDispatcher {
        $registry ??= $this->registry();

        return new CapabilityDispatcher(
            $registry,
            new RecordingStage(
                'authentication',
                $calls,
                $responses['authentication'] ?? null,
                $failures['authentication'] ?? null,
            ),
            new RecordingStage(
                'validation',
                $calls,
                $responses['validation'] ?? null,
                $failures['validation'] ?? null,
            ),
            new RecordingStage('policy', $calls, $responses['policy'] ?? null, $failures['policy'] ?? null),
            new RecordingStage('execution', $calls, $responses['execution'] ?? null, $failures['execution'] ?? null),
            new RecordingAuditStage($calls),
        );
    }

    /** @return list<string> */
    private function documentedStageOrder(): array
    {
        $path = dirname(__DIR__, 4) . '/docs/capability-pipeline.md';
        $document = file_get_contents($path);
        self::assertIsString($document);

        preg_match_all('/^\|\s*\d+\s*\|\s*`([^`]+)`/m', $document, $matches);

        return $matches[1];
    }

    private function registry(): CapabilityRegistry
    {
        $registry = new CapabilityRegistry();
        $registry->register(new CapabilityContract(
            CapabilityKey::fromString('settings.save@v1'),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference('settings/save-input.json'),
            new SchemaReference('settings/save-output.json'),
            new PolicyRequirement('settings.write'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::OPTIONAL,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(true, true), true),
        ), new RuntimeContainer([
            new ServiceDefinition(StaticCapabilityHandler::class, StaticCapabilityHandler::class, [[]]),
        ]));

        return $registry;
    }

    private function context(): PipelineContext
    {
        return new PipelineContext(
            $this->registry()->resolve(CapabilityKey::fromString('settings.save@v1')),
            [],
            'test-request-id',
        );
    }
}
