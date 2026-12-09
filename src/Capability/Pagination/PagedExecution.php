<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Pagination;

use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\ProblemException;

/**
 * Turns a cursor into a position before a list capability runs, and the position it
 * stopped at back into a cursor afterwards.
 *
 * It wraps the execution stage rather than sitting beside it, because paging is two
 * halves of one thing and a stage can only answer or stand aside. A capability that
 * declares no pagination is passed straight through, so this costs nothing for the
 * operations that answer whole.
 *
 * The handler never sees a cursor and never builds one: it is given a key to start
 * after and a number of rows, and it answers the rows and the key it stopped at.
 */
final readonly class PagedExecution implements ExecutionStage
{
    public const AFTER = 'after';

    public const LIMIT = 'limit';

    public const ITEMS = 'items';

    public const NEXT = 'next';

    public function __construct(
        private ExecutionStage $execution,
        private CursorSigner $signer,
    ) {
    }

    public function process(PipelineContext $context): PipelineResponse
    {
        $pagination = $context->capability->pagination;

        if ($pagination === null) {
            return self::answered($this->execution->process($context));
        }

        $input = self::members($context->input);
        $binding = self::binding($context);
        $response = self::answered($this->execution->process(new PipelineContext(
            $context->capability,
            [
                ...$input,
                self::AFTER => self::after($input, $this->signer, $binding),
                self::LIMIT => $pagination->size(self::requestedSize($input)),
            ],
            $context->requestId,
        )));

        return $response->problemCode === null
            ? PipelineResponse::success($this->withCursor($response->body, $binding))
            : $response;
    }

    /**
     * The execution stage is the last one, so standing aside is not an answer: a chain
     * that produced nothing is a fault, and saying so here keeps it from being reported
     * as a success with an empty body.
     */
    private static function answered(?PipelineResponse $response): PipelineResponse
    {
        return $response ?? PipelineResponse::refusal('joos.internal');
    }

    /**
     * The input as named members. Anything else was refused by validation long before
     * this, so it carries no paging members either.
     *
     * @return array<string, mixed>
     */
    private static function members(mixed $input): array
    {
        if (!is_array($input)) {
            return [];
        }

        $members = [];

        foreach ($input as $name => $value) {
            $members[(string) $name] = $value;
        }

        return $members;
    }

    /**
     * What a cursor is tied to: this capability and the rest of this request.
     *
     * A cursor carries a position in one list. Replayed against another capability, or
     * against the same one asked a different question, that position means something
     * else, so the binding covers everything except the paging members themselves.
     */
    private static function binding(PipelineContext $context): string
    {
        $input = self::members($context->input);
        unset($input['cursor'], $input['pageSize']);
        ksort($input);

        return $context->capability->key->toString() . "\0" . (string) json_encode($input);
    }

    /**
     * @param array<string, mixed> $input
     */
    private static function after(array $input, CursorSigner $signer, string $binding): ?string
    {
        $cursor = $input['cursor'] ?? null;

        if ($cursor === null) {
            return null;
        }

        if (!is_string($cursor) || $cursor === '') {
            throw new ProblemException('joos.cursor.invalid');
        }

        return Cursor::decode($cursor, $signer, $binding)->after;
    }

    /**
     * The page size the caller asked for, or null when it did not ask.
     *
     * A caller that builds the input itself sends an integer. A query string and a
     * command flag both send the same number as text. Text that is one integer is
     * that integer; anything else was not a size, so the declared default applies
     * instead of a guess at what was meant.
     *
     * @param array<string, mixed> $input
     */
    private static function requestedSize(array $input): ?int
    {
        $size = $input['pageSize'] ?? null;

        if (is_int($size)) {
            return $size;
        }

        if (!is_string($size)) {
            return null;
        }

        $parsed = filter_var($size, FILTER_VALIDATE_INT);

        return is_int($parsed) ? $parsed : null;
    }

    /**
     * Replaces the key the handler stopped at with the cursor the caller is given. The
     * member keeps its name and its type, so the output schema describes one shape and
     * the caller never sees a raw key.
     *
     * Every position the handler reports is carried, the empty string included: a row
     * whose key is empty is still a row, and reading its position as "there is no next
     * page" would end the walk there and hide every row after it. Only null says a page
     * was the last one, which is the one thing a handler cannot express as a position.
     */
    private function withCursor(mixed $body, string $binding): mixed
    {
        if (!is_array($body) || !array_key_exists(self::NEXT, $body)) {
            return $body;
        }

        $next = $body[self::NEXT];
        $body[self::NEXT] = is_string($next)
            ? (new Cursor($next))->encode($this->signer, $binding)
            : null;

        return $body;
    }
}
