<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Error\ProblemException;
use Throwable;

final class Pipeline
{
    /**
     * @param list<PipelineStage> $stages
     */
    public function __construct(
        private readonly array $stages,
        private readonly AuditStage $audit,
    ) {
    }

    public function dispatch(PipelineContext $context): PipelineResponse
    {
        $response = null;
        // Monotonic, so a clock change during the request cannot produce a negative or
        // wildly long duration in the audit trail.
        $startedAt = hrtime(true);

        try {
            foreach ($this->stages as $stage) {
                $stageResponse = $stage->process($context);

                if ($stageResponse !== null) {
                    $response = $stageResponse;
                    break;
                }
            }
        } catch (Throwable $failure) {
            $response = self::responseFor($failure);
        }

        // Every stage returning null means nothing produced a result: the execution
        // stage did not run or did not answer. That is a fault in the chain, not a
        // success with an empty body, and reporting it as success would hide a
        // capability that silently does nothing.
        $response ??= PipelineResponse::refusal('joos.internal');

        try {
            $this->audit->record($context, $response, intdiv(hrtime(true) - $startedAt, 1000));
        } catch (Throwable $failure) {
            $response = self::responseFor($failure);
        }

        return $response->identifiedBy($context->requestId);
    }

    private static function responseFor(Throwable $failure): PipelineResponse
    {
        if ($failure instanceof ProblemException) {
            return PipelineResponse::refusal($failure->problemCode(), $failure->fieldErrors());
        }

        return PipelineResponse::refusal('joos.internal');
    }
}
