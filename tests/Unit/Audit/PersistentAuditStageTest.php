<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Audit;

use JOOservices\Core\Audit\AuditLog;
use JOOservices\Core\Audit\PersistentAuditStage;
use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Persistence\Repository\AuditRepository;
use JOOservices\Core\Tests\Unit\Capability\Pipeline\IdentityFixtures;
use PHPUnit\Framework\TestCase;

final class PersistentAuditStageTest extends TestCase
{
    public function testASuccessfulDispatchIsWrittenWithItsActorRequestIdAndDuration(): void
    {
        $database = new RecordingAuditDatabase();
        $actors = new ResolvedActors();
        $context = IdentityFixtures::context('manage_options');
        $actors->remember($context, Actor::authenticated(7, Mechanism::COOKIE));

        $this->stage($database, $actors)->record($context, PipelineResponse::success(['ok' => true]), 4500);

        self::assertCount(1, $database->writes);
        [$actor, $capability, $result, $requestId, $duration] = $database->writes[0];
        self::assertSame('cookie:7', $actor);
        self::assertSame('profile.get@v1', $capability);
        self::assertSame('ok', $result);
        self::assertSame(IdentityFixtures::REQUEST_ID, $requestId);
        // The pipeline measures microseconds and the column holds milliseconds.
        self::assertSame(4, $duration);
    }

    public function testARefusalIsWrittenUnderItsProblemCode(): void
    {
        $database = new RecordingAuditDatabase();
        $actors = new ResolvedActors();
        $context = IdentityFixtures::context('manage_options');

        $this->stage($database, $actors)->record($context, PipelineResponse::refusal('joos.forbidden'), 10);

        self::assertSame('joos.forbidden', $database->writes[0][2]);
        // No actor was resolved, which is not the same as the anonymous caller.
        self::assertSame('unresolved', $database->writes[0][0]);
    }

    public function testTheInputIsStoredAsContextWithItsSecretsRemoved(): void
    {
        $database = new RecordingAuditDatabase();
        $context = new PipelineContext(
            IdentityFixtures::contract('manage_options'),
            ['key' => 'blogname', 'api_key' => 'abc123'],
            'request-1',
        );

        $this->stage($database, new ResolvedActors())->record($context, PipelineResponse::success(null), 1);

        $stored = $database->writes[0][5];
        self::assertIsString($stored);
        self::assertStringContainsString('blogname', $stored);
        self::assertStringNotContainsString('abc123', $stored);
        self::assertStringContainsString(Redactor::PLACEHOLDER, $stored);
    }

    public function testAnInputThatCannotBeEncodedIsRecordedAsNoContextRatherThanABrokenRow(): void
    {
        $database = new RecordingAuditDatabase();
        $context = new PipelineContext(
            IdentityFixtures::contract('manage_options'),
            fopen('php://memory', 'r'),
            'request-1',
        );

        $this->stage($database, new ResolvedActors())->record($context, PipelineResponse::success(null), 1);

        self::assertSame('', $database->writes[0][5]);
    }

    public function testAFailedWriteIsLoggedAndNeverRaised(): void
    {
        // A capability that did its work and answered has succeeded whether or not the
        // row landed; raising here would turn a full audit table into an outage.
        $database = new RecordingAuditDatabase(new DatabaseException('the table is locked'));
        $log = new RecordingAuditLog();
        $context = IdentityFixtures::context('manage_options');

        $this->stage($database, new ResolvedActors(), $log)
            ->record($context, PipelineResponse::success(null), 1);

        self::assertCount(1, $log->messages);
        self::assertStringContainsString('profile.get@v1', $log->messages[0]);
        self::assertStringContainsString('the table is locked', $log->messages[0]);
    }

    public function testASecretInsideTheFailureMessageIsNotLogged(): void
    {
        $database = new RecordingAuditDatabase(
            new DatabaseException('the statement sent Authorization: Bearer abc.def'),
        );
        $log = new RecordingAuditLog();

        $this->stage($database, new ResolvedActors(), $log)
            ->record(IdentityFixtures::context('manage_options'), PipelineResponse::success(null), 1);

        self::assertStringNotContainsString('Bearer abc.def', $log->messages[0]);
        self::assertStringContainsString(Redactor::PLACEHOLDER, $log->messages[0]);
    }

    private function stage(
        RecordingAuditDatabase $database,
        ResolvedActors $actors,
        ?RecordingAuditLog $log = null,
    ): PersistentAuditStage {
        return new PersistentAuditStage(
            new AuditRepository($database),
            $actors,
            new Redactor(),
            $log ?? new RecordingAuditLog(),
        );
    }
}
