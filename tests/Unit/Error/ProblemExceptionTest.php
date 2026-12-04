<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Error;

use InvalidArgumentException;
use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Error\FieldError;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProblemExceptionTest extends TestCase
{
    public function testCarriesTheCatalogueEntryOfItsCode(): void
    {
        $exception = new ProblemException('joos.forbidden');

        self::assertSame('joos.forbidden', $exception->problemCode());
        self::assertSame(403, $exception->status());
        self::assertSame(Catalogue::entry('joos.forbidden')['title'], $exception->title());
        self::assertSame(Catalogue::entry('joos.forbidden')['detail'], $exception->getMessage());
        self::assertSame([], $exception->fieldErrors());
    }

    public function testValidationCarriesFieldErrors(): void
    {
        $error = new FieldError('items.0.name', 'required', 'The name is required.');
        $exception = ProblemException::validation([$error]);

        self::assertSame('joos.validation_failed', $exception->problemCode());
        self::assertSame(422, $exception->status());
        self::assertSame([$error], $exception->fieldErrors());
        self::assertSame('items.0.name', $error->path());
        self::assertSame('required', $error->code());
        self::assertSame('The name is required.', $error->message());
    }

    public function testAdapterFailureKeepsTheCauseOnlyAsPrevious(): void
    {
        $cause = new RuntimeException('upstream said: <html>boom</html>');
        $exception = ProblemException::adapterFailed($cause);

        self::assertSame('joos.adapter_failed', $exception->problemCode());
        self::assertSame($cause, $exception->getPrevious());
        self::assertStringNotContainsString('boom', $exception->getMessage());
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ProblemException('joos.nope');
    }
}
