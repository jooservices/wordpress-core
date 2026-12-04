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
        $response = PipelineResponse::success(null);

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

        try {
            $this->audit->record($context, $response);
        } catch (Throwable $failure) {
            $response = self::responseFor($failure);
        }

        return $response;
    }

    private static function responseFor(Throwable $failure): PipelineResponse
    {
        $code = $failure instanceof ProblemException ? $failure->problemCode() : 'joos.internal';

        return PipelineResponse::refusal($code);
    }
}
