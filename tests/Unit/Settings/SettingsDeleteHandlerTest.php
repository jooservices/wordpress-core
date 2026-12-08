<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsDeleteHandler;
use PHPUnit\Framework\TestCase;

/**
 * settings.delete@v1 removes an allowlisted setting and refuses every other key.
 */
final class SettingsDeleteHandlerTest extends TestCase
{
    public function testItRemovesAnExposedSetting(): void
    {
        $writer = new RecordingSettingsWriter();
        $handler = new SettingsDeleteHandler(new ExposedSettings(['blogdescription']), $writer);

        self::assertSame(['key' => 'blogdescription'], $handler->handle(['key' => 'blogdescription']));
        self::assertSame(['blogdescription'], $writer->deletes);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedBeforeAnythingIsRemoved(): void
    {
        $writer = new RecordingSettingsWriter();
        $handler = new SettingsDeleteHandler(new ExposedSettings(['blogdescription']), $writer);

        try {
            $handler->handle(['key' => 'admin_email']);
            self::fail('The handler removed a key the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $writer->deletes);
    }

    public function testAnOptionTheSiteDoesNotStoreIsReportedAsNotFound(): void
    {
        $writer = new RecordingSettingsWriter(removed: false);
        $handler = new SettingsDeleteHandler(new ExposedSettings(['blogdescription']), $writer);

        try {
            $handler->handle(['key' => 'blogdescription']);
            self::fail('The handler reported a missing option as removed.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.not_found', $refusal->problemCode());
        }

        // The absence is discovered by asking, which is not the same as removing it.
        self::assertSame(['blogdescription'], $writer->deletes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new SettingsDeleteHandler(new ExposedSettings(['blogdescription']), new RecordingSettingsWriter());

        foreach ([['key' => 1], [], 'blogdescription', null] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }
}
