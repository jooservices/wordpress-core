<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

final readonly class CapabilityContract
{
    public function __construct(
        public CapabilityKey $key,
        public CapabilityHandlerReference $handler,
        public SchemaReference $inputSchema,
        public SchemaReference $outputSchema,
        public PolicyRequirement $requiredPolicy,
        public SideEffectClass $sideEffectClass,
        public TransactionMode $transactionMode,
        public IdempotencyRule $idempotencyRule,
        public ExposureFlags $exposure,
        public FieldPolicy $fieldPolicy = new FieldPolicy(),
    ) {
    }
}
