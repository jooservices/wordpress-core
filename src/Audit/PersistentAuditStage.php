<?php

declare(strict_types=1);

namespace JOOservices\Core\Audit;

use JOOservices\Core\Capability\Pipeline\AuditStage;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use Throwable;

/**
 * Writes one row per dispatch to joos_audit.
 *
 * The input is kept as the row's context so an operator can see what was asked, and it
 * goes through the redactor first: the trail must not become the easiest place on the
 * site to find a password.
 *
 * Nothing here is allowed to fail the request. A capability that did its work and
 * answered has succeeded whether or not the row landed, so a failure to record is
 * reported to the log and swallowed; the alternative turns a full audit table or a
 * locked row into an outage.
 */
final readonly class PersistentAuditStage implements AuditStage
{
    private const SUCCESS = 'ok';

    public function __construct(
        private AuditRepository $audit,
        private ResolvedActors $actors,
        private Redactor $redactor,
        private AuditLog $log,
    ) {
    }

    public function record(PipelineContext $context, PipelineResponse $response, int $microseconds): void
    {
        try {
            $this->audit->append(
                self::actor($this->actors->actorFor($context)),
                $context->capability->key->toString(),
                $response->problemCode ?? self::SUCCESS,
                $context->requestId,
                intdiv($microseconds, 1000),
                $this->context($context->input),
            );
        } catch (Throwable $failure) {
            $this->log->failure($this->redactor->redactText(sprintf(
                'The audit row for %s (request %s) was not written: %s',
                $context->capability->key->toString(),
                $context->requestId,
                $failure->getMessage(),
            )));
        }
    }

    /**
     * The caller as one string. A dispatch that ended before authentication ran has no
     * actor at all, which is not the same as the anonymous caller and is recorded as
     * its own value rather than as user 0.
     */
    private static function actor(?Actor $actor): string
    {
        if ($actor === null) {
            return 'unresolved';
        }

        return $actor->mechanism->value . ':' . $actor->id;
    }

    /**
     * The input as JSON, redacted. Anything that cannot be encoded is recorded as the
     * absence of a context rather than as a broken row.
     */
    private function context(mixed $input): string
    {
        $encoded = json_encode($this->redactor->redact($input));

        return is_string($encoded) ? $encoded : '';
    }
}
