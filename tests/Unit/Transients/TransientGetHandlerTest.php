<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Transients\ExposedTransients;
use JOOservices\Core\Transients\TransientGetHandler;
use PHPUnit\Framework\TestCase;

/**
 * transient.get@v1 answers for an allowlisted key and refuses every other one.
 */
final class TransientGetHandlerTest extends TestCase
{
    public function testItAnswersTheStoredValueOfAnExposedTransient(): void
    {
        $reader = new RecordingTransientReader('Ada');
        $handler = new TransientGetHandler(new ExposedTransients(['update_core']), $reader);

        self::assertSame(['key' => 'update_core', 'value' => 'Ada'], $handler->handle(['key' => 'update_core']));
        self::assertSame(['update_core'], $reader->reads);
    }

    public function testAnAbsentTransientAnswersFalseRatherThanAnError(): void
    {
        // The reader's false is get_transient's own answer for a key that was never set
        // or whose lifetime has passed, and the handler passes it through as the value.
        $handler = new TransientGetHandler(new ExposedTransients(['update_core']), new RecordingTransientReader(false));

        self::assertSame(['key' => 'update_core', 'value' => false], $handler->handle(['key' => 'update_core']));
    }

    public function testAKeyOutsideTheAllowlistIsRefusedBeforeAnythingIsRead(): void
    {
        $reader = new RecordingTransientReader('secret');
        $handler = new TransientGetHandler(new ExposedTransients(['update_core']), $reader);

        try {
            $handler->handle(['key' => 'some_plugin_cache']);
            self::fail('The handler read a key the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $reader->reads);
    }

    public function testAnInputWithoutAStringKeyIsAnInternalFaultNotARefusal(): void
    {
        $handler = new TransientGetHandler(new ExposedTransients(['update_core']), new RecordingTransientReader());

        foreach ([['key' => 1], [], 'update_core', null] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }
}
