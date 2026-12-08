<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Capability\Schema\SchemaLoader;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Error\FieldError;
use stdClass;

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
        $violations = $this->validator->validate($this->payload($context), $schema);

        if ($violations === []) {
            return null;
        }

        $fieldErrors = [];

        foreach ($violations as $violation) {
            $fieldErrors[] = new FieldError($violation->pointer, 'invalid', $violation->message);
        }

        return PipelineResponse::refusal('joos.validation_failed', $fieldErrors);
    }

    /**
     * The input the capability's own schema judges.
     *
     * A list declares no cursor and no page size, because the paging layer owns both
     * and reads them after this stage. Judging them here would refuse every page but
     * the first. What remains is an object even when nothing remains: an empty PHP
     * array encodes as a JSON array, and the schema asks for an object.
     */
    private function payload(PipelineContext $context): mixed
    {
        $input = $context->input;

        if ($context->capability->pagination === null || !is_array($input)) {
            return $input;
        }

        unset($input['cursor'], $input['pageSize']);

        return $input === [] ? new stdClass() : $input;
    }
}
