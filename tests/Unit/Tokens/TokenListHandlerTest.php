<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tokens;

use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Persistence\Repository\TokenRepository;
use JOOservices\Core\Tests\Unit\Persistence\Repository\ScriptedDatabase;
use JOOservices\Core\Tokens\TokenCapabilities;
use JOOservices\Core\Tokens\TokenListHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * token.list@v1 shows what was handed out: each token's identifier, label, scope, expiry,
 * last use and revocation, never the token and never its hash.
 */
final class TokenListHandlerTest extends TestCase
{
    private ScriptedDatabase $database;

    private CallerUnderWay $caller;

    /** @var list<string> the policies the caller was asked about */
    private array $asked = [];

    private bool $mayManage = false;

    protected function setUp(): void
    {
        $this->database = new ScriptedDatabase();
        $this->caller = new CallerUnderWay();
        $this->caller->is(Actor::authenticated(7, Mechanism::COOKIE));
    }

    public function testAC1ATokenIsAnsweredWithEveryMemberTheTokensScreenShows(): void
    {
        $this->database->queuedRows = [$this->row(3)];

        $answer = $this->handler()->handle($this->page());

        self::assertSame([
            PagedExecution::ITEMS => [[
                'id' => 3,
                'label' => 'Build bot',
                'account_id' => 7,
                'capabilities' => ['settings.get@v1', 'settings.list@v1'],
                'expires_at' => '2027-01-01 00:00:00',
                'last_used_at' => '2026-12-09 10:00:00',
                'created_at' => '2026-12-01 08:00:00',
                'revoked_at' => null,
                'revoked' => false,
            ]],
            PagedExecution::NEXT => null,
        ], $answer);
    }

    public function testAC2NeitherTheTokenNorItsHashIsEverAskedForOrAnswered(): void
    {
        // Even if a row carried the hash — a repository that selected it by mistake —
        // the answer is built member by member, so it cannot travel.
        $row = $this->row(3);
        $row['token_hash'] = hash('sha256', 'the-plain-token');
        $row['token'] = 'the-plain-token';
        $this->database->queuedRows = [$row];

        $answer = $this->handler()->handle($this->page());

        $encoded = (string) json_encode($answer);
        self::assertStringNotContainsString(hash('sha256', 'the-plain-token'), $encoded);
        self::assertStringNotContainsString('the-plain-token', $encoded);
        self::assertStringNotContainsString('token_hash', $encoded);
        self::assertStringNotContainsString('token_hash', $this->database->statements[0][0]);
    }

    public function testAC3ACallerWhoMayNotManageTheSiteSeesOnlyItsOwnAccount(): void
    {
        $this->mayManage = false;

        $this->handler()->handle($this->page());

        // Account 7 is the caller, and it is the only account the statement asks for.
        self::assertSame(['wp_joos_tokens', 0, 0, 7, 7, 21], $this->database->statements[0][1]);
        self::assertSame(['manage_options'], $this->asked);
    }

    public function testAC3ACallerWhoMayManageTheSiteSeesEveryAccount(): void
    {
        $this->mayManage = true;

        $this->handler()->handle($this->page());

        self::assertSame(['wp_joos_tokens', 0, 0, 0, 0, 21], $this->database->statements[0][1]);
    }

    public function testAC4ARevokedTokenIsStillListedWithItsRevocationTime(): void
    {
        $this->database->queuedRows = [$this->row(3, revokedAt: '2026-12-09 12:00:00')];

        $answer = $this->handler()->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame('2026-12-09 12:00:00', $first['revoked_at'] ?? null);
        self::assertTrue($first['revoked'] ?? null);
    }

    public function testAC4OneRowMoreThanThePageProvesThereIsAnotherAndNamesWhereItStarts(): void
    {
        $this->database->queuedRows = [$this->row(30), $this->row(29), $this->row(28)];

        $answer = $this->handler()->handle($this->page(limit: 2));

        self::assertIsArray($answer);
        self::assertSame([30, 29], $this->ids($answer));
        self::assertSame('29', $answer[PagedExecution::NEXT] ?? null);
        self::assertSame(3, $this->database->statements[0][1][5]);
    }

