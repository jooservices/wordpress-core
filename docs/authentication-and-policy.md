# Authentication and policy

The first two real stages of the capability pipeline decide who the caller is and what that caller may do.
WordPress stays the authority on both: Core resolves an identity WordPress already supports and asks WordPress
whether it holds a capability. Scoped Core tokens are Phase 2 and are not resolved here.

## The actor

Every request acts as an `Identity\Actor`. A caller who proved nothing is the anonymous actor (id `0`), not a
missing actor, so no later stage handles null. The `Identity\Mechanism` records how the actor was proved:
`application_password`, `cookie` or `anonymous`.

`ActorAuthentication` (the authentication stage) asks the `Identity\ActorResolver` port for the actor and keeps
it in `ResolvedActors`, a `WeakMap` keyed by the dispatch's own `PipelineContext`. The context and the stage ports
are unchanged, one request's actor cannot be read by another, and an entry goes when its context does.

`Adapter\WordPress\Identity\WordPressActorResolver` resolves, in the order WordPress's REST authentication tries:

| Presented | Result |
|-----------|--------|
| `PHP_AUTH_USER` and `PHP_AUTH_PW` that WordPress accepts as an application password | authenticated, `application_password` |
| `PHP_AUTH_USER` that WordPress rejects | `joos.unauthenticated` (401), never anonymous |
| a valid logged-in cookie and a valid `wp_rest` nonce in `X-WP-Nonce` | authenticated, `cookie` |
| a valid cookie and no nonce | anonymous, exactly as WordPress treats it |
| a valid cookie and a nonce that does not verify | `joos.unauthenticated` (401) |
| nothing | anonymous |

Wrong credentials are refused instead of downgraded to anonymous, because a caller who sends a password and gets a
public answer would never learn the password is wrong. The cookie without a nonce is anonymous because that is what
stops another site from acting as a logged-in visitor.

The application-password check runs with `application_password_is_api_request` forced true for that one call,
since WordPress only honours application passwords on its own REST and XML-RPC requests and a capability reaches
Core over any transport. The resolver takes the server array rather than reading `$_SERVER`; the transport owns
where it comes from (`HTTP_AUTHORIZATION` parsing belongs there too).

## Private by default

A capability is private unless its contract declares the reserved policy name `public`
(`Pipeline\PublicAccess::POLICY`). Nothing becomes public by omission, and no WordPress capability carries that name.

- Anonymous actor, private capability: `joos.unauthenticated`, 401, from the authentication stage.
- Authenticated actor lacking the capability: `joos.forbidden`, 403, from the policy stage.

## The policy stage

`PolicyEnforcement` asks the `Identity\PolicyAuthority` port whether the actor holds the capability named by the
contract's `PolicyRequirement`. It reimplements nothing: `WordPressPolicyAuthority` calls `user_can()`, so roles,
plugins that add capabilities and the `user_has_cap` filter keep working. A refusal is `PipelineResponse::refusal`,
which has a null body by construction, and the execution stage never runs, so a 403 carries no part of the result.
Reaching the stage with no recorded actor fails closed with 401.

## Field policy

`CapabilityContract` has a ninth member, `FieldPolicy $fieldPolicy`: a list of `FieldRule` (a top-level output
field name and the `PolicyRequirement` needed to see it). It is a typed value object like the other members, with
a default of `new FieldPolicy()` (no rules) as the last parameter, so existing contracts and the other tickets'
code keep compiling and a capability with no restricted fields says nothing. A field with no rule is visible to
anyone who may call the capability. Two rules for one field are refused when the policy is built.

Fields exist only after the capability has run, which is after the policy stage, so `FieldPolicyExecution`
decorates the `ExecutionStage` and filters its success body: a field whose policy the actor lacks is removed and
the response stays a success. Refusals, a null result and a body that is not a field map pass through unchanged.
Only top-level fields are restricted; nested paths are not part of this ticket.

## The caller inside a handler

Almost no handler needs to know who is calling: the contract names the policy, and the policy stage has already
refused anyone who does not hold it. Granting a capability is the exception, because the question is not "may you
grant" but "may you grant *this*". `Pipeline\CallerUnderWay` carries the resolved actor into the handler for that
case. `ActorAuthentication` is its only writer, and it writes what the resolver returned; a handler must never take
the caller from its input, which is what the caller sent and so can claim anything.

`capability.grant@v1` uses it for the escalation rule: the actor must hold the capability it is handing on, asked of
the same `PolicyAuthority` so that roles, plugins and the `user_has_cap` filter still decide what holding means. A
capability the caller does not hold is refused with `joos.capability.not_held` (403) before anything is written, so
Core cannot be used to raise an account past its own rights. `capability.revoke@v1` is not bounded that way, because
taking a capability away cannot raise anyone. A dispatch with no resolved caller is refused by the same rule.

