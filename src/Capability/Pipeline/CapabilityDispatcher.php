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

    /**
     * An identifier for one dispatch. It is random rather than derived, because two
     * identical requests are two attempts and the audit trail has to tell them apart.
     */
    private static function requestId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function dispatch(
        CapabilityKey $key,
        mixed $input,
        ?string $ifMatch = null,
        ?string $idempotencyKey = null,
    ): PipelineResponse {
        try {
            $contract = $this->registry->resolve($key);
        } catch (UnknownCapabilityException $failure) {
            return PipelineResponse::refusal($failure->errorCode());
        }

        return $this->pipeline->dispatch(
            new PipelineContext($contract, $input, self::requestId(), $ifMatch, $idempotencyKey),
        );
    }
}