    public function testAC4TheLastPageSaysSoWithNull(): void
    {
        $this->database->queuedRows = [$this->row(2), $this->row(1)];

        $answer = $this->handler()->handle($this->page(limit: 2));

        self::assertIsArray($answer);
        self::assertSame([2, 1], $this->ids($answer));
        self::assertNull($answer[PagedExecution::NEXT]);
    }

    public function testAC4ThePageStartsBelowTheRowTheCursorStoppedAt(): void
    {
        $this->handler()->handle($this->page(after: '29'));

        self::assertSame(['wp_joos_tokens', 29, 29, 7, 7, 21], $this->database->statements[0][1]);
    }

    public function testAScopeTheSiteCannotReadIsNullAndNotAnEmptyScope(): void
    {
        $this->database->queuedRows = [
            $this->row(3, scopes: '{not json'),
            $this->row(2, scopes: '[]'),
            $this->row(1, scopes: '[7]'),
        ];

        $answer = $this->handler()->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $scopes = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            self::assertArrayHasKey('capabilities', $item);
            $scopes[] = $item['capabilities'];
        }

        // An empty scope would be a token that may do nothing, which is not what an
        // unreadable row means.
        self::assertSame([null, null, null], $scopes);
    }

    public function testATimestampTheSiteStoredAsEmptyTextIsAnsweredAsNothing(): void
    {
        // A column that holds an empty string is as good as one that holds nothing: a
        // token that never expires has no expiry, and revoked is true only when a time
        // is there to show.
        $row = $this->row(3);
        $row['expires_at'] = '';
        $row['last_used_at'] = '';
        $row['revoked_at'] = '';
        $this->database->queuedRows = [$row];

        $answer = $this->handler()->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);

        foreach (['expires_at', 'last_used_at', 'revoked_at'] as $member) {
            self::assertArrayHasKey($member, $first);
            self::assertNull($first[$member]);
        }

        self::assertFalse($first['revoked'] ?? null);
    }

    public function testARowWithMissingColumnsIsStillListed(): void
    {
        $this->database->queuedRows = [['id' => '5', 'account_id' => '7']];

        $answer = $this->handler()->handle($this->page());

        self::assertIsArray($answer);
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $first = $items[0] ?? null;
        self::assertIsArray($first);
        self::assertSame(5, $first['id'] ?? null);
        self::assertSame('', $first['label'] ?? null);
        self::assertSame('', $first['created_at'] ?? null);
        self::assertFalse($first['revoked'] ?? null);
    }

    public function testAnAnonymousCallerOrOneNotResolvedIsRefusedBeforeAnythingIsRead(): void
    {
        foreach ([Actor::anonymous(), null] as $actor) {
            $caller = new CallerUnderWay();

            if ($actor !== null) {
                $caller->is($actor);
            }

            try {
                $this->handler($caller)->handle($this->page());
                self::fail('A caller with no identity was answered.');
            } catch (ProblemException $refusal) {
                self::assertSame('joos.forbidden', $refusal->problemCode());
            }
        }

        // Account 0 is what switches the narrowing off, so reading anything for it would
        // list every account's tokens to a caller that proved nothing.
        self::assertSame([], $this->database->statements);
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function inputsThePagingLayerWouldNotGive(): array
    {
        return [
            'no members' => [[]],
            'no position' => [[PagedExecution::LIMIT => 10]],
            'a position that is not text' => [[PagedExecution::AFTER => 7, PagedExecution::LIMIT => 10]],
            'a position that is not a row id' => [[PagedExecution::AFTER => 'abc', PagedExecution::LIMIT => 10]],
            'a position of zero' => [[PagedExecution::AFTER => '0', PagedExecution::LIMIT => 10]],
            'no limit' => [[PagedExecution::AFTER => null]],
            'a limit that is not a number' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => '10']],
            'a limit below one' => [[PagedExecution::AFTER => null, PagedExecution::LIMIT => 0]],
        ];
    }

    /**
     * @param array<mixed> $input
     */
    #[DataProvider('inputsThePagingLayerWouldNotGive')]
    public function testADispatchWithoutThePagingLayerIsRefused(array $input): void
    {
        try {
            $this->handler()->handle($input);
            self::fail('The input was accepted.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.internal', $refusal->problemCode());
        }

        self::assertSame([], $this->database->statements);
    }

    public function testAnInputThatIsNotNamedMembersAtAllIsRefused(): void
    {
        $this->expectException(ProblemException::class);
        $this->handler()->handle('not an object');
    }

    public function testTheContractNeedsOnlyReadBecauseTheHandlerNarrowsTheAnswer(): void
    {
        $contracts = TokenCapabilities::contracts();
        $list = null;

        foreach ($contracts as $contract) {
            if ($contract->key->toString() === 'token.list@v1') {
                $list = $contract;
            }
        }

        self::assertNotNull($list);
        self::assertSame(TokenListHandler::class, $list->handler->serviceId);
        // Every account holds read; manage_options here would refuse the very caller
        // this read is for. The issuing and revoking contracts keep manage_options.
        self::assertSame('read', $list->requiredPolicy->name);
        self::assertSame(SideEffectClass::PURE, $list->sideEffectClass);
        self::assertSame(IdempotencyRule::IDEMPOTENT, $list->idempotencyRule);
        self::assertTrue($list->exposure->rest);
        self::assertTrue($list->exposure->wpCli);
        // A tool that enumerates credentials is not one to put in front of a model.
        self::assertFalse($list->exposure->abilities->enabled);
        self::assertNotNull($list->pagination);

        foreach ($contracts as $contract) {
            if ($contract->key->toString() !== 'token.list@v1') {
                self::assertSame('manage_options', $contract->requiredPolicy->name);
            }
        }
    }

    private function handler(?CallerUnderWay $caller = null): TokenListHandler
    {
        $authority = new class ($this) implements PolicyAuthority {
            public function __construct(private readonly TokenListHandlerTest $test)
            {
            }

            public function permits(Actor $actor, PolicyRequirement $requirement): bool
            {
                return $this->test->ask($requirement);
            }
        };

        return new TokenListHandler(new TokenRepository($this->database), $caller ?? $this->caller, $authority);
    }

    /**
     * What the authority answers, recorded so a test can say which policy was asked.
     */
    public function ask(PolicyRequirement $requirement): bool
    {
        $this->asked[] = $requirement->name;

        return $this->mayManage;
    }

    /**
     * @return array<string, mixed>
     */
    private function page(?string $after = null, int $limit = 20): array
    {
        return [PagedExecution::AFTER => $after, PagedExecution::LIMIT => $limit];
    }

    /**
     * @return array<string, string|null>
     */
    private function row(
        int $id,
        ?string $revokedAt = null,
        string $scopes = '["settings.get@v1","settings.list@v1"]',
    ): array {
        return [
            'id' => (string) $id,
            'label' => 'Build bot',
            'account_id' => '7',
            'scopes' => $scopes,
            'expires_at' => '2027-01-01 00:00:00',
            'last_used_at' => '2026-12-09 10:00:00',
            'revoked_at' => $revokedAt,
            'created_at' => '2026-12-01 08:00:00',
        ];
    }

    /**
     * @param array<mixed> $answer
     * @return list<int>
     */
    private function ids(array $answer): array
    {
        $items = $answer[PagedExecution::ITEMS] ?? null;
        self::assertIsArray($items);
        $ids = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            $id = $item['id'] ?? null;
            self::assertIsInt($id);
            $ids[] = $id;
        }

        return $ids;
    }
}
