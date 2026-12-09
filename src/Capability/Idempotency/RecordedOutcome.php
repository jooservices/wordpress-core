<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Idempotency;

use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use stdClass;

/**
 * What one attempt answered, in a form that can be stored and answered again.
 *
 * A replay has to answer what the first attempt answered, so the record keeps the body,
 * the problem code and the field errors. It does not keep the request id or the ETag: the
 * id identifies the attempt that is running now, and an ETag describes state as it was
 * when it was read, neither of which a later attempt may claim as its own.
 */
final readonly class RecordedOutcome
{
    /**
     * @param list<FieldError> $fieldErrors
     */
    public function __construct(
        public mixed $body,
        public ?string $problemCode,
        public array $fieldErrors = [],
    ) {
    }

    public static function of(PipelineResponse $response): self
    {
        return new self($response->body, $response->problemCode, $response->fieldErrors);
    }

    /**
     * The status a transport would answer with, which is what decides whether this
     * outcome is worth keeping at all.
     */
    public function status(): int
    {
        return $this->problemCode === null ? 200 : Catalogue::entry($this->problemCode)['status'];
    }

    public function toJson(): string
    {
        $fields = array_map(
            static fn (FieldError $error): array => [$error->path(), $error->code(), $error->message()],
            $this->fieldErrors,
        );
        $json = json_encode(
            ['body' => $this->body, 'problem' => $this->problemCode, 'fields' => $fields],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return is_string($json) ? $json : '';
    }

    /**
     * The outcome a record holds, or null when the record is not one this class wrote.
     * A record Core cannot read is not answered as though it were: the caller is told
     * the attempt cannot be replayed rather than given a body nobody produced.
     */
    public static function fromJson(string $json): ?self
    {
        // Decoded as objects, not as arrays: a body whose schema asks for an object, and
        // which the first attempt answered as "{}", would come back as "[]" and the
        // replay would answer a shape the contract refuses.
        $decoded = json_decode($json, false);

        if (!$decoded instanceof stdClass || !property_exists($decoded, 'body')) {
            return null;
        }

        $problem = $decoded->problem ?? null;

        if ($problem !== null && !is_string($problem)) {
            return null;
        }

        return new self($decoded->body, $problem, self::fields($decoded->fields ?? []));
    }

    public function toResponse(): PipelineResponse
    {
        return $this->problemCode === null
            ? PipelineResponse::success($this->body)
            : PipelineResponse::refusal($this->problemCode, $this->fieldErrors);
    }

    /**
     * @return list<FieldError>
     */
    private static function fields(mixed $recorded): array
    {
        $fields = [];

        foreach (is_array($recorded) ? $recorded : [] as $field) {
            $field = is_array($field) ? $field : [];

            if (!is_string($field[0] ?? null)) {
                continue;
            }

            $fields[] = new FieldError(
                $field[0],
                is_string($field[1] ?? null) ? $field[1] : 'invalid',
                is_string($field[2] ?? null) ? $field[2] : '',
            );
        }

        return $fields;
    }
}
