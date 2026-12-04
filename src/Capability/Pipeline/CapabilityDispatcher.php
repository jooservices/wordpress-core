<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Registry\UnknownCapabilityException;

final class CapabilityDispatcher
{
    public const STAGE_ORDER = ['authentication', 'validation', 'policy', 'execution', 'audit'];

    private Pipeline $pipeline;

    public function __construct(
        private readonly CapabilityRegistry $registry,
        AuthenticationStage $authentication,
        ValidationStage $validation,
        PolicyStage $policy,
        ExecutionStage $execution,
        AuditStage $audit,
    ) {
        $stagesByName = [
            'authentication' => $authentication,
            'validation' => $validation,
            'policy' => $policy,
            'execution' => $execution,
        ];
        $orderedStages = [];

        foreach (self::STAGE_ORDER as $stageName) {
            if ($stageName === 'audit') {
                continue;
            }

            $orderedStages[] = $stagesByName[$stageName];
        }

        $this->pipeline = new Pipeline($orderedStages, $audit);
    }

    public function dispatch(CapabilityKey $key, mixed $input): PipelineResponse
    {
        try {
            $contract = $this->registry->resolve($key);
        } catch (UnknownCapabilityException $failure) {
            return PipelineResponse::refusal($failure->errorCode());
        }

        return $this->pipeline->dispatch(new PipelineContext($contract, $input));
    }
}
