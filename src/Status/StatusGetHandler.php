<?php

declare(strict_types=1);

namespace JOOservices\Core\Status;

use JOOservices\Core\Capability\Contract\CapabilityHandler;

/**
 * status.get@v1: what an operator without a shell needs to know about this Core.
 *
 * It takes no input and answers the reader's document, because the status of a site
 * is not a question with parameters.
 */
final readonly class StatusGetHandler implements CapabilityHandler
{
    public function __construct(private StatusReader $reader)
    {
    }

    public function handle(mixed $input): mixed
    {
        // The input schema is a closed empty object, so anything a caller sent has
        // already been refused by the validation stage.
        unset($input);

        return $this->reader->read();
    }
}
