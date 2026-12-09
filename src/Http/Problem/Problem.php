<?php

declare(strict_types=1);

namespace JOOservices\Core\Http\Problem;

use JOOservices\Core\Error\FieldError;

/**
 * An RFC 9457 problem document: type, title, status, detail and instance, plus the
 * joos.* code and, for validation, the field errors.
 */
final class Problem
{
    public const MEDIA_TYPE = 'application/problem+json';

    private string $code;
    private string $title;
    private int $status;
    private string $detail;
    private string $instance;

    /** @var list<FieldError> */
    private array $fieldErrors;

    /**
     * @param list<FieldError> $fieldErrors
     */
    public function __construct(
        string $code,
        string $title,
        int $status,
        string $detail,
        string $instance,
        array $fieldErrors = [],
        /**
         * Seconds the caller should wait before trying again, or null when the refusal
         * says nothing about waiting. It travels in the document rather than only on a
         * header, so every transport reports it the same way.
         */
        private readonly ?int $retryAfter = null,
    ) {
        $this->code = $code;
        $this->title = $title;
        $this->status = $status;
        $this->detail = $detail;
        $this->instance = $instance;
        $this->fieldErrors = $fieldErrors;
    }

    public function status(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $document = [
            'type' => 'urn:joos:problem:' . substr($this->code, strlen('joos.')),
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
            'instance' => $this->instance,
            'code' => $this->code,
        ];

        if ($this->retryAfter !== null) {
            $document['retry_after'] = $this->retryAfter;
        }

        if ($this->fieldErrors !== []) {
            $document['errors'] = array_map(
                static fn (FieldError $error): array => [
                    'path' => $error->path(),
                    'code' => $error->code(),
                    'message' => $error->message(),
                ],
                $this->fieldErrors,
            );
        }

        return $document;
    }

    public function toJson(): string
    {
        return json_encode(
            $this->toArray(),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }
}
