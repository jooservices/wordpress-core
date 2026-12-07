<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;

final readonly class PipelineResponse
{
    private function __construct(
        public mixed $body,
        public ?string $problemCode,
        /** @var list<FieldError> */
        public array $fieldErrors,
        /**
         * The dispatch this answer belongs to, empty until the pipeline stamps it.
         * A stage builds its answer before anything has been audited, so the id is
         * put on at the one place that knows both the context and the answer.
         */
        public string $requestId = '',
    ) {
    }

    /**
     * The same answer, carrying the id of the dispatch that produced it, so a
     * transport reports the identifier the audit trail holds instead of inventing
     * one that appears in no record.
     */
    public function identifiedBy(string $requestId): self
    {
        return new self($this->body, $this->problemCode, $this->fieldErrors, $requestId);
    }

    public static function success(mixed $body): self
    {
        return new self($body, null, []);
    }

    /**
     * @param list<FieldError> $fieldErrors
     */
    public static function refusal(string $problemCode, array $fieldErrors = []): self
    {
        Catalogue::entry($problemCode);

        return new self(null, $problemCode, $fieldErrors);
    }
}
