# Problem responses and the error catalogue

Every failure a Core transport returns is an [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)
problem document, served as `application/problem+json` (`Problem::MEDIA_TYPE`). A client branches
on the stable `joos.*` `code`, never on a message.

This layer is pure PHP. It has no transport; the REST and CLI adapters call it.

## The document

| Member     | Value |
|------------|-------|
| `type`     | `urn:joos:problem:<code without the joos. prefix>`, for example `urn:joos:problem:forbidden` |
| `title`    | The catalogue title of the code |
| `status`   | The catalogue HTTP status of the code |
| `detail`   | The catalogue detail of the code |
| `instance` | The request path, supplied by the caller to `ProblemRenderer::render()` |
| `code`     | The `joos.*` code |
| `errors`   | Only on validation: a list of `{path, code, message}` |

```json
{
  "type": "urn:joos:problem:validation_failed",
  "title": "Validation failed",
  "status": 422,
  "detail": "The request did not pass validation. See the errors member for each field.",
  "instance": "/joos/v1/items",
  "code": "joos.validation_failed",
  "errors": [{"path": "items.0.name", "code": "required", "message": "The name is required."}]
}
```

## Using it

```php
throw ProblemException::validation([new FieldError('items.0.name', 'required', 'The name is required.')]);
throw new ProblemException('joos.forbidden');
throw ProblemException::adapterFailed($caught);   // the cause is kept for logging, never rendered

$problem = (new ProblemRenderer())->render($throwable, $requestPath);
$problem->status();    // HTTP status
$problem->toArray();   // the members above
$problem->toJson();    // send with Problem::MEDIA_TYPE
```

## Nothing leaks

`title`, `status` and `detail` always come from the catalogue, never from the throwable's message,
class, file or trace. A `ProblemException` can only be built from a catalogue code, and its message is
the catalogue detail. Any other `Throwable` (a `DatabaseException`, a SQL error, an upstream failure)
renders `joos.internal` with the generic detail. So SQL, file paths, stack traces and upstream bodies
cannot reach a response.

The two caller-supplied values are `instance` (pass the request path, not a URL with secrets in its
query) and the field-error `message`, which the validating code writes and must never copy from an
exception.

## The catalogue

`src/Error/catalogue.json` is the one declaration: `code`, `title`, `status` (400-599) and `detail`
per entry. `src/Error/Catalogue.php` is generated from it and checked in; do not edit it.

```
make error-catalogue         # regenerate Catalogue.php
make error-catalogue-check   # fail on a duplicate or malformed code, or a stale Catalogue.php
```

`error-catalogue-check` runs in `make precheck` and `make verify`. Add a code by adding an entry to
`catalogue.json` and running `make error-catalogue`. Titles and details are English only; localising
them is out of scope.
