<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Error\FieldError;

final class SchemaValidation implements ValidationStage
{
    public function __construct(
        private readonly SchemaLoader $schemas,
        private readonly SchemaValidator $validator,
    ) {
    }

    public function process(PipelineContext $context): ?PipelineResponse
    {
        $schema = $this->schemas->load($context->capability->inputSchema->fileName);
        $violations = $this->validator->validate($context->input, $schema);

        if ($violations === []) {
            return null;
        }

        $fieldErrors = [];

        foreach ($violations as $violation) {
            $fieldErrors[] = new FieldError($violation->pointer, 'invalid', $violation->message);
        }

        return PipelineResponse::refusal('joos.validation_failed', $fieldErrors);
    }
}
