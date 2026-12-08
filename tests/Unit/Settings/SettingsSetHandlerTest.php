<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsSetHandler;
use JOOservices\Core\Settings\SettingsWriter;
use PHPUnit\Framework\TestCase;

final class SettingsSetHandlerTest extends TestCase
{
    public function testItStoresAnExposedSettingAndSaysThatSomethingChanged(): void
    {
        $writer = $this->writer();
        $handler = new SettingsSetHandler(new ExposedSettings(['blogname']), $writer, new Redactor());

        $answer = $handler->handle(['key' => 'blogname', 'value' => 'Ada']);

        self::assertSame(['key' => 'blogname', 'value' => 'Ada', 'changed' => true], $answer);
        self::assertSame([['blogname', 'Ada']], $writer->writes);
    }

    public function testStoringTheValueThatIsAlreadyThereChangesNothingAndIsNotAFailure(): void
    {
        $handler = new SettingsSetHandler(
            new ExposedSettings(['blogname']),
            $this->writer(changed: false),
            new Redactor(),
        );

        $answer = $handler->handle(['key' => 'blogname', 'value' => 'Ada']);

        self::assertIsArray($answer);
        self::assertFalse($answer['changed']);
    }

    public function testAKeyOutsideTheAllowlistIsRefusedBeforeAnythingIsWritten(): void
    {
        $writer = $this->writer();
        $handler = new SettingsSetHandler(new ExposedSettings(['blogname']), $writer, new Redactor());

        try {
            $handler->handle(['key' => 'some_plugin_api_token', 'value' => 'abc']);
            self::fail('The handler wrote a key the allowlist does not cover.');
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
        }

        self::assertSame([], $writer->writes);
    }

    public function testACredentialIsStoredButNeverReadBack(): void
    {
        // The caller already has the value it sent; the answer is the copy that ends up
        // in logs and bug reports, so it carries no credential.
        $writer = $this->writer();
        $handler = new SettingsSetHandler(new ExposedSettings(['integration_key']), $writer, new Redactor());

        $answer = $handler->handle(['key' => 'integration_key', 'value' => 'Bearer abc.def']);

        self::assertIsArray($answer);
        self::assertSame(Redactor::PLACEHOLDER, $answer['value']);
        self::assertStringNotContainsString('Bearer abc.def', (string) json_encode($answer));
        // What was asked for is what was stored: redaction is for the answer, not the site.
        self::assertSame([['integration_key', 'Bearer abc.def']], $writer->writes);
    }

    public function testAnInputTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        $handler = new SettingsSetHandler(new ExposedSettings(['blogname']), $this->writer(), new Redactor());

        foreach ([['key' => 'blogname'], ['value' => 'Ada'], ['key' => 1, 'value' => 'Ada'], 'blogname'] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    public function testAStoredNullIsWrittenRatherThanTreatedAsAMissingValue(): void
    {
        $writer = $this->writer();
        $handler = new SettingsSetHandler(new ExposedSettings(['blogname']), $writer, new Redactor());

        $answer = $handler->handle(['key' => 'blogname', 'value' => null]);

        self::assertIsArray($answer);
        self::assertNull($answer['value']);
        self::assertSame([['blogname', null]], $writer->writes);
    }

    private function writer(bool $changed = true): RecordingSettingsWriter
    {
        return new RecordingSettingsWriter($changed);
    }
}
