<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Schema;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Helper;
use Opis\JsonSchema\JsonPointer;
use Opis\JsonSchema\Schema;
use stdClass;
use Throwable;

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
     * The reason a declared document cannot judge a value, or null when it can.
     *
     * The schema library parses a keyword the first time a schema judges something, so
     * a document holding a keyword it refuses — a "type" of 7, say — compiles without a
     * word and then throws on the first write. Judging a probe value here brings that
     * refusal forward, to where whoever declared the document can still be refused.
     * The document is compiled under a name of its own so nothing it is registered
     * under collides with the name the real writes use.
     */
    public function refusalOf(stdClass $document, string $name): ?string
    {
        try {
            $probe = $name . '-' . bin2hex(random_bytes(6));
            $this->validate(null, $this->loader->compileInline(clone $document, $probe));
        } catch (Throwable $refusal) {
            return $refusal->getMessage();
        }

        return null;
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
     * The property names an additionalProperties failure names, or none for any other
     * keyword. Opis reports them as the keyword's own arguments, so this reads data
     * rather than the formatted sentence.
     *
     * @return list<string>
     */
    private function unexpectedProperties(ValidationError $error): array
    {
        $named = $error->args()['properties'] ?? [];

        // Opis types its arguments as mixed, and for this keyword it always sets a list of
        // names. The type check only narrows that for the analyser, so it shares the one
        // refusal below instead of standing as a branch of its own.
        if ($error->keyword() !== 'additionalProperties' || !is_array($named)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (mixed $name): string => is_string($name) ? $name : '', $named),
            static fn (string $name): bool => $name !== '',
        ));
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
            $message = $this->formatter->formatErrorMessage($error);

            // additionalProperties fails on the object, not on the property, so the
            // violation would arrive with the object's pointer and the offending name
            // only inside the sentence. A caller branching on paths could not act on
            // that, so each named property gets its own violation at its own pointer.
            // The names come from the keyword's arguments, not from the message.
            foreach ($this->unexpectedProperties($error) as $property) {
                $violations[] = new Violation(
                    JsonPointer::pathToString([...$path, $property]),
                    $message,
                );
            }

            if ($this->unexpectedProperties($error) !== []) {
                return;
            }

            // RFC 6901: the whole document is the empty string. pathToString returns
            // "/" for an empty path, which points at a property whose name is empty.
            $violations[] = new Violation(
                $path === [] ? '' : JsonPointer::pathToString($path),
                $message,
            );

            return;
        }

        foreach ($subErrors as $subError) {
            $this->flatten($subError, $violations);
        }
    }
}