## Scoped tokens

A caller that is not a person — a service, a deploy script, another site — has no identity WordPress can
give it beyond an application password tied to somebody's account. A scoped token is Core's answer: it acts as
an account, and may run only the capabilities it was issued for.

| | |
|---|---|
| Issued by | `token.issue@v1`, which requires `manage_options` and issues for the caller's own account |
| Answered | once: the plaintext is in the issue response and nowhere else, and only `hash('sha256', …)` of it is stored |
| Presented as | `Authorization: Bearer <token>`, read before an application password or a cookie |
| Scope | a list of capability keys, kept in `joos_tokens.scopes`; a capability outside it is `joos.token.out_of_scope` (403) |
| Policy | the account's own, asked of WordPress as for any other caller: a token narrows access and can never widen it |
| Revoked by | `token.revoke@v1`, naming the identifier the issue answered; a revoked or expired token is `joos.unauthenticated` (401) |
| Delegation | a token issues inside its own scope: a capability it does not hold is `joos.token.out_of_scope` (403), so a token can hand on what it holds and never more |
| Recorded as | the caller's own mechanism and account, as `token:<account>` for every call a token makes, and as `application_password:<account>` or `cookie:<account>` when that is how the issue or the revocation was authenticated |
| Not cached | the row is read from the database on every authenticated request, so a revocation holds for every request that starts after it returns |

Four decisions are worth the words. A token is identified by the row's identifier and never by the token
itself, because a caller sending the plaintext back would put it in the audit record of the revocation, which
is the one place it must never be. The scope is a list rather than a pattern, so whoever reads the row sees
exactly what was handed out and a capability added to Core later does not quietly fall inside it. The
token is tried before the other credentials: a caller that presented one has said which credential it is
using, and falling through to another would act with wider rights than the token was issued for. And the row
is never cached: a cached row is filled by a read and dropped by a write, so a read that began before a
revocation could land after it and leave behind a row that authenticates a token nobody may use any more.

A token nobody issued, one that was revoked and one whose expiry has passed are all answered the same way,
because telling them apart would answer a question the caller has no right to ask.

## Conditional writes

A read answers an `ETag` derived from the state it produced, and a write is judged against the state it is about
to change whenever the caller sent an `If-Match`. Three rules hold:

| The write | With no `If-Match` | With an `If-Match` |
|---|---|---|
| has a state reader | proceeds | proceeds when the validator still names the current state, `joos.conflict` (409) when it does not |
| has no state reader | proceeds | `joos.precondition_unsupported` (412): the condition cannot be evaluated |
| declares `ConditionalWrite` and has a reader | `joos.etag.required` (428) | as above |
| declares `ConditionalWrite` and has no reader | `joos.internal`: the installation is wrong and the write does not happen | `joos.precondition_unsupported` |

The middle row is the point. A caller that sends `If-Match` has said it is writing on top of a version it has
seen; a write that passed that header over would answer success while overwriting somebody else's change, and the
caller would have no way to find out. So a precondition is either evaluated or refused, never ignored. A caller
that sends nothing is unaffected, which is what keeps WP-CLI — a transport with no headers at all — working.

`Etag\ConditionalStateReaders` maps a capability to the reader that answers its current state, because one reader
for every capability would judge a write in one area against another area's state: that refuses a correct write
and accepts a stale one. `settings.set@v1` and `settings.delete@v1` are the first pair with a reader, whose state
is the shape `settings.get@v1` answers, so the validator a read reported and the validator a write compares are
the same value. An `If-Match` on a read needs no reader: it is compared with the ETag of the answer itself.

## Audit

The audit stage receives the same context, so it can read the actor from `ResolvedActors` and the code from the
response. The tests prove the chain reaches audit with a recording stage. Persisting audit rows is JOOWP-107.

## Proof

- Unit: `AuthenticationAndPolicyChainTest` dispatches one capability as administrator, subscriber and anonymous
  and asserts exactly which fields each sees and what was audited.
- Integration: `tests/Integration/AuthenticationAndPolicyTest.php` does the same on a disposable WordPress with a
  real administrator (application password), a real subscriber (cookie and nonce) and a real anonymous request.

A capability that declares no field rule is passed through untouched, whatever the shape of its
body. A capability that declares one is answered only when the body is a list of fields, an array
or a plain object, which is filtered in the shape it arrived in. Any other body is refused with
`joos.internal`: the policy cannot be applied to it, and passing it on would hand a protected
field to a caller who may not see it with nothing saying the rule had been skipped.
