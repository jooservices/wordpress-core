<?php

declare(strict_types=1);

namespace JOOservices\Core\Capability\Contract;

use InvalidArgumentException;

/**
 * Which top-level fields of a capability's output need a policy of their own. A field with
 * no rule is visible to every actor that may call the capability; the policy stage has
 * already decided that. An actor who lacks a rule's policy gets the output without the field.
 */
final readonly class FieldPolicy
{
    /** @var list<FieldRule> */
    public array $rules;

    public function __construct(FieldRule ...$rules)
    {
        $seen = [];

        foreach ($rules as $rule) {
            if (isset($seen[$rule->field])) {
                throw new InvalidArgumentException('A field can have only one rule: ' . $rule->field . '.');
            }

            $seen[$rule->field] = true;
        }

        $this->rules = array_values($rules);
    }

    public function requirementFor(string $field): ?PolicyRequirement
    {
        foreach ($this->rules as $rule) {
            if ($rule->field === $field) {
                return $rule->requirement;
            }
        }

        return null;
    }
}
