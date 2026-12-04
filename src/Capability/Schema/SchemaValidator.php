<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Schema;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\JsonPointer;
use Opis\JsonSchema\Schema;

final class SchemaValidator
{
    private ErrorFormatter $formatter;

    private SchemaLoader $loader;

    public function __construct(SchemaLoader $loader)
    {
        $this->loader = $loader;
        $this->formatter = new ErrorFormatter();
    }

    /**
     * @return Violation[]
     */
    public function validate(mixed $payload, Schema $schema): array
    {
        $result = $this->loader->validator()->validate(Helper::toJSON($payload), $schema);

        $error = $result->error();

        if ($error === null) {
            return [];
        }

        return $this->collect($error);
    }

    /**
     * @return Violation[]
     */
    private function collect(ValidationError $error): array
    {
        $violations = [];

        $this->flatten($error, $violations);

        return $violations;
    }

    /**
     * @param Violation[] $violations
     */
    private function flatten(ValidationError $error, array &$violations): void
    {
        /** @var ValidationError[] $subErrors */
        $subErrors = $error->subErrors();

        if ($subErrors === []) {
            $path = $error->data()->fullPath();
            // RFC 6901: the whole document is the empty string. pathToString returns
            // "/" for an empty path, which points at a property whose name is empty.
            $violations[] = new Violation(
                $path === [] ? '' : JsonPointer::pathToString($path),
                $this->formatter->formatErrorMessage($error),
            );

            return;
        }

        foreach ($subErrors as $subError) {
            $this->flatten($subError, $violations);
        }
    }
}
