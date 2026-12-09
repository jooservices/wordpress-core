<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\RateLimit;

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
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\RateLimit\RateLimit;
use JOOservices\Core\Capability\RateLimit\RateLimitedExecution;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\TestCase;

/**
 * The limit a capability declares, turned into a refusal before the operation runs.
 */
final class RateLimitedExecutionTest extends TestCase
{
    private CallerUnderWay $caller;

    protected function setUp(): void
    {
        $this->caller = new CallerUnderWay();
        $this->caller->is(Actor::authenticated(7, Mechanism::COOKIE));
    }

    public function testACapabilityThatDeclaresNoLimitIsNotCounted(): void
    {
        $counter = new CountingRateLimitCounter();
        $execution = new RecordingExecution(PipelineResponse::success(['flushed' => true]));

        $response = $this->stage($execution, $counter)->process($this->context(null));

        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
        self::assertSame([], $counter->buckets);
    }

    public function testAC1ACallWithinTheLimitRuns(): void
    {
        $counter = new CountingRateLimitCounter();
        $execution = new RecordingExecution(PipelineResponse::success(['flushed' => true]));
        $stage = $this->stage($execution, $counter);

        $stage->process($this->context());
        $response = $stage->process($this->context());

        self::assertNull($response->problemCode);
        self::assertSame(2, $execution->calls);
    }

    public function testAC1AndAC2TheCallOverTheLimitIsRefusedBeforeTheOperationRuns(): void
    {
        $counter = new CountingRateLimitCounter();
        $execution = new RecordingExecution(PipelineResponse::success(['flushed' => true]));
        $stage = $this->stage($execution, $counter);

        $stage->process($this->context());
        $stage->process($this->context());
        $response = $stage->process($this->context());

        self::assertSame('joos.rate_limited', $response->problemCode);
        // Nothing of the operation happened and nothing of a result is carried.
        self::assertSame(2, $execution->calls);
        self::assertNull($response->body);
        self::assertSame([], $response->fieldErrors);
    }

    public function testAC2TheRefusalSaysWhenTheCallerMayTryAgain(): void
    {
        $counter = new CountingRateLimitCounter(17);
        $stage = $this->stage(new RecordingExecution(PipelineResponse::success([])), $counter);

        $stage->process($this->context());
        $stage->process($this->context());

        self::assertSame(17, $stage->process($this->context())->retryAfter);
    }

    public function testAC3TheLimitIsPerCallerAndPerCapability(): void
    {
        $counter = new CountingRateLimitCounter();
        $execution = new RecordingExecution(PipelineResponse::success([]));
        $stage = $this->stage($execution, $counter);

        $stage->process($this->context());
        $this->caller->is(Actor::authenticated(9, Mechanism::COOKIE));
        $stage->process($this->context());
        $stage->process($this->context(key: 'cache.delete@v1'));

        self::assertSame(
            ['user:7|cache.flush@v1', 'user:9|cache.flush@v1', 'user:9|cache.delete@v1'],
            $counter->buckets,
        );
    }

    public function testAnUnauthenticatedCallerCountsAsOneCaller(): void
    {
        // Core cannot tell two of them apart, so counting them together is the strictest
        // honest reading rather than letting them share an unlimited budget.
        $counter = new CountingRateLimitCounter();
        $stage = new RateLimitedExecution(
            new RecordingExecution(PipelineResponse::success([])),
            $counter,
            new CallerUnderWay(),
        );

        $stage->process($this->context());

        self::assertSame(['user:0|cache.flush@v1'], $counter->buckets);
    }

    public function testAnExecutionThatStoodAsideIsAFault(): void
    {
        $response = $this->stage(new RecordingExecution(), new CountingRateLimitCounter())
            ->process($this->context());

        self::assertSame('joos.internal', $response->problemCode);
    }

    private function stage(
        RecordingExecution $execution,
        CountingRateLimitCounter $counter,
    ): RateLimitedExecution {
        return new RateLimitedExecution($execution, $counter, $this->caller);
    }

    private function context(?RateLimit $limit = new RateLimit(2, 60), string $key = 'cache.flush@v1'): PipelineContext
    {
        return new PipelineContext($this->contract($limit, $key), ['group' => 'joos_module_state'], 'request-1');
    }

    private function contract(?RateLimit $limit, string $key): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString($key),
            new CapabilityHandlerReference('cache.flush'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('manage_options'),
            SideEffectClass::LOCAL_WRITE,
            TransactionMode::NONE,
            IdempotencyRule::NONE,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
            rateLimit: $limit,
        );
    }
}
