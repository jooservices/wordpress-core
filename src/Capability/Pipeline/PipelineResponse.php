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
        /**
         * The strong ETag of the represented state this answer carries, or null when
         * the answer is a refusal or the capability answers no state. Derived in Core
         * so every transport reports the same value.
         */
        public ?string $etag = null,
    ) {
    }

    /**
     * The same answer, carrying the id of the dispatch that produced it, so a
     * transport reports the identifier the audit trail holds instead of inventing
     * one that appears in no record.
     */
    public function identifiedBy(string $requestId): self
    {
        return new self($this->body, $this->problemCode, $this->fieldErrors, $requestId, $this->etag);
    }

    /**
     * The same answer, carrying the ETag of its state, so a transport can put the
     * value it already holds onto a header rather than deriving it again.
     */
    public function withEtag(string $etag): self
    {
        return new self($this->body, $this->problemCode, $this->fieldErrors, $this->requestId, $etag);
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
