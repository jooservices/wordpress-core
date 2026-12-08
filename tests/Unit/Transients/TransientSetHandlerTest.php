<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Transients\ExposedTransients;
use JOOservices\Core\Transients\TransientSetHandler;
use PHPUnit\Framework\TestCase;

/**
 * transient.set@v1 stores an allowlisted transient with the lifetime the caller asked.
 */
final class TransientSetHandlerTest extends TestCase
{
    public function testItStoresAnExposedTransientAndCarriesTheLifetimeItWasAskedFor(): void
    {
        $writer = new RecordingTransientWriter();
        $handler = new TransientSetHandler(new ExposedTransients(['update_plugins']), $writer);

        $answer = $handler->handle(['key' => 'update_plugins', 'value' => '1.2', 'expiration' => 60]);

        self::assertSame(
            ['key' => 'update_plugins', 'value' => '1.2', 'expiration' => 60],
            $answer,
        );
        self::assertSame([['update_plugins', '1.2', 60]], $writer->writes);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedBeforeAnythingIsWritten(): void
    {
        $writer = new RecordingTransientWriter();
        $handler = new TransientSetHandler(new ExposedTransients(['update_plugins']), $writer);

        try {
            $handler->handle(['key' => 'some_plugin_cache', 'value' => 'x', 'expiration' => 60]);
            self::fail('The handler wrote a key the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $writer->writes);
    }

    public function testAnExpirationOfZeroMeansTheTransientDoesNotExpire(): void
    {
        $writer = new RecordingTransientWriter();
        $handler = new TransientSetHandler(new ExposedTransients(['update_core']), $writer);

        $answer = $handler->handle(['key' => 'update_core', 'value' => '6.0', 'expiration' => 0]);

        self::assertSame(
            ['key' => 'update_core', 'value' => '6.0', 'expiration' => 0],
            $answer,
        );
        self::assertSame([['update_core', '6.0', 0]], $writer->writes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new TransientSetHandler(new ExposedTransients(['update_core']), new RecordingTransientWriter());

        foreach (
            [
                ['key' => 'update_core', 'expiration' => 60],
                ['key' => 'update_core', 'value' => 'x'],
                ['key' => 'update_core', 'value' => 'x', 'expiration' => '60'],
                ['key' => 'update_core', 'value' => 'x', 'expiration' => -1],
                ['key' => 1, 'value' => 'x', 'expiration' => 60],
                'update_core',
            ] as $input
        ) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }
}
