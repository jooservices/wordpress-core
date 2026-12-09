<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Idempotency;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use Throwable;

/**
 * A retried write, answered once.
 *
 * A caller that retries a write cannot tell whether the first attempt reached the site,
 * and without a key the second attempt does the work twice. With a key, the first attempt
 * claims it, the effect runs once, and every later attempt of that key is answered from
 * what the first one recorded.
 *
 * The three rules that matter:
 *
 * - The claim is a row behind a unique key, so two simultaneous attempts cannot both win
 *   it. The one that loses is refused with a code it may retry on rather than being let
 *   through to run the effect again.
 * - A key that comes back with a different request is a caller mistake, not a retry, and
 *   is refused: answering the first result for a request nobody made would be worse than
 *   refusing.
 * - An attempt that failed for a reason of ours gives the key up again, because the
 *   caller has to be able to retry what never finished. A refusal the caller caused is
 *   recorded like any other answer: retrying an invalid request does not make it valid.
 */
final readonly class IdempotentExecution implements ExecutionStage
{
    /** The status from which a failure is ours rather than the caller's. */
    private const OURS = 500;

    /** The width of the column the key is stored in, which is what a key has to fit. */
    private const MAX_LENGTH = 128;

    public function __construct(
        private ExecutionStage $execution,
        private IdempotencyRepository $records,
        private CallerUnderWay $caller,
        private IdempotencyWindow $window,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $key = self::presented($context->idempotencyKey);

        // A read has nothing to replay: it changes nothing, so running it again is the
        // same answer and recording it would only fill the table.
        if ($context->capability->sideEffectClass === SideEffectClass::PURE) {
            return self::answered($this->execution->process($context));
        }

        if ($key === null) {
            return $context->capability->idempotencyRule === IdempotencyRule::KEY_REQUIRED
                ? PipelineResponse::refusal('joos.idempotency.key_required')
                : self::answered($this->execution->process($context));
        }

        // A key that cannot be stored cannot be honoured, and a write let through with
        // a key Core silently dropped would be the duplicate the caller asked us to
        // prevent. So the caller is told rather than served.
        if (strlen($key) > self::MAX_LENGTH) {
            return PipelineResponse::refusal('joos.idempotency.key_invalid');
        }

        return $this->keyed($context, $key);
    }

    private function keyed(PipelineContext $context, string $key): PipelineResponse
    {
        $scope = $this->scope();
        $fingerprint = IdempotencyFingerprint::of($context->capability->key, $context->input);
        $recorded = $this->records->find($scope, $key);

        if ($recorded !== null) {
            return $this->replay($recorded, $fingerprint);
        }

        if (!$this->records->claim($scope, $key, $fingerprint, $this->window->seconds())) {
            // Another attempt of this key claimed it between the read and the insert, so
            // it is in flight: the caller retries and is then answered from its record.
            return PipelineResponse::refusal('joos.idempotency.in_progress');
        }

        return $this->run($context, $scope, $key);
    }

    /**
     * @param array<string, string|null> $recorded the row the table holds for this key
     */
    private function replay(array $recorded, string $fingerprint): PipelineResponse
    {
        if (!hash_equals((string) ($recorded['request_hash'] ?? ''), $fingerprint)) {
            return PipelineResponse::refusal('joos.conflict');
        }

        $response = $recorded['response'] ?? null;

        if ($response === null) {
            return PipelineResponse::refusal('joos.idempotency.in_progress');
        }

        $outcome = RecordedOutcome::fromJson($response);

        // A record this class did not write cannot be answered as an outcome: answering
        // a body nobody produced would be worse than saying the replay is not possible.
        return $outcome === null ? PipelineResponse::refusal('joos.internal') : $outcome->toResponse();
    }

    private function run(PipelineContext $context, string $scope, string $key): PipelineResponse
    {
        try {
            $response = self::answered($this->execution->process($context));
        } catch (Throwable $failure) {
            $this->records->release($scope, $key);

            throw $failure;
        }

        $outcome = RecordedOutcome::of($response);

        if ($outcome->status() >= self::OURS) {
            $this->records->release($scope, $key);

            return $response;
        }

        try {
            $this->records->complete($scope, $key, $outcome->toJson(), $outcome->status());
        } catch (Throwable) {
            // The effect happened: the caller is told what it did rather than being
            // answered with a fault for a write that went through. The claim is left
            // standing on purpose, so a retry is refused until the window ends instead
            // of running the effect a second time, which is the side to err on.
        }

        return $response;
    }

    /**
     * The namespace a key belongs to: the caller itself. A key is the caller's own
     * handle on its attempt, so two callers that happen to choose the same one are
     * answering for two different requests and must not meet in one record.
     */
    private function scope(): string
    {
        $actor = $this->caller->actor();

        return 'user:' . ($actor === null ? 0 : $actor->id);
    }

    private static function presented(?string $key): ?string
    {
        return $key === null || $key === '' ? null : $key;
    }

    /**
     * The execution stage is the one that must answer, so standing aside is a fault
     * rather than a success with nothing in it.
     */
    private static function answered(?PipelineResponse $response): PipelineResponse
    {
        return $response ?? PipelineResponse::refusal('joos.internal');
    }
}
