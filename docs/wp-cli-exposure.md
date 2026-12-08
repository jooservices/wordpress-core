# WP-CLI exposure

A capability whose contract sets `exposure.wpCli` becomes one command:

```
wp joos core <name>@vN
```

`settings.get@v2` is `wp joos core settings.get@v2`. The version stays in the command name, so two versions of one capability can both be exposed. `wp joos core migrate`, `wp joos core doctor` and `wp joos core container:warm` are not capabilities; `WpCliRegistrar` still owns them. `container:warm` compiles the container for the modules active on that request and prints the hash.

`CapabilityCliRegistrar::register` adds a command only by calling `WP_CLI::add_command` when that call is callable. Without WP-CLI the call is skipped, and a normal request is unchanged.

The registry does not list its contracts. The caller passes the contracts, the `SchemaLoader`, and the `CapabilityDispatcher`. Every command dispatches through that dispatcher.

## Flags

The input schema is loaded with `SchemaLoader::load`. Flags come from that document.

A root that is not a JSON object exposes no input flags. Each entry of `properties`, in the document's order, becomes a long option `--<name>=<<name>>`. A name listed in `required` is a required flag, written without brackets. Every other property is optional. A required name that has no property schema follows the properties, and it is a required flag too. `--format=<format>` is always last and always optional.

| Schema of the property | What the flag value becomes |
| --- | --- |
| `string` | The token, unchanged. |
| `integer` | An int when the token is a base-10 integer with no leading zero and it fits the platform integer. Otherwise the token, unchanged. |
| `number` | An int or a float when the token is a JSON number literal. Otherwise the token, unchanged. |
| `boolean` | `true` or `false` for the tokens `true` and `false`. Otherwise the token, unchanged. |
| `null` | `null` for the token `null`. Otherwise the token, unchanged. |
| `object` or `array` | The decoded JSON value when the token is JSON. Otherwise the token, unchanged. |
| `$ref`, `allOf` / `anyOf` / `oneOf`, a boolean schema, a union `type`, or any other shape | The same as `object`: decoded JSON when the token is JSON, otherwise the token. |

A value that is already a PHP bool, int, or float is kept. The adapter does not reject a type. A token that is not a literal of the declared type is dispatched as it is, and `SchemaValidation` returns `joos.validation_failed`. A missing required flag is omitted from the payload, so the same stage reports it. WP-CLI itself also treats a required flag as required when it honours the synopsis, before the command runs.

`--format` is reserved for output. A schema that declares a property named `format` is refused at registration. A property name that is not a flag name (`[A-Za-z_][A-Za-z0-9_-]*`) is refused the same way. An undeclared flag is still put on the payload, so `additionalProperties: false` fails in the validation stage rather than in the adapter.

### Nested object

A nested object is one flag, not one flag per nested field. The validation stage has to see an object at that pointer, so the nested schema, including its own required properties, still applies. Flattening `address.city` into `--address-city` would hide that boundary.

```
wp joos core contacts.create@v1 --name=Ada --address='{"city":"Hanoi"}'
```

for

```json
{
  "type": "object",
  "required": ["name"],
  "properties": {
    "name": {"type": "string"},
    "address": {
      "type": "object",
      "required": ["city"],
      "properties": {"city": {"type": "string"}}
    }
  }
}
```

`{}` stays an empty object. A non-empty object becomes an associative array. A token that is not JSON, such as `Hanoi`, is passed as a string, and the validation stage reports the type mismatch at `/address`.

## Output

The default format is `table`. A person at a terminal is the audience of a WP-CLI command, and `--format=json` is the switch WP-CLI already uses when a caller wants the machine-readable form (`wp post list --format=json`). `table` is a projection: one object is one row, a list is one row per element, and a nested value is JSON in its cell. An empty list and an empty object both print nothing in a table. `--format=json` does not collapse them, and it is the lossless form: the encoded capability body, pretty-printed.

An unknown `--format` does not dispatch. It is `joos.validation_failed` at `/format`, because the catalogue has no CLI-specific code. The closest entry is the validation failure.

## Failure

On a refusal the command builds a `ProblemException` from the `PipelineResponse`'s `problemCode` and field errors and renders it with `ProblemRenderer`. The printed document is that problem, so it contains the `joos.*` code. The status passed to `WP_CLI::halt` is the problem status, which the renderer reads from the catalogue. The adapter has no table from codes to exit codes.

A shell shows that status modulo 256, because that is what a process exit code stores. `422` is observed as `166`.

## Wiring

This ticket does not change `Kernel` or `WordPressKernelRegistrar`. After `CapabilityRegistry` can list its contracts, and after those contracts have been registered, the boot registrar should call:

```php
$container = \JOOservices\Core\Kernel\Kernel::container();
\JOOservices\Core\Adapter\WordPress\Cli\Capability\CapabilityCliRegistrar::register(
    $container->get(\JOOservices\Core\Capability\Registry\CapabilityRegistry::class)->contracts(),
    $container->get(\JOOservices\Core\Capability\Schema\SchemaLoader::class),
    $container->get(\JOOservices\Core\Capability\Pipeline\CapabilityDispatcher::class),
);
```

`contracts()` does not exist yet. Until it does, the caller passes the contracts it registered. Calling this at the start of boot, before any capability is registered, would expose nothing.
