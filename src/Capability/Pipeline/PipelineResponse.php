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
    ) {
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
