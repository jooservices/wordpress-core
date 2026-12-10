<?php

declare(strict_types=1);

namespace JOOservices\Core\Tokens;

use JOOservices\Core\Capability\Contract\CapabilityHandler;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Pagination\PageRequest;
use JOOservices\Core\Capability\Pagination\PagedExecution;
use JOOservices\Core\Capability\Pipeline\CallerUnderWay;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\PolicyAuthority;
use JOOservices\Core\Identity\TokenScope;
use JOOservices\Core\Persistence\Repository\TokenRepository;

/**
 * token.list@v1: show what was handed out.
 *
 * An operator who lost an identifier cannot revoke the right row, and a screen cannot
 * list tokens it cannot read. The answer never carries the token or its hash: the
 * repository does not select the hash, and each row is rebuilt member by member here, so
 * a column added to the table later is not answered until someone decides it should be.
 *
 * Whose tokens depends on who asks. Every account may see its own, and the contract
 * asks only for read because a contract that required manage_options would refuse the
 * very caller this is for: the policy stage runs before the handler. A caller who may
 * manage the site sees every account's, which is what lets it take back a token issued
 * for an account that is no longer trusted.
 */
final readonly class TokenListHandler implements CapabilityHandler
{
    /** What lets a caller see tokens that are not its own, as it lets it issue and revoke them. */
    private const ALL_ACCOUNTS_POLICY = 'manage_options';

    public function __construct(
        private TokenRepository $tokens,
        private CallerUnderWay $caller,
        private PolicyAuthority $authority,
    ) {
    }

    public function handle(mixed $input): mixed
    {
        $actor = $this->caller->actor();

        // Account 0 is what switches the narrowing off in the repository, and an
        // anonymous caller is account 0. A caller that proved nothing is refused before
        // anything is read, not narrowed to an account that does not exist.
        if ($actor === null || $actor->isAnonymous()) {
            throw new ProblemException('joos.forbidden');
        }

        $request = PageRequest::from($input);
        // One row more than the page: it is never answered, it only proves the walk is
        // not over, which costs no second query on a table that grows with every token.
        $rows = $this->tokens->page($this->accountFor($actor), $request->afterRowId(), $request->limit + 1);
        $items = [];

        $last = 0;

        foreach (array_slice($rows, 0, $request->limit) as $row) {
            $answered = self::item($row);
            $items[] = $answered;
            $last = $answered['id'];
        }

        return [
            PagedExecution::ITEMS => $items,
            // The id of the last row answered (the page is never empty when there is more
            // to read, because its size is at least one), or null when the page already
            // holds the rest. The paging layer turns that into the cursor.
            PagedExecution::NEXT => count($rows) > $request->limit ? (string) $last : null,
        ];
    }

    /**
     * The account the answer is limited to, or null for every account.
     */
    private function accountFor(Actor $actor): ?int
    {
        return $this->authority->permits($actor, new PolicyRequirement(self::ALL_ACCOUNTS_POLICY))
            ? null
            : $actor->id;
    }

    /**
     * One token as the answer carries it. A row the site wrote without a column is still
     * listed: a page that failed on one odd row would hide every other token on it.
     *
     * @param array<string, string|null> $row
     * @return array{
     *     id: int,
     *     label: string,
     *     account_id: int,
     *     capabilities: list<string>|null,
     *     expires_at: string|null,
     *     last_used_at: string|null,
     *     created_at: string,
     *     revoked_at: string|null,
     *     revoked: bool
     * }
     */
    private static function item(array $row): array
    {
        $revokedAt = self::textOrNothing($row['revoked_at'] ?? null);

        return [
            'id' => (int) ($row['id'] ?? 0),
            'label' => $row['label'] ?? '',
            'account_id' => (int) ($row['account_id'] ?? 0),
            'capabilities' => self::capabilities($row['scopes'] ?? null),
            'expires_at' => self::textOrNothing($row['expires_at'] ?? null),
            'last_used_at' => self::textOrNothing($row['last_used_at'] ?? null),
            'created_at' => $row['created_at'] ?? '',
            'revoked_at' => $revokedAt,
            'revoked' => $revokedAt !== null,
        ];
    }

    /**
     * The capability keys of a stored scope, or null when the row holds something else.
     * An unreadable scope is not an empty one: an empty scope would be a token that may
     * do nothing, and answering that for a row that could not be read would turn a
     * storage fault into a silent statement.
     *
     * @return list<string>|null
     */
    private static function capabilities(?string $stored): ?array
    {
        if ($stored === null) {
            return null;
        }

        return TokenScope::fromJson($stored)?->capabilities;
    }

    private static function textOrNothing(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $value;
    }
}
