# Changelog

Every entry names the operations a consumer gains, loses or has to read again, because that is the only
question an upgrade raises for a generated client. The version is the version of the Core the client was
generated from: `@jooservices/core-client@X.Y.Z` speaks to Core X.Y.Z.

The notes of a release are produced from the two generated modules by `tools/client-release-notes`, so an
entry here is checked against what actually changed rather than remembered.

## 0.1.0

The first client. Every operation is new:

- `settings.get@v1`
- `settings.set@v1`
- `settings.list@v1`
- `settings.delete@v1`
- `role.create@v1`
- `role.get@v1`
- `role.update@v1`
- `role.delete@v1`
- `capability.grant@v1`
- `capability.revoke@v1`
- `capability.effective@v1`
- `meta.get@v1`
- `meta.set@v1`
- `meta.list@v1`
- `meta.delete@v1`
- `schedule.list@v1`
- `schedule.get@v1`
- `schedule.create@v1`
- `schedule.update@v1`
- `schedule.delete@v1`
- `transient.get@v1`
- `transient.set@v1`
- `transient.delete@v1`
- `cache.get@v1`
- `cache.set@v1`
- `cache.delete@v1`
- `cache.flush@v1`
- `token.issue@v1`
- `token.revoke@v1`

It carries the transport the operations need: an application password, a Bearer token or no credential at
all; `If-Match` for a conditional write; `Idempotency-Key` for a retried one; and `CoreResponseMeta`, which
is how the validator of a read reaches the caller that will write against it. A refusal arrives as a
`CoreError` holding the RFC 9457 problem document Core answered.
