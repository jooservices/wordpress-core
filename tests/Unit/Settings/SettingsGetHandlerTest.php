<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\ExposedSettings;
use JOOservices\Core\Settings\SettingsGetHandler;
use JOOservices\Core\Settings\SettingsReader;
use PHPUnit\Framework\TestCase;

/**
 * settings.get@v1 answers for an allowlisted key and refuses every other one.
 */
final class SettingsGetHandlerTest extends TestCase
{
    public function testItAnswersTheStoredValueOfAnExposedSetting(): void
    {
        $handler = $this->handler(['blogname'], ['blogname' => 'Ada']);

        self::assertSame(['key' => 'blogname', 'value' => 'Ada'], $handler->handle(['key' => 'blogname']));
    }

    public function testAnExposedSettingTheSiteDoesNotStoreAnswersNull(): void
    {
        $handler = $this->handler(['blogname'], []);

        self::assertSame(['key' => 'blogname', 'value' => null], $handler->handle(['key' => 'blogname']));
    }

    public function testAKeyOutsideTheAllowlistIsRefusedAsNotExposed(): void
    {
        $handler = $this->handler(['blogname'], ['some_plugin_api_token' => 'secret']);

        $this->expectException(ProblemException::class);

        try {
            $handler->handle(['key' => 'some_plugin_api_token']);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.setting.not_exposed', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testTheRefusalDoesNotSayWhetherTheSettingExists(): void
    {
        $handler = $this->handler(['blogname'], ['some_plugin_api_token' => 'secret']);
        $refusals = [];

        foreach (['some_plugin_api_token', 'no_such_option_at_all'] as $key) {
            try {
                $handler->handle(['key' => $key]);
            } catch (ProblemException $refusal) {
                $refusals[] = [$refusal->problemCode(), $refusal->getMessage()];
            }
        }

        // A refusal that differed between a stored key and an unknown one would let a
        // caller map which options a site holds, one guess at a time.
        self::assertCount(2, $refusals);
        self::assertSame($refusals[0] ?? null, $refusals[1] ?? null);
    }

    public function testAnInputWithoutAStringKeyIsAnInternalFaultNotARefusal(): void
    {
        $handler = $this->handler(['blogname'], []);

        foreach ([['key' => 1], [], 'blogname', null] as $input) {
            try {
                $handler->handle($input);
                self::fail('The handler accepted an input the schema would have refused.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    public function testTheAllowlistIgnoresARepeatedKeyAndReportsWhatItHolds(): void
    {
        $exposed = new ExposedSettings(['blogname', 'blogname', 'date_format']);

        self::assertSame(['blogname', 'date_format'], $exposed->keys());
        self::assertTrue($exposed->allows('date_format'));
        self::assertFalse($exposed->allows('siteurl'));
    }

    /**
     * @param list<string> $exposed
     * @param array<string, mixed> $stored
     */
    private function handler(array $exposed, array $stored): SettingsGetHandler
    {
        $reader = new class ($stored) implements SettingsReader {
            /** @param array<string, mixed> $stored */
            public function __construct(private readonly array $stored)
            {
            }

            public function read(string $key): mixed
            {
                return $this->stored[$key] ?? null;
            }
        };

        return new SettingsGetHandler(new ExposedSettings($exposed), $reader, new Redactor());
    }
}
