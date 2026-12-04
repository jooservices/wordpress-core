<?php

declare(strict_types=1);

namespace JOOservices\Core\Error;

use RuntimeException;
use Throwable;

/**
 * A failure the caller is meant to see, identified by a catalogue code. Its message is
 * the catalogue's detail, so it cannot carry anything but text the catalogue vouches for.
 * A cause may be attached for logging; it is never rendered.
 */
final class ProblemException extends RuntimeException
{
    private string $problemCode;

    /** @var list<FieldError> */
    private array $fieldErrors;

    /**
     * @param list<FieldError> $fieldErrors
     */
    public function __construct(string $problemCode, array $fieldErrors = [], ?Throwable $previous = null)
    {
        parent::__construct(Catalogue::entry($problemCode)['detail'], 0, $previous);

        $this->problemCode = $problemCode;
        $this->fieldErrors = $fieldErrors;
    }

    /**
     * @param list<FieldError> $fieldErrors
     */
    public static function validation(array $fieldErrors): self
    {
        return new self('joos.validation_failed', $fieldErrors);
    }

    public static function adapterFailed(Throwable $cause): self
    {
        return new self('joos.adapter_failed', [], $cause);
    }

    public function problemCode(): string
    {
        return $this->problemCode;
    }

    public function status(): int
    {
        return Catalogue::entry($this->problemCode)['status'];
    }

    public function title(): string
    {
        return Catalogue::entry($this->problemCode)['title'];
    }

    /**
     * @return list<FieldError>
     */
    public function fieldErrors(): array
    {
        return $this->fieldErrors;
    }
}
