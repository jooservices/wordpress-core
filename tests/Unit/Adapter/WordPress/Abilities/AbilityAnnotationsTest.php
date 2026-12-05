<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use JOOservices\Core\Adapter\WordPress\Abilities\AbilityAnnotations;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use PHPUnit\Framework\TestCase;

final class AbilityAnnotationsTest extends TestCase
{
    public function testAPureCapabilityIsReadOnlyAndIdempotentWhateverItsRule(): void
    {
        self::assertSame(
            ['readonly' => true, 'destructive' => false, 'idempotent' => true],
            AbilityAnnotations::for(SideEffectClass::PURE, IdempotencyRule::NONE),
        );
    }

    public function testALocalWriteChangesTheSiteButIsNotMarkedDestructive(): void
    {
        self::assertSame(
            ['readonly' => false, 'destructive' => false, 'idempotent' => true],
            AbilityAnnotations::for(SideEffectClass::LOCAL_WRITE, IdempotencyRule::IDEMPOTENT),
        );
    }

    public function testAnExternalOrMixedEffectCannotBeTakenBackSoItIsMarkedDestructive(): void
    {
        foreach ([SideEffectClass::EXTERNAL, SideEffectClass::MIXED] as $class) {
            self::assertSame(
                ['readonly' => false, 'destructive' => true, 'idempotent' => false],
                AbilityAnnotations::for($class, IdempotencyRule::NONE),
            );
        }
    }

    public function testOnlyAnIdempotentRuleIsAnnouncedAsIdempotent(): void
    {
        self::assertFalse(
            AbilityAnnotations::for(SideEffectClass::LOCAL_WRITE, IdempotencyRule::KEY_REQUIRED)['idempotent'],
        );
    }
}
