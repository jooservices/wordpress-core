<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Registry\CapabilityRegistry;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;

final class CapabilityExecution implements ExecutionStage
{
    public function __construct(
        private readonly CapabilityRegistry $registry,
        private readonly SchemaLoader $schemas,
        private readonly SchemaValidator $validator,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $handler = $this->registry->resolveHandler($context->capability);
        $result = $handler->handle($context->input);
        $schema = $this->schemas->load($context->capability->outputSchema->fileName);

        if ($this->validator->validate($result, $schema) !== []) {
            return PipelineResponse::refusal('joos.internal');
        }

        return PipelineResponse::success($result);
    }
}
