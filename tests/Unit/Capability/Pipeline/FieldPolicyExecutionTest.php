<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pipeline;

use JOOservices\Core\Capability\Contract\FieldPolicy;
use JOOservices\Core\Capability\Contract\FieldRule;
use JOOservices\Core\Capability\Contract\PolicyRequirement;
use JOOservices\Core\Capability\Pipeline\ExecutionStage;
use JOOservices\Core\Capability\Pipeline\FieldPolicyExecution;
use JOOservices\Core\Capability\Pipeline\PipelineResponse;
use JOOservices\Core\Capability\Pipeline\ResolvedActors;
use JOOservices\Core\Identity\Actor;
use JOOservices\Core\Identity\Mechanism;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldPolicyExecutionTest extends TestCase
{
    private const BODY = ['title' => 'Hello', 'email' => 'a@example.test', 'notes' => 'internal', 'cost' => 9];

    /**
     * @return iterable<string, array{?Actor, list<string>}>
     */
    public static function actors(): iterable
    {
        yield 'administrator' => [Actor::authenticated(1, Mechanism::COOKIE), ['title', 'email', 'notes', 'cost']];
        yield 'subscriber' => [Actor::authenticated(2, Mechanism::APPLICATION_PASSWORD), ['title', 'email']];
        yield 'anonymous' => [Actor::anonymous(), ['title']];
        yield 'nobody recorded' => [null, ['title']];
    }

    /**
     * @param list<string> $visible
     */
    #[DataProvider('actors')]
    public function testEachActorSeesExactlyTheFieldsItsPoliciesAllow(?Actor $actor, array $visible): void
    {
        $actors = new ResolvedActors();
        $context = IdentityFixtures::context('public', $this->fieldPolicy());

        if ($actor !== null) {
            $actors->remember($context, $actor);
        }

        $stage = $this->stage($actors, new FixedExecution(PipelineResponse::success(self::BODY)));
        $response = $stage->process($context);

        self::assertNotNull($response);
        self::assertNull($response->problemCode);
        self::assertSame($visible, array_keys((array) $response->body));
        self::assertSame(array_intersect_key(self::BODY, array_flip($visible)), $response->body);
    }

    public function testAFieldWithoutARuleAndAnAbsentRuledFieldAreBothLeftAlone(): void
    {
        $actors = new ResolvedActors();
        $context = IdentityFixtures::context('public', $this->fieldPolicy());
        $actors->remember($context, Actor::authenticated(2, Mechanism::COOKIE));
        $stage = $this->stage($actors, new FixedExecution(PipelineResponse::success(['title' => 'x'])));

        self::assertSame(['title' => 'x'], $stage->process($context)?->body);
    }

    public function testARefusalPassesThroughUntouched(): void
    {
        $refusal = PipelineResponse::refusal('joos.not_found');
        $stage = $this->stage(new ResolvedActors(), new FixedExecution($refusal));

        self::assertSame($refusal, $stage->process(IdentityFixtures::context('public', $this->fieldPolicy())));
    }

    public function testABodyThatIsNotAFieldMapPassesThroughUntouched(): void
    {
        $stage = $this->stage(new ResolvedActors(), new FixedExecution(PipelineResponse::success('plain')));

        self::assertSame('plain', $stage->process(IdentityFixtures::context('public', $this->fieldPolicy()))?->body);
    }

    public function testAnInnerStageThatDoesNotAnswerLeavesTheChainWithoutAResponse(): void
    {
        $stage = $this->stage(new ResolvedActors(), new FixedExecution(null));

        self::assertNull($stage->process(IdentityFixtures::context('public', $this->fieldPolicy())));
        self::assertInstanceOf(ExecutionStage::class, $stage);
    }

    private function stage(ResolvedActors $actors, FixedExecution $inner): FieldPolicyExecution
    {
        $authority = new FakeAuthority([1 => ['read', 'manage_options'], 2 => ['read']]);

        return new FieldPolicyExecution($inner, $actors, $authority);
    }

    private function fieldPolicy(): FieldPolicy
    {
        return new FieldPolicy(
            new FieldRule('email', new PolicyRequirement('read')),
            new FieldRule('notes', new PolicyRequirement('manage_options')),
            new FieldRule('cost', new PolicyRequirement('manage_options')),
            new FieldRule('absent', new PolicyRequirement('manage_options')),
        );
    }
}
