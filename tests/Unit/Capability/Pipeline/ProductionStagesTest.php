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
use JOOservices\Core\Capability\Pipeline\CapabilityExecution;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\RecordingAuditStage as ProductionRecordingAuditStage;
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
        $context = new PipelineContext($this->contract(), ['name' => 'A', 'age' => -1]);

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
        );

        self::assertNull((new SchemaValidation($loader, new SchemaValidator($loader)))->process($context));
    }

    public function testExecutionResolvesTheHandlerAndReturnsOnlyAValidOutput(): void
    {
        $loader = $this->loader();
        $registry = $this->registry(['name' => 'Ada Lovelace', 'age' => 36]);
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36]);

        $response = (new CapabilityExecution($registry, $loader, new SchemaValidator($loader)))->process($context);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame(['name' => 'Ada Lovelace', 'age' => 36], $response->body);
        self::assertNull($response->problemCode);
    }

    public function testExecutionRefusesAnOutputThatViolatesTheContract(): void
    {
        $loader = $this->loader();
        $registry = $this->registry(['name' => 'Ada Lovelace']);
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36]);

        $response = (new CapabilityExecution($registry, $loader, new SchemaValidator($loader)))->process($context);

        self::assertInstanceOf(PipelineResponse::class, $response);
        self::assertSame('joos.internal', $response->problemCode);
        self::assertNull($response->body);
        self::assertSame([], $response->fieldErrors);
    }

    public function testRecordingAuditKeepsTheContextAndResponseItWasGiven(): void
    {
        $context = new PipelineContext($this->contract(), ['name' => 'Ada Lovelace', 'age' => 36]);
        $response = PipelineResponse::success(['name' => 'Ada Lovelace', 'age' => 36]);
        $audit = new ProductionRecordingAuditStage();

        $audit->record($context, $response);

        self::assertSame([['context' => $context, 'response' => $response]], $audit->records());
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

    private function contract(): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('profile.lookup@v1'),
            new CapabilityHandlerReference(StaticCapabilityHandler::class),
            new SchemaReference('root.json'),
            new SchemaReference('root.json'),
            new PolicyRequirement('public'),
            SideEffectClass::PURE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(false, new AbilityExposure(false, false), false),
        );
    }
}
