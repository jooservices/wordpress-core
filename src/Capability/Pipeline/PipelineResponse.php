<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pipeline;

use JOOservices\Core\Error\Catalogue;

final readonly class PipelineResponse
{
    private function __construct(
        public mixed $body,
        public ?string $problemCode,
    ) {
    }

    public static function success(mixed $body): self
    {
        return new self($body, null);
    }

    public static function refusal(string $problemCode): self
    {
        Catalogue::entry($problemCode);

        return new self(null, $problemCode);
    }
}
