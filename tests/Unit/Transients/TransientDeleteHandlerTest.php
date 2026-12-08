<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Transients\ExposedTransients;
use JOOservices\Core\Transients\TransientDeleteHandler;
use PHPUnit\Framework\TestCase;

/**
 * transient.delete@v1 removes an allowlisted transient and refuses every other key.
 */
final class TransientDeleteHandlerTest extends TestCase
{
    public function testItRemovesAnExposedTransient(): void
    {
        $writer = new RecordingTransientWriter();
        $handler = new TransientDeleteHandler(new ExposedTransients(['update_themes']), $writer);

        self::assertSame(['key' => 'update_themes'], $handler->handle(['key' => 'update_themes']));
        self::assertSame(['update_themes'], $writer->deletes);
    }

    public function testRemovingATransientThatIsAlreadyGoneStillSucceeds(): void
    {
        // delete_transient answers false both for a transient that was not there and for
        // a removal the site refused, so a false is not reported as a failure: doing so
        // would report a refusal that never happened half the time.
        $writer = new RecordingTransientWriter(written: false);
        $handler = new TransientDeleteHandler(new ExposedTransients(['update_themes']), $writer);

        self::assertSame(['key' => 'update_themes'], $handler->handle(['key' => 'update_themes']));
        self::assertSame(['update_themes'], $writer->deletes);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedBeforeAnythingIsRemoved(): void
    {
        $writer = new RecordingTransientWriter();
        $handler = new TransientDeleteHandler(new ExposedTransients(['update_themes']), $writer);

        try {
            $handler->handle(['key' => 'some_plugin_cache']);
            self::fail('The handler removed a key the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $writer->deletes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new TransientDeleteHandler(new ExposedTransients(['update_themes']), new RecordingTransientWriter());

        foreach ([['key' => 1], [], 'update_themes', null] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }
}
