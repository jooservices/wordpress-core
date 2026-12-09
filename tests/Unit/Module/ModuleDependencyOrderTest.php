<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Module;

use JOOservices\Core\Error\Catalogue;
use JOOservices\Core\Module\ModuleBootPlan;
use JOOservices\Core\Module\ModuleDependencyOrder;
use JOOservices\Core\Module\ModuleManifest;
use JOOservices\Core\Module\ModuleRefusal;
use PHPUnit\Framework\TestCase;

final class ModuleDependencyOrderTest extends TestCase
{
    public function testAModuleBootsAfterEveryDependencyItDeclares(): void
    {
        // Registered in the opposite order to the one they must boot in.
        $plan = $this->plan(['c' => ['b'], 'b' => ['a'], 'a' => []]);

        self::assertSame(['a', 'b', 'c'], $plan->order);
        self::assertSame([], $plan->refusals);
    }

    public function testRegistrationOrderBreaksTiesAndTheResultIsRepeatable(): void
    {
        $graph = ['x' => ['z'], 'y' => [], 'z' => [], 'w' => []];

        $first = $this->plan($graph);

        self::assertSame(['y', 'z', 'x', 'w'], $first->order);
        self::assertEquals($first, $this->plan($graph));
    }

    public function testAMissingDependencyRefusesOnlyTheDependentAndNamesTheAbsentKey(): void
    {
        $plan = $this->plan(['a' => [], 'b' => ['ghost', 'a', 'phantom'], 'c' => ['a']]);

        self::assertSame(['a', 'c'], $plan->order);
        self::assertSame(['b'], $this->keys($plan));
        self::assertSame(ModuleRefusal::CODE_MISSING, $plan->refusals[0]->code);
        self::assertSame(
            'Module "b" depends on "ghost", "phantom", which is not registered.',
            $plan->refusals[0]->message,
        );
    }

    public function testAModuleThatNeedsARefusedModuleIsRefusedAndTheRestStillBoot(): void
    {
        $plan = $this->plan(['top' => ['mid'], 'mid' => ['ghost'], 'free' => []]);

        self::assertSame(['free'], $plan->order);
        self::assertSame(['top', 'mid'], $this->keys($plan));
        self::assertSame(ModuleRefusal::CODE_UNAVAILABLE, $plan->refusals[0]->code);
        self::assertSame('Module "top" depends on "mid", which cannot boot.', $plan->refusals[0]->message);
        self::assertSame(ModuleRefusal::CODE_MISSING, $plan->refusals[1]->code);
    }

    public function testACycleRefusesExactlyItsMembersAndNamesThePath(): void
    {
        $plan = $this->plan(['a' => ['b'], 'b' => ['c'], 'c' => ['a'], 'free' => [], 'tail' => ['free']]);

        self::assertSame(['free', 'tail'], $plan->order);
        self::assertSame(['a', 'b', 'c'], $this->keys($plan));

        foreach ($plan->refusals as $refusal) {
            self::assertSame(ModuleRefusal::CODE_CYCLE, $refusal->code);
            self::assertStringEndsWith('a -> b -> c -> a.', $refusal->message);
        }

        self::assertSame(
            'Module "b" is in a dependency cycle: a -> b -> c -> a.',
            $plan->refusals[1]->message,
        );
    }

    public function testAModuleDependingOnItselfIsACycleOfOne(): void
    {
        $plan = $this->plan(['solo' => ['solo']]);

        self::assertSame([], $plan->order);
        self::assertSame('Module "solo" is in a dependency cycle: solo -> solo.', $plan->refusals[0]->message);
    }

    public function testAModuleBehindACycleIsRefusedAsUnavailableNotAsPartOfIt(): void
    {
        $plan = $this->plan(['after' => ['p'], 'p' => ['q'], 'q' => ['p']]);

        self::assertSame(['after', 'p', 'q'], $this->keys($plan));
        self::assertSame(ModuleRefusal::CODE_UNAVAILABLE, $plan->refusals[0]->code);
        self::assertSame('Module "after" depends on "p", which cannot boot.', $plan->refusals[0]->message);
        self::assertSame('Module "p" is in a dependency cycle: p -> q -> p.', $plan->refusals[1]->message);
    }

    public function testACyclePathStartsAtItsFirstRegisteredMemberAndSkipsDeadEnds(): void
    {
        // "d" is reachable from the cycle but never leads back, and "b" is reachable twice.
        $plan = $this->plan(['c' => ['a', 'd'], 'a' => ['b', 'c'], 'b' => ['c', 'a'], 'd' => ['ghost']]);

        self::assertSame(['c', 'a', 'b', 'd'], $this->keys($plan));
        self::assertSame('Module "c" is in a dependency cycle: c -> a -> c.', $plan->refusals[0]->message);
        self::assertSame('Module "a" is in a dependency cycle: c -> a -> c.', $plan->refusals[1]->message);
        self::assertSame('Module "b" is in a dependency cycle: b -> a -> b.', $plan->refusals[2]->message);
        self::assertSame(ModuleRefusal::CODE_MISSING, $plan->refusals[3]->code);
    }

    public function testAnEmptyRegistryHasNothingToBootOrRefuse(): void
    {
        $plan = $this->plan([]);

        self::assertSame([], $plan->order);
        self::assertSame([], $plan->refusals);
    }

    public function testEveryRefusalCodeIsDeclaredInTheCatalogue(): void
    {
        foreach ([ModuleRefusal::CODE_MISSING, ModuleRefusal::CODE_CYCLE, ModuleRefusal::CODE_UNAVAILABLE] as $code) {
            self::assertArrayHasKey($code, Catalogue::ENTRIES);
        }
    }

    /**
     * @param array<string, list<string>> $graph module key => the keys it depends on, in registration order
     */
    private function plan(array $graph): ModuleBootPlan
    {
        $manifests = [];

        foreach ($graph as $key => $modules) {
            $manifests[] = new ModuleManifest((string) $key, '1.0.0', '*', '^8.3', [], [], $modules, []);
        }

        return (new ModuleDependencyOrder())->plan($manifests);
    }

    /**
     * @return list<string>
     */
    private function keys(ModuleBootPlan $plan): array
    {
        return array_map(static fn(ModuleRefusal $refusal): string => $refusal->key, $plan->refusals);
    }
}
