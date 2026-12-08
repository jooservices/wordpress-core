<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Etag;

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
use JOOservices\Core\Capability\Etag\ConditionalExecution;
use JOOservices\Core\Capability\Etag\ConditionalStateReader;
use JOOservices\Core\Capability\Etag\ConditionalWrite;
use JOOservices\Core\Capability\Etag\Etag;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use PHPUnit\Framework\TestCase;

final class ConditionalExecutionTest extends TestCase
{
    public function testAGuardedWriteWithoutIfMatchIsRefusedBeforeItRuns(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, $this->reader());

        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], null));

        self::assertSame('joos.etag.required', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAnEmptyIfMatchIsTheSameAsANone(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, $this->reader());

        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], ''));

        self::assertSame('joos.etag.required', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAStaleIfMatchIsRefusedAsAConflictAndWritesNothing(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $reader);

        $stale = Etag::fromState(['key' => 'blogname', 'value' => 'Old']);
        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], $stale));

        self::assertSame('joos.conflict', $response->problemCode);
        self::assertSame(0, $execution->calls, 'The guarded write must not run when its If-Match is stale.');
    }

    public function testAMatchingIfMatchLetsTheWriteRun(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $reader);

        $current = Etag::fromState(['key' => 'blogname', 'value' => 'Ada']);
        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], $current));

        self::assertSame(['saved' => true], $response->body);
        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
        // The current state is read from the write's own input, not from the caller's answer.
        self::assertSame([['value' => 'New']], $reader->inputs);
    }

    public function testAWriteThatDoesNotDeclareTheGuardIsUnaffected(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, $this->reader());

        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], null));

        self::assertSame(['saved' => true], $response->body);
        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
        self::assertNull($response->etag, 'A write answers no ETag of its own.');
    }

    public function testAReadCarriesTheEtagOfTheStateItAnswers(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['key' => 'blogname', 'value' => 'Ada']));
        $conditional = new ConditionalExecution($execution, $this->reader());

        $response = $conditional->process($this->context($this->read(), ['key' => 'blogname'], null));

        self::assertSame(Etag::fromState(['key' => 'blogname', 'value' => 'Ada']), $response->etag);
    }

    public function testARefusalFromTheExecutionPassesThroughWithoutAnEtag(): void
    {
        $execution = new RecordingExecution(PipelineResponse::refusal('joos.forbidden'));
        $conditional = new ConditionalExecution($execution, $this->reader());

        $response = $conditional->process($this->context($this->read(), ['key' => 'blogname'], null));

        self::assertSame('joos.forbidden', $response->problemCode);
        self::assertNull($response->etag);
    }

    public function testAnExecutionThatAnswersNothingIsAFaultRatherThanAnEmptySuccess(): void
    {
        $conditional = new ConditionalExecution(new SilentExecution(), $this->reader());

        $read = $conditional->process($this->context($this->read(), [], null));
        $write = $conditional->process(
            $this->context($this->guardedWrite(), [], Etag::fromState(['key' => 'blogname', 'value' => 'Ada'])),
        );

        self::assertSame('joos.internal', $read->problemCode);
        self::assertSame('joos.internal', $write->problemCode);
    }

    private function guardedWrite(): CapabilityContract
    {
        return $this->contract(SideEffectClass::LOCAL_WRITE, new ConditionalWrite());
    }

    private function unguardedWrite(): CapabilityContract
    {
        return $this->contract(SideEffectClass::LOCAL_WRITE);
    }

    private function read(): CapabilityContract
    {
        return $this->contract(SideEffectClass::PURE);
    }

    private function reader(): RecordingStateReader
    {
        return new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
    }

    private function contract(
        SideEffectClass $effect,
        ?ConditionalWrite $conditionalWrite = null,
    ): CapabilityContract {
        return new CapabilityContract(
            CapabilityKey::fromString('settings.set@v1'),
            new CapabilityHandlerReference('settings.set'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('manage_options'),
            $effect,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
            conditionalWrite: $conditionalWrite,
        );
    }

    private function context(CapabilityContract $contract, mixed $input, ?string $ifMatch): PipelineContext
    {
        return new PipelineContext($contract, $input, 'request-1', $ifMatch);
    }
}
