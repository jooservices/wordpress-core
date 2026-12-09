<?php

declare(strict_types=1);

namespace JOOservices\Core\Http\Problem;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use Throwable;

/**
 * Turns any failure into a problem document without leaking. Title, status and detail
 * always come from the catalogue, never from the throwable's message, class, file or
 * trace, so SQL, paths, stack traces and upstream bodies cannot reach the response.
 * A throwable that is not a ProblemException is joos.internal.
 *
 * What the caller supplied can still reach the document: the request path carries the
 * query string, and a field error names the member that failed. Both go through the
 * redactor, because a problem document is shown to the caller and copied into bug
 * reports, which is the last place a credential should surface.
 */
final readonly class ProblemRenderer
{
    public function __construct(private Redactor $redactor = new Redactor())
    {
    }

    /**
     * @param string $instance the request path, supplied by the transport
     */
    public function render(Throwable $failure, string $instance): Problem
    {
        $known = $failure instanceof ProblemException;
        $code = $known ? $failure->problemCode() : 'joos.internal';
        $entry = Catalogue::entry($code);

        return new Problem(
            $code,
            $entry['title'],
            $entry['status'],
            $entry['detail'],
            $this->redactor->redactUrl($instance),
            $known ? $this->redactErrors($failure->fieldErrors()) : [],
            $known ? $failure->retryAfter() : null,
        );
    }

    /**
     * @param list<FieldError> $errors
     * @return list<FieldError>
     */
    private function redactErrors(array $errors): array
    {
        return array_map(
            fn (FieldError $error): FieldError => new FieldError(
                $error->path(),
                $error->code(),
                $this->redactor->redactText($error->message()),
            ),
            $errors,
        );
    }
}
