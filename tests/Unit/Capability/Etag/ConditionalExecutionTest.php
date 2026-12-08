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
use JOOservices\Core\Capability\Etag\ConditionalStateReaders;
use JOOservices\Core\Capability\Etag\ConditionalWrite;
use JOOservices\Core\Capability\Etag\Etag;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

final class ConditionalExecutionTest extends TestCase
{
    public function testAGuardedWriteWithoutIfMatchIsRefusedBeforeItRuns(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, $this->readers());

        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], null));

        self::assertSame('joos.etag.required', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAnEmptyIfMatchIsTheSameAsANone(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, $this->readers());

        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], ''));

        self::assertSame('joos.etag.required', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAStaleIfMatchIsRefusedAsAConflictAndWritesNothing(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $this->readers($reader));

        $stale = Etag::fromState(['key' => 'blogname', 'value' => 'Old']);
        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], $stale));

        self::assertSame('joos.conflict', $response->problemCode);
        self::assertSame(0, $execution->calls, 'The guarded write must not run when its If-Match is stale.');
    }

    public function testAMatchingIfMatchLetsTheWriteRun(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $this->readers($reader));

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
        $conditional = new ConditionalExecution($execution, $this->readers());

        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], null));

        self::assertSame(['saved' => true], $response->body);
        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
        self::assertNull($response->etag, 'A write answers no ETag of its own.');
    }

    public function testAReadCarriesTheEtagOfTheStateItAnswers(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['key' => 'blogname', 'value' => 'Ada']));
        $conditional = new ConditionalExecution($execution, $this->readers());

        $response = $conditional->process($this->context($this->read(), ['key' => 'blogname'], null));

        self::assertSame(Etag::fromState(['key' => 'blogname', 'value' => 'Ada']), $response->etag);
    }

    public function testARefusalFromTheExecutionPassesThroughWithoutAnEtag(): void
    {
        $execution = new RecordingExecution(PipelineResponse::refusal('joos.forbidden'));
        $conditional = new ConditionalExecution($execution, $this->readers());

        $response = $conditional->process($this->context($this->read(), ['key' => 'blogname'], null));

        self::assertSame('joos.forbidden', $response->problemCode);
        self::assertNull($response->etag);
    }

    public function testAnExecutionThatAnswersNothingIsAFaultRatherThanAnEmptySuccess(): void
    {
        $conditional = new ConditionalExecution(new SilentExecution(), $this->readers());

        $read = $conditional->process($this->context($this->read(), [], null));
        $write = $conditional->process(
            $this->context($this->guardedWrite(), [], Etag::fromState(['key' => 'blogname', 'value' => 'Ada'])),
        );

        self::assertSame('joos.internal', $read->problemCode);
        self::assertSame('joos.internal', $write->problemCode);
    }

    public function testAC1AWriteWithAnIfMatchIsJudgedEvenWhenItsContractDoesNotDemandOne(): void
    {
        // The defect this closes: the header was read only for a contract that declared
        // the guard, so a caller doing the right thing on any other write was answered
        // success while overwriting somebody else's change.
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $this->readers($reader));

        $stale = Etag::fromState(['key' => 'blogname', 'value' => 'Old']);
        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], $stale));

        self::assertSame('joos.conflict', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAC1AnUnguardedWriteWithAMatchingIfMatchRuns(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $this->readers($reader));

        $current = Etag::fromState(['key' => 'blogname', 'value' => 'Ada']);
        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], $current));

        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
    }

    public function testAC2AnIfMatchOnAWriteCoreCannotEvaluateIsRefusedRatherThanIgnored(): void
    {
        // No reader for this capability: Core cannot say whether the caller's version is
        // still current, so performing the write would be a guess with a success on top.
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, new ConditionalStateReaders());

        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], '"abc"'));

        self::assertSame('joos.precondition_unsupported', $response->problemCode);
        self::assertSame(412, (new ProblemException('joos.precondition_unsupported'))->status());
        self::assertSame(0, $execution->calls);
    }

    public function testAC1AWriteWithNoReaderAndNoIfMatchIsUnaffected(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, new ConditionalStateReaders());

        $response = $conditional->process($this->context($this->unguardedWrite(), ['value' => 'New'], null));

        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
    }

    public function testAC3AContractThatDemandsTheGuardWithNoReaderFailsClosed(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $conditional = new ConditionalExecution($execution, new ConditionalStateReaders());

        $response = $conditional->process($this->context($this->guardedWrite(), ['value' => 'New'], null));

        self::assertSame('joos.internal', $response->problemCode);
        self::assertSame(0, $execution->calls, 'A guard with nothing to evaluate it must not write.');
    }

    public function testAC5AReadWithAStaleIfMatchIsAConflictAndOneThatMatchesIsAnswered(): void
    {
        $body = ['key' => 'blogname', 'value' => 'Ada'];
        $conditional = new ConditionalExecution(
            new RecordingExecution(PipelineResponse::success($body)),
            $this->readers(),
        );

        $stale = $conditional->process($this->context($this->read(), ['key' => 'blogname'], '"gone"'));
        $current = $conditional->process(
            $this->context($this->read(), ['key' => 'blogname'], Etag::fromState($body)),
        );

        self::assertSame('joos.conflict', $stale->problemCode);
        self::assertSame($body, $current->body);
        self::assertSame(Etag::fromState($body), $current->etag);
    }

    public function testAC5AnIfMatchOnAReadNeedsNoReader(): void
    {
        $body = ['key' => 'blogname', 'value' => 'Ada'];
        $conditional = new ConditionalExecution(
            new RecordingExecution(PipelineResponse::success($body)),
            new ConditionalStateReaders(),
        );

        $response = $conditional->process(
            $this->context($this->read(), ['key' => 'blogname'], Etag::fromState($body)),
        );

        self::assertNull($response->problemCode);
    }

    public function testAC4ACapabilityIsNeverJudgedAgainstAnotherAreaSState(): void
    {
        // The registry holds a reader for settings.set@v1 only. A write of another
        // capability carrying an If-Match must not be measured against the setting's
        // state: that would refuse a correct write and accept a stale one.
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));
        $reader = new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']);
        $conditional = new ConditionalExecution($execution, $this->readers($reader));
        $elsewhere = new CapabilityContract(
            CapabilityKey::fromString('meta.set@v1'),
            new CapabilityHandlerReference('meta.set'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('edit_posts'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::IDEMPOTENT,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
        );

        $response = $conditional->process($this->context(
            $elsewhere,
            ['key' => 'colour'],
            Etag::fromState(['key' => 'blogname', 'value' => 'Ada']),
        ));

        self::assertSame('joos.precondition_unsupported', $response->problemCode);
        self::assertSame(0, $execution->calls);
        self::assertSame([], $reader->inputs, 'The settings reader must not be asked about another capability.');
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

    /**
     * The registry as the container builds it: the reader is registered for the one
     * capability these tests dispatch, settings.set@v1.
     */
    private function readers(?RecordingStateReader $reader = null): ConditionalStateReaders
    {
        return new ConditionalStateReaders([
            'settings.set@v1' => $reader ?? new RecordingStateReader(['key' => 'blogname', 'value' => 'Ada']),
        ]);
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
