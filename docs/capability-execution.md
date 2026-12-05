# Capability execution

`CapabilityContract` names a handler with a `CapabilityHandlerReference`. The reference holds a
container service id, and the handler implements `CapabilityHandler::handle(mixed $input): mixed`.
The contract contains no live object, so it can be compiled and cached with the other contract
metadata. The handler interface lives in Core and has no WordPress types; handler implementations
must stay behind that boundary too.

Register a contract with the PSR-11 container that owns its handler. Registration resolves the
service immediately and refuses a missing service, a service that throws while being built, or an
object that does not implement `CapabilityHandler`. The refusal names both the service id and the
versioned capability key. The registry retains the container reference, not the handler instance,
and the execution stage resolves the service again when the capability runs.

```php
$contract = new CapabilityContract(
    CapabilityKey::fromString('reports.summary@v1'),
    new CapabilityHandlerReference(ReportsSummaryHandler::class),
    new SchemaReference('modules/reports/schemas/summary-input.json'),
    new SchemaReference('modules/reports/schemas/summary-output.json'),
    new PolicyRequirement('reports.read'),
    SideEffectClass::PURE,
    TransactionMode::NONE,
    IdempotencyRule::IDEMPOTENT,
    new ExposureFlags(false, new AbilityExposure(false, false), false),
);

$container = Kernel::container();
$container->get(CapabilityRegistry::class)->register($contract, $moduleServices);
$response = $container->get(CapabilityDispatcher::class)->dispatch($contract->key, $input);
```

The Core graph configures `SchemaLoader` with the plugin installation directory as its schema
directory. `SchemaReference` names a file beneath that directory; nested names let modules keep
their schemas together. The existing loader prevents traversal outside the directory and resolves
relative `$ref` documents beside the referring schema.

The fixed pipeline order is authentication, input validation, policy enforcement, execution, and
audit. Input validation loads the contract's input schema and maps every `Violation` to one field
error, retaining its JSON Pointer path. A mismatch returns `joos.validation_failed` with those
field errors. Execution calls the handler and validates its result against the output schema before
creating a success response. A mismatch returns `joos.internal` with no result or schema details.

`CoreServiceGraph` registers the dispatcher and each named stage port. The runtime fallback and the
compiled container use that same graph. The production audit implementation for now is
`RecordingAuditStage`: it keeps each context and response in memory and writes nothing. JOOWP-107
replaces it with the persistent audit implementation.
