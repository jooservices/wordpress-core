<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use JOOservices\Core\Capability\Etag\ConditionalWrite;
use JOOservices\Core\Capability\Pagination\Pagination;
use JOOservices\Core\Capability\RateLimit\RateLimit;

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
        /**
         * How this capability pages, or null when it answers whole. The declaration
         * belongs here so the pipeline, the generated description and the client all
         * read paging from the contract and no list operation writes paging code.
         */
        public ?Pagination $pagination = null,
        /**
         * Whether writes to this capability must carry If-Match, or null when they do
         * not. The declaration belongs here so the pipeline and the generated
         * description read the guard from the contract and no list operation names it.
         */
        public ?ConditionalWrite $conditionalWrite = null,
        /**
         * How often one caller may run this capability, or null when Core does not
         * limit it. The declaration belongs here so the pipeline and the generated
         * description read the limit from the contract and no handler counts its own
         * calls.
         */
        public ?RateLimit $rateLimit = null,
    ) {
    }
}
