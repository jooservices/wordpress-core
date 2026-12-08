<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Meta;

use JOOservices\Core\Error\ProblemException;
use JOOservices\Core\Meta\MetaTarget;
use PHPUnit\Framework\TestCase;

/**
 * A shape the schema would have refused is one fault, shared by both handlers, so an
 * unknown object type never becomes a reader call.
 */
final class MetaTargetTest extends TestCase
{
    public function testAnIntegerIdAndADigitStringAreTheSameObject(): void
    {
        $fromInt = MetaTarget::from($this->input(objectId: 15), false);
        $fromDigits = MetaTarget::from($this->input(objectId: '15'), false);

        self::assertSame('post', $fromInt->objectType);
        self::assertSame(15, $fromInt->objectId);
        self::assertSame(15, $fromDigits->objectId);
        self::assertNull($fromInt->value);
        self::assertSame(
            100000000000000000,
            MetaTarget::from($this->input(objectId: '100000000000000000'), false)->objectId,
        );
    }

    public function testAPresentNullIsTheValueToStore(): void
    {
        $target = MetaTarget::from($this->input(value: null), true);

        self::assertNull($target->value);
        self::assertTrue($target->hasValue);
        self::assertSame('joos_note', $target->key);
    }

    public function testADeleteMayOmitTheValueButCannotTargetOneWordPressTreatsAsNoValue(): void
    {
        $wholeKey = MetaTarget::from(['object_type' => 'post', 'object_id' => 4, 'key' => 'joos_note'], false, true);
        $oneValue = MetaTarget::from($this->input(value: 'Ada'), false, true);
        $read = MetaTarget::from($this->input(value: 'ignored'), false);

        self::assertFalse($wholeKey->hasValue);
        self::assertNull($wholeKey->value);
        self::assertTrue($oneValue->hasValue);
        self::assertSame('Ada', $oneValue->value);
        self::assertFalse($read->hasValue);
        self::assertNull($read->value);

        foreach ([null, '', false] as $value) {
            try {
                MetaTarget::from($this->input(value: $value), false, true);
                self::fail('A delete target WordPress treats as no value was accepted.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    public function testAnUnknownObjectTypeIsAnInternalFaultSoItNeverReachesTheAdapter(): void
    {
        foreach (['blog', 'Post', 1, null] as $objectType) {
            $this->assertInternal($this->input(objectType: $objectType), false);
            $this->assertInternal($this->input(objectType: $objectType, value: 'Ada'), true);
        }
    }

    public function testAnIdTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        foreach ([0, -1, '0', '01', '', '12a', 1.5, true, null] as $objectId) {
            $this->assertInternal($this->input(objectId: $objectId), false);
        }
    }

    public function testAKeyTheSchemaWouldHaveRefusedIsAnInternalFault(): void
    {
        foreach (['', 1, null] as $key) {
            $this->assertInternal($this->input(key: $key), false);
        }
    }

    public function testAMissingValueIsAnInternalFaultAndAReadDoesNotNeedOne(): void
    {
        $this->assertInternal(['object_type' => 'post', 'object_id' => 4, 'key' => 'joos_note'], true);
        self::assertNull(MetaTarget::from(['object_type' => 'user', 'object_id' => 4, 'key' => '0'], false)->value);
    }

    public function testANonArrayIsAnInternalFault(): void
    {
        foreach ([null, 'post', 4] as $input) {
            $this->assertInternal($input, false);
            $this->assertInternal($input, true);

            try {
                MetaTarget::object($input);
                self::fail('A non-array object was accepted.');
            } catch (ProblemException $failure) {
                self::assertSame('joos.internal', $failure->problemCode());
            }
        }
    }

    private function assertInternal(mixed $input, bool $requireValue): void
    {
        try {
            MetaTarget::from($input, $requireValue);
            self::fail('A shape the schema would have refused was accepted.');
        } catch (ProblemException $failure) {
            self::assertSame('joos.internal', $failure->problemCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function input(
        mixed $objectType = 'post',
        mixed $objectId = 4,
        mixed $key = 'joos_note',
        mixed $value = 'Ada',
    ): array {
        return [
            'object_type' => $objectType,
            'object_id' => $objectId,
            'key' => $key,
            'value' => $value,
        ];
    }
}
