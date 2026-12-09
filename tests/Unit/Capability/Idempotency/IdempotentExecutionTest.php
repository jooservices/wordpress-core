<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Idempotency;

use JOOservices\Core\Capability\Contract\AbilityExposure;
use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Contract\CapabilityHandlerReference;
use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Contract\ExposureFlags;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SchemaReference;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Contract\TransactionMode;
use JOOservices\Core\Capability\Idempotency\IdempotencyFingerprint;
use JOOservices\Core\Capability\Idempotency\IdempotentExecution;
use JOOservices\Core\Capability\Idempotency\RecordedOutcome;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Capability\Pipeline\PipelineContext;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Persistence\Repository\IdempotencyRepository;
use JOOservices\Core\Tests\Unit\Fixtures\ArrayCache;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A retried write, answered once.
 *
 * The question every test here asks is how many times the effect ran: a replay that
 * answered the recorded result is a call count of one, and a refusal that let the write
 * through would be two.
 */
final class IdempotentExecutionTest extends TestCase
{
    private const KEY = 'retry-7f3a';

    /** Any window will do here; what matters is that the claim is given this one. */
    private const WINDOW = 604800;

    private ScriptedDatabase $database;

    private CallerUnderWay $caller;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->caller = new CallerUnderWay();
        $this->caller->is(Actor::authenticated(7, Mechanism::COOKIE));
    }

    public function testAReadIsNeitherClaimedNorRecorded(): void
    {
        // A read changes nothing, so running it again answers the same thing: recording
        // it would only fill the table.
        $execution = new RecordingExecution(PipelineResponse::success(['value' => 'read']));

        $response = $this->stage($execution)->process($this->context(SideEffectClass::PURE));

        self::assertSame(['value' => 'read'], $response->body);
        self::assertSame(1, $execution->calls);
        self::assertSame([], $this->database->statements);
    }

    public function testAWriteWithNoKeyRunsAsItAlwaysDid(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context(idempotencyKey: null));

        self::assertSame(['saved' => true], $response->body);
        self::assertSame(1, $execution->calls);
        self::assertSame([], $this->database->statements);
    }

    public function testAnEmptyKeyIsTheSameAsNone(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context(idempotencyKey: ''));

        self::assertSame(['saved' => true], $response->body);
        self::assertSame([], $this->database->statements);
    }

    public function testACapabilityThatRequiresAKeyIsRefusedWithoutOne(): void
    {
        // The contract says a retry of this write must be answerable, which it is not
        // without a key: letting it run would be the duplicate the rule exists to stop.
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context(
            rule: IdempotencyRule::KEY_REQUIRED,
            idempotencyKey: null,
        ));

        self::assertSame('joos.idempotency.key_required', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAKeyLongerThanTheColumnIsRefusedRatherThanTruncated(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context(
            idempotencyKey: str_repeat('k', 129),
        ));

        self::assertSame('joos.idempotency.key_invalid', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAKeyOfExactlyTheColumnWidthIsHonoured(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context(
            idempotencyKey: str_repeat('k', 128),
        ));

        self::assertNull($response->problemCode);
        self::assertSame(1, $execution->calls);
    }

    public function testAC1TheFirstAttemptRecordsWhatItAnsweredUnderItsKey(): void
    {
        $execution = new RecordingExecution(PipelineResponse::success(['role' => 'editor']));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame(['role' => 'editor'], $response->body);
        self::assertSame(1, $execution->calls);

        $completed = $this->arguments('UPDATE');

        self::assertSame(
            ['body' => ['role' => 'editor'], 'problem' => null, 'fields' => []],
            json_decode((string) $completed[1], true),
        );
        self::assertSame(200, $completed[2]);
        self::assertSame('user:7', $completed[3]);
        self::assertSame(self::KEY, $completed[4]);
    }

    public function testAC1ARepeatOfTheKeyAnswersTheRecordWithoutRunningTheEffect(): void
    {
        $recorded = new RecordedOutcome(['role' => 'editor'], null);
        $this->database->queuedRows = [[
            'request_hash' => $this->fingerprint(),
            'response' => $recorded->toJson(),
            'status_code' => '200',
        ]];
        $execution = new RecordingExecution(PipelineResponse::success(['role' => 'second']));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('{"role":"editor"}', json_encode($response->body));
        self::assertSame(0, $execution->calls);
    }

    public function testAFailedRecordingStillAnswersWhatTheEffectDid(): void
    {
        // The write went through. Answering a fault for it would tell the caller the
        // opposite of what happened. The claim is left standing on purpose, so a retry
        // is refused until the window ends rather than running the effect again.
        // The sequence is the three statements of one attempt: free an expired record,
        // claim the key, record the outcome. Only the last one fails.
        $this->database->affectedSequence = [1, 1, new DatabaseException('The statement failed: down')];
        $execution = new RecordingExecution(PipelineResponse::success(['role' => 'editor']));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('{"role":"editor"}', json_encode($response->body));
        self::assertSame(1, $execution->calls);
        self::assertSame('UPDATE', $this->verb($this->lastStatement()));
    }

    public function testARecordedRefusalIsReplayedWithItsFieldErrors(): void
    {
        // Retrying an invalid request does not make it valid, so the refusal the caller
        // was given the first time is the answer it gets again.
        $recorded = new RecordedOutcome(
            null,
            'joos.validation_failed',
            [new FieldError('/key', 'invalid', 'Unknown key.')],
        );
        $this->database->queuedRows = [[
            'request_hash' => $this->fingerprint(),
            'response' => $recorded->toJson(),
            'status_code' => '422',
        ]];
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.validation_failed', $response->problemCode);
        self::assertSame('/key', $response->fieldErrors[0]->path());
        self::assertSame('Unknown key.', $response->fieldErrors[0]->message());
        self::assertSame(0, $execution->calls);
    }

    public function testAC2TheSameKeyWithAnotherRequestIsRefusedRatherThanAnswered(): void
    {
        // Answering the first result for a request nobody made would be worse than
        // refusing: the caller reused a key it had already spent.
        $this->database->queuedRows = [[
            'request_hash' => 'the fingerprint of another request',
            'response' => (new RecordedOutcome(['role' => 'editor'], null))->toJson(),
            'status_code' => '200',
        ]];
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.conflict', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAC3AKeyWhoseFirstAttemptHasNotAnsweredIsRefusedForNow(): void
    {
        $this->database->queuedRows = [[
            'request_hash' => $this->fingerprint(),
            'response' => null,
            'status_code' => null,
        ]];
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.idempotency.in_progress', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAC3AClaimAnotherAttemptWonDoesNotRunTheEffectAgain(): void
    {
        // Two attempts read no record and race to insert. The unique key lets one win;
        // the other learns it lost here rather than running the write a second time.
        $this->database->affected = 0;
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.idempotency.in_progress', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testARecordCoreCannotReadIsNotAnsweredAsAnOutcome(): void
    {
        $this->database->queuedRows = [[
            'request_hash' => $this->fingerprint(),
            'response' => 'not the envelope this class writes',
            'status_code' => '200',
        ]];
        $execution = new RecordingExecution(PipelineResponse::success(['saved' => true]));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.internal', $response->problemCode);
        self::assertSame(0, $execution->calls);
    }

    public function testAFailureOfOursGivesTheKeyUpAgain(): void
    {
        // The caller has to be able to retry what never finished, so a claim nothing
        // completed is removed instead of refusing every retry until it expires.
        $execution = new RecordingExecution(PipelineResponse::refusal('joos.internal'));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.internal', $response->problemCode);
        self::assertSame('DELETE', $this->verb($this->lastStatement()));
        self::assertSame(['wp_joos_idempotency', 'user:7', self::KEY], $this->lastStatement()[1]);
    }

    public function testAThrowGivesTheKeyUpAndStillEscapes(): void
    {
        $execution = new RecordingExecution(failure: new ProblemException('joos.internal'));

        try {
            $this->stage($execution)->process($this->context());
            self::fail('The failure of the execution stage was swallowed.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }

        self::assertSame('DELETE', $this->verb($this->lastStatement()));
    }

    public function testAnExecutionThatStoodAsideIsAFaultAndGivesTheKeyUp(): void
    {
        $response = $this->stage(new RecordingExecution())->process($this->context());

        self::assertSame('joos.internal', $response->problemCode);
        self::assertSame('DELETE', $this->verb($this->lastStatement()));
    }

    public function testACallerRefusalIsRecordedSoTheRetryIsAnsweredFromIt(): void
    {
        $execution = new RecordingExecution(PipelineResponse::refusal('joos.not_found'));

        $response = $this->stage($execution)->process($this->context());

        self::assertSame('joos.not_found', $response->problemCode);
        self::assertSame(404, $this->arguments('UPDATE')[2]);
    }

    public function testTheKeyOfOneCallerIsNotTheKeyOfAnother(): void
    {
        // A key is the caller's own handle on its attempt: two callers that choose the
        // same one are answering for two different requests.
        $this->caller->is(Actor::authenticated(9, Mechanism::COOKIE));

        $this->stage(new RecordingExecution(PipelineResponse::success(['saved' => true])))
            ->process($this->context());

        self::assertSame('user:9', $this->arguments('INSERT')[1]);
    }

    public function testADispatchWithNoCallerIsScopedToNobody(): void
    {
        // Authentication runs before this stage, so no actor means the chain skipped it.
        // The record still belongs to somebody rather than to every caller at once.
        $this->stage(new RecordingExecution(PipelineResponse::success(['saved' => true])), new CallerUnderWay())
            ->process($this->context());

        self::assertSame('user:0', $this->arguments('INSERT')[1]);
    }

    public function testAC4TheRecordIsKeptForTheWindowTheSiteDeclares(): void
    {
        // The row and the record expire together: a retry is never answered by a row the
        // retention sweep has already removed, so the claim carries the site's window.
        $this->stage(new RecordingExecution(PipelineResponse::success(['saved' => true])))
            ->process($this->context());

        self::assertSame(self::WINDOW, $this->arguments('INSERT')[4]);
    }

    private function stage(RecordingExecution $execution, ?CallerUnderWay $caller = null): IdempotentExecution
    {
        return new IdempotentExecution(
            $execution,
            new IdempotencyRepository($this->database, new ArrayCache()),
            $caller ?? $this->caller,
            new FixedWindow(self::WINDOW),
        );
    }

    private function context(
        SideEffectClass $effect = SideEffectClass::LOCAL_WRITE,
        IdempotencyRule $rule = IdempotencyRule::IDEMPOTENT,
        ?string $idempotencyKey = self::KEY,
    ): PipelineContext {
        return new PipelineContext(
            $this->contract($effect, $rule),
            ['role' => 'editor'],
            'request-1',
            null,
            $idempotencyKey,
        );
    }

    private function contract(SideEffectClass $effect, IdempotencyRule $rule): CapabilityContract
    {
        return new CapabilityContract(
            CapabilityKey::fromString('role.create@v1'),
            new CapabilityHandlerReference('role.create'),
            new SchemaReference('input.json'),
            new SchemaReference('output.json'),
            new PolicyRequirement('manage_options'),
            $effect,
            TransactionMode::NONE,
            $rule,
            new ExposureFlags(true, new AbilityExposure(false, false), true),
        );
    }

    private function fingerprint(): string
    {
        return IdempotencyFingerprint::of(CapabilityKey::fromString('role.create@v1'), ['role' => 'editor']);
    }

    /**
     * The arguments of the first statement whose verb is this one.
     *
     * @return list<int|string>
     */
    private function arguments(string $verb): array
    {
        foreach ($this->database->statements as $statement) {
            if ($this->verb($statement) === $verb) {
                /** @var list<int|string> $arguments */
                $arguments = $statement[1];

                return $arguments;
            }
        }

        self::fail('No ' . $verb . ' statement was issued.');
    }

    /**
     * @return array{0: string, 1: list<int|string>}
     */
    private function lastStatement(): array
    {
        $statements = $this->database->statements;
        $last = end($statements);

        self::assertIsArray($last);

        /** @var array{0: string, 1: list<int|string>} $last */
        return $last;
    }

    /**
     * @param array{0: string, 1: list<int|string>} $statement
     */
    private function verb(array $statement): string
    {
        return strtoupper(strtok(trim($statement[0]), ' ') ?: '');
    }
}
