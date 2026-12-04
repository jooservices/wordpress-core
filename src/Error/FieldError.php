<?php

declare(strict_types=1);

namespace JOOservices\Core\Error;

/**
 * One failed field of a validation problem. The message is written by the validating
 * code for the caller to read; it must never be taken from an exception.
 */
final class FieldError
{
    private string $path;
    private string $code;
    private string $message;

    public function __construct(string $path, string $code, string $message)
    {
        $this->path = $path;
        $this->code = $code;
        $this->message = $message;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function message(): string
    {
        return $this->message;
    }
}
