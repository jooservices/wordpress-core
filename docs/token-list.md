# Listing the tokens that were handed out: `token.list@v1`

A token can be issued and revoked, and until this read existed it could not be seen: an operator who lost an
identifier could not revoke the right row, and the tokens screen could not be built. `token.list@v1` answers
what was handed out.

| | |
|---|---|
| Policy | `read`, which every account holds. Whose tokens are shown is decided in the handler, see below |
| Side effect | `PURE` |
| Order | newest first, by the token's own id |
| Paging | by cursor, 20 rows by default and 100 at most. The cursor carries the id of the last row answered, and the next page is the rows with a smaller id, so a token issued during a walk never shifts the rows still to come |
| Exposure | REST and WP-CLI. Not an ability: a tool that enumerates credentials is not one to put in front of a model, which is the reason `token.issue@v1` and `token.revoke@v1` are not abilities either |

## Whose tokens

A caller sees the tokens of its own account. A caller that may manage the site (`manage_options`, the right
issuing and revoking ask for) sees every account's, which is what lets it take back a token issued for an
account that is no longer trusted.

The contract asks only for `read` and the handler narrows the answer, because the policy stage runs before the
handler and a contract that required `manage_options` would refuse the very caller this read is for. A caller
that proved nothing is refused before anything is read: it is account 0, and account 0 is what switches the
narrowing off in the repository, so `TokenRepository::page()` also refuses an account below 1 rather than read
it as "every account".

## What a row answers

| Member | Meaning |
|---|---|
| `id` | what a revocation names, as `token.issue@v1` answered it |
| `label` | what the issuer called the token |
| `account_id` | the account the token acts as |
| `capabilities` | the capability keys the token may run, or `null` when the stored scope cannot be read. An unreadable scope is not an empty one: an empty scope would be a token that may do nothing |
| `expires_at` | when it stops working, in UTC, or `null` when it does not expire |
| `last_used_at` | when it last authenticated a request, or `null` when it never has |
| `created_at` | when it was issued |
| `revoked_at` | when it was revoked, or `null` while it is not |
| `revoked` | `true` exactly when `revoked_at` is set |

A revoked token is still listed, with the time it was revoked: the screen shows what was handed out, not only
what still works.

## Neither the token nor its hash

Only the hash of a token is stored, and the hash is what authenticates it, so it must never leave the site.
Three things keep it out, each independent of the others: the repository's statement does not select the
column; the handler builds each row member by member, so a column added to the table later is not answered
until someone decides it should be; and `tests/Integration/TokenListTest.php` issues a token, lists it and
searches the raw response for the plaintext and for its sha256. The stored row is read as well, to show that
the hash exists and a scan that found nothing proves the list left it out.

## Out of scope

Issuing and revoking, which exist, and changing a token's scope after it was issued.
