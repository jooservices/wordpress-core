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
        /**
         * How many seconds the caller should wait before trying again, or null when the
         * answer says nothing about waiting. A refusal with no hint leaves a client
         * guessing, and a client that guesses either waits too long or keeps hammering.
         */
        public ?int $retryAfter = null,
    ) {
    }

    /**
     * The same answer, carrying the id of the dispatch that produced it, so a
     * transport reports the identifier the audit trail holds instead of inventing
     * one that appears in no record.
     */
    public function identifiedBy(string $requestId): self
    {
        return new self(
            $this->body,
            $this->problemCode,
            $this->fieldErrors,
            $requestId,
            $this->etag,
            $this->retryAfter,
        );
    }

    /**
     * The same answer, carrying how long the caller should wait before trying again, so
     * a transport can offer it the way its protocol does.
     */
    public function retryAfter(int $seconds): self
    {
        return new self(
            $this->body,
            $this->problemCode,
            $this->fieldErrors,
            $this->requestId,
            $this->etag,
            max(1, $seconds),
        );
    }

    /**
     * The same answer, carrying the ETag of its state, so a transport can put the
     * value it already holds onto a header rather than deriving it again.
     */
    public function withEtag(string $etag): self
    {
        return new self(
            $this->body,
            $this->problemCode,
            $this->fieldErrors,
            $this->requestId,
            $etag,
            $this->retryAfter,
        );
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
