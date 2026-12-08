<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Settings;

use JOOservices\Core\Audit\Redactor;
use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Settings\SettingsConditionalStateReader;
use JOOservices\Core\Settings\SettingsReader;
use PHPUnit\Framework\TestCase;

final class SettingsConditionalStateReaderTest extends TestCase
{
    public function testItAnswersTheStoredSettingInTheShapeAGetWould(): void
    {
        $reader = new SettingsConditionalStateReader($this->reader('Ada'), new Redactor());

        self::assertSame(
            ['key' => 'blogname', 'value' => 'Ada'],
            $reader->currentState(['key' => 'blogname', 'value' => 'New']),
        );
    }

    public function testTheStoredValueIsRedactedBeforeItNamesTheState(): void
    {
        $reader = new SettingsConditionalStateReader($this->reader('Bearer abc.def'), new Redactor());

        self::assertSame(
            ['key' => 'integration_key', 'value' => Redactor::PLACEHOLDER],
            $reader->currentState(['key' => 'integration_key', 'value' => 'New']),
        );
    }

    public function testAKeyThatIsNotAStringIsAnInternalFault(): void
    {
        $reader = new SettingsConditionalStateReader($this->reader('Ada'), new Redactor());

        foreach ([[], ['key' => 1], 'blogname'] as $input) {
            try {
                $reader->currentState($input);
                self::fail('A non-string key was accepted.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    private function reader(mixed $value): SettingsReader
    {
        return new class ($value) implements SettingsReader {
            public function __construct(private readonly mixed $value)
            {
            }

            public function read(string $key): mixed
            {
                return $this->value;
            }
        };
    }
}
