<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Http\Problem;

use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Http\Problem\Problem;
use JOOservices\Core\Http\Problem\ProblemRenderer;
use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Audit\Redactor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProblemRendererTest extends TestCase
{
    private const LEAKY_MESSAGE = "SELECT * FROM wp_joos_tokens WHERE secret = 'hunter2' in "
        . "/var/www/html/wp-content/plugins/jooservices-core/src/Persistence/WpdbDatabase.php:88\n"
        . "Stack trace:\n"
        . "#0 /var/www/html/wp-content/plugins/jooservices-core/src/Kernel/Kernel.php(41): "
        . "JOOservices\\Core\\Persistence\\WpdbDatabase->execute()\n"
        . "#1 {main}\n"
        . '{"upstream":"<html>502 Bad Gateway</html>"}';

    private const LEAKS = [
        'SELECT', 'wp_joos_tokens', 'hunter2', '/var/www', 'WpdbDatabase', 'Stack trace', '#0', '#1', '{main}',
        'Bad Gateway', '<html>', 'upstream', 'RuntimeException', 'DatabaseException',
    ];

    public function testASecretInTheRequestPathNeverReachesTheDocument(): void
    {
        // A problem document is shown to the caller and pasted into bug reports, so a
        // query string that carried a credential must not be echoed back in it.
        $document = (new ProblemRenderer())->render(
            new ProblemException('joos.forbidden'),
            '/joos/v1/capabilities/x/v1?authorization=Bearer%20abc',
        );
        $rendered = $document->toJson();

        self::assertStringNotContainsString('Bearer', $rendered);
        self::assertStringContainsString(Redactor::PLACEHOLDER, $rendered);
    }

    public function testASecretQuotedByAFieldErrorIsRemoved(): void
    {
        $document = (new ProblemRenderer())->render(
            new ProblemException('joos.validation_failed', [
                new FieldError('/token', 'pattern', 'Bearer abc.def is not a valid value.'),
            ]),
            '/joos/v1/capabilities/x/v1',
        );
        $errors = $document->toArray()['errors'] ?? null;

        self::assertIsArray($errors);
        self::assertIsArray($errors[0]);
        self::assertSame('/token', $errors[0]['path']);
        $message = $errors[0]['message'] ?? null;
        self::assertIsString($message);
        self::assertStringNotContainsString('Bearer abc.def', $message);
    }

    public function testMediaTypeIsProblemJson(): void
    {
        self::assertSame('application/problem+json', Problem::MEDIA_TYPE);
    }

    public function testValidationFailureCarriesFieldErrorsWithPaths(): void
    {
        $document = (new ProblemRenderer())->render(
            ProblemException::validation([
                new FieldError('items.0.name', 'required', 'The name is required.'),
                new FieldError('email', 'invalid_format', 'The email is not valid.'),
            ]),
            '/joos/v1/items',
        );

        self::assertSame(422, $document->status());
        self::assertSame([
            'type' => 'urn:joos:problem:validation_failed',
            'title' => Catalogue::entry('joos.validation_failed')['title'],
            'status' => 422,
            'detail' => Catalogue::entry('joos.validation_failed')['detail'],
            'instance' => '/joos/v1/items',
            'code' => 'joos.validation_failed',
            'errors' => [
                ['path' => 'items.0.name', 'code' => 'required', 'message' => 'The name is required.'],
                ['path' => 'email', 'code' => 'invalid_format', 'message' => 'The email is not valid.'],
            ],
        ], $document->toArray());
    }

    public function testPermissionFailureHasNoErrorsMember(): void
    {
        $document = (new ProblemRenderer())->render(new ProblemException('joos.forbidden'), '/joos/v1/jobs/7');

        self::assertSame([
            'type' => 'urn:joos:problem:forbidden',
            'title' => Catalogue::entry('joos.forbidden')['title'],
            'status' => 403,
            'detail' => Catalogue::entry('joos.forbidden')['detail'],
            'instance' => '/joos/v1/jobs/7',
            'code' => 'joos.forbidden',
        ], $document->toArray());
    }

    public function testAdapterFailureRendersTheCatalogueTextNotTheCause(): void
    {
        $exception = ProblemException::adapterFailed(new RuntimeException(self::LEAKY_MESSAGE));

        $document = (new ProblemRenderer())->render($exception, '/joos/v1/sync');

        self::assertSame(502, $document->status());
        self::assertSame('joos.adapter_failed', $document->toArray()['code']);
        self::assertNothingLeaks($document);
    }

    public function testUnknownThrowableRendersAGenericProblemWithoutLeaking(): void
    {
        foreach (
            [
            new RuntimeException(self::LEAKY_MESSAGE),
            new DatabaseException(self::LEAKY_MESSAGE, 1054, new RuntimeException(self::LEAKY_MESSAGE)),
            ] as $failure
        ) {
            $document = (new ProblemRenderer())->render($failure, '/joos/v1/items');

            self::assertSame(500, $document->status());
            self::assertSame('joos.internal', $document->toArray()['code']);
            self::assertSame(Catalogue::entry('joos.internal')['detail'], $document->toArray()['detail']);
            self::assertNothingLeaks($document);
        }
    }

    public function testJsonDecodesToTheArray(): void
    {
        $document = (new ProblemRenderer())->render(new ProblemException('joos.not_found'), '/joos/v1/x/1');

        self::assertSame($document->toArray(), json_decode($document->toJson(), true, 512, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('"instance":"/joos/v1/x/1"', $document->toJson());
    }

    public function testJsonSurvivesAnInstanceThatIsNotUtf8(): void
    {
        $document = (new ProblemRenderer())->render(new ProblemException('joos.not_found'), "/joos/\xB1\x31");

        $decoded = json_decode($document->toJson(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame(404, $decoded['status']);
    }

    private static function assertNothingLeaks(Problem $document): void
    {
        $members = $document->toArray();
        $haystacks = [$document->toJson(), print_r($members, true)];
        array_walk_recursive($members, static function (mixed $value) use (&$haystacks): void {
            $haystacks[] = is_scalar($value) ? (string) $value : '';
        });

        foreach ($haystacks as $haystack) {
            foreach (self::LEAKS as $fragment) {
                self::assertStringNotContainsString($fragment, $haystack);
            }
        }

        foreach (['type', 'title', 'status', 'detail', 'instance', 'code'] as $member) {
            self::assertArrayHasKey($member, $document->toArray());
        }
    }
}
