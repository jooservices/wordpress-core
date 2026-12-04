<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Contract;

use InvalidArgumentException;
use JOOservices\Core\Capability\Contract\FieldPolicy;
use JOOservices\Core\Capability\Contract\FieldRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use PHPUnit\Framework\TestCase;

final class FieldPolicyTest extends TestCase
{
    public function testAPolicyWithNoRulesRestrictsNoField(): void
    {
        $policy = new FieldPolicy();

        self::assertSame([], $policy->rules);
        self::assertNull($policy->requirementFor('anything'));
    }

    public function testARuleNamesTheFieldAndThePolicyItNeeds(): void
    {
        $requirement = new PolicyRequirement('manage_options');
        $policy = new FieldPolicy(
            new FieldRule('notes', $requirement),
            new FieldRule('cost', new PolicyRequirement('read')),
        );

        self::assertSame($requirement, $policy->requirementFor('notes'));
        self::assertSame('read', $policy->requirementFor('cost')?->name);
        self::assertNull($policy->requirementFor('title'));
        self::assertCount(2, $policy->rules);
    }

    public function testTwoRulesForOneFieldAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FieldPolicy(
            new FieldRule('notes', new PolicyRequirement('read')),
            new FieldRule('notes', new PolicyRequirement('manage_options')),
        );
    }

    public function testAFieldNameCannotBeEmptyOrPadded(): void
    {
        foreach (['', ' notes'] as $name) {
            try {
                new FieldRule($name, new PolicyRequirement('read'));
                self::fail('A field name of "' . $name . '" was accepted.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
