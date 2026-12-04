# Capability pipeline

`CapabilityDispatcher` is the only production entry point for dispatching a registered capability. A transport
provides the capability key and input; it cannot provide a chain, reorder stages, or omit a required stage. The
dispatcher requires a typed port for every production stage and reads its fixed order from
`CapabilityDispatcher::STAGE_ORDER`.

| Order | Stage | Role |
|-------|-------|------|
| 1 | `authentication` | Establish the caller before the request is processed. |
| 2 | `validation` | Validate the input against the capability contract. |
| 3 | `policy` | Check the capability's declared policy requirement. |
| 4 | `execution` | Run the capability and produce its response. |
| 5 | `audit` | Record the outcome after the preceding stages finish. |

The order is tested against this table. Capability lookup happens in the dispatcher before the chain starts; an
unknown key returns the catalogue code `joos.capability.unknown`. Since no registered capability was dispatched,
that lookup failure does not enter the audit stage.

## Stage contract

Authentication, validation, policy, and execution implement `PipelineStage::process(PipelineContext)`. Returning
`null` continues to the next stage. Returning a `PipelineResponse` stops the chain and passes that response to
audit. A thrown `ProblemException` becomes a refusal with its existing catalogue code; any other throwable
becomes `joos.internal`. The throwable message is never copied into the response.

The execution stage is the one that must answer. A chain in which every stage returns `null`, an empty chain
included, produced no result: that is reported as `joos.internal`, not as a success with an empty body, because
a capability whose execution stage never answered would otherwise look as though it had worked.

Audit implements `AuditStage::record(PipelineContext, PipelineResponse)`. It is a finalizer outside the ordinary
stage loop, so the dispatcher invokes it after normal completion, a short circuit, or a stage exception. If audit
itself throws, the dispatch result is `joos.internal` because the required audit could not complete.

`Pipeline` accepts an ordered subset of `PipelineStage` ports so unit tests can exercise small chains. The
production `CapabilityDispatcher` does not accept a `Pipeline` or an array of stages; adapters use its dispatcher
API, which requires all four ordered stages and audit.

## Response codes

Every refusal is a `PipelineResponse` with a `joos.*` code present in `src/Error/catalogue.json`. Successful
responses carry a body and no problem code. The transport adapter can translate the code through the existing
problem-response layer without relying on exception messages.
