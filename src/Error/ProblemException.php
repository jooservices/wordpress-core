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

    private ?int $retryAfter;

    /**
     * @param list<FieldError> $fieldErrors
     * @param int|null $retryAfter how many seconds the caller should wait before trying
     *                             again, when the refusal knows; a refusal with no hint
     *                             leaves a client guessing
     */
    public function __construct(
        string $problemCode,
        array $fieldErrors = [],
        ?Throwable $previous = null,
        ?int $retryAfter = null,
    ) {
        parent::__construct(Catalogue::entry($problemCode)['detail'], 0, $previous);

        $this->problemCode = $problemCode;
        $this->fieldErrors = $fieldErrors;
        $this->retryAfter = $retryAfter;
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

    /**
     * How long the caller should wait before trying again, or null when this refusal
     * says nothing about waiting.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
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
