<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Abilities;

use JOOservices\Core\Adapter\WordPress\Abilities\AbilityDefinition;
use JOOservices\Core\Adapter\WordPress\Abilities\AbilityRegistrationException;
use JOOservices\Core\Capability\Contract\IdempotencyRule;
use JOOservices\Core\Capability\Contract\SideEffectClass;
use JOOservices\Core\Capability\Schema\SchemaLoader;
use PHPUnit\Framework\TestCase;

final class AbilityDefinitionTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/joos-abilities-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testTheSchemasComeFromTheContractAndTheMetaFromItsExposureAndSideEffect(): void
    {
        $this->write('input.json', '{"type":"object","properties":{"id":{"type":"integer"}},"required":["id"]}');
        $this->write('output.json', '{"type":"object","properties":{"name":{"type":"string"}}}');
        $execute = static fn (): string => 'executed';
        $permission = static fn (): bool => true;

        $arguments = $this->definition()->arguments(
            AbilityContracts::make(sideEffect: SideEffectClass::LOCAL_WRITE),
            'joos',
            $execute,
            $permission,
        );

        self::assertSame(
            ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']],
            $arguments['input_schema'],
        );
        self::assertSame(
            ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
            $arguments['output_schema'],
        );
        self::assertSame('joos', $arguments['category']);
        self::assertSame($execute, $arguments['execute_callback']);
        self::assertSame($permission, $arguments['permission_callback']);
        self::assertSame(
            [
                'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
                'show_in_rest' => true,
            ],
            $arguments['meta'],
        );
    }

    public function testTheLoaderSynthesisedIdIsNotPassedOn(): void
    {
        $this->write('input.json', '{"type":"object"}');
        $this->write('output.json', '{"type":"object"}');

        $arguments = $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());

        self::assertSame(['type' => 'object'], $arguments['input_schema']);
        self::assertSame(['type' => 'object'], $arguments['output_schema']);
    }

    public function testAnEmptyObjectInsideASchemaSurvivesTheConversion(): void
    {
        $this->write('input.json', '{"type":"object","properties":{},"enum":[1,"a",null]}');
        $this->write('output.json', '{"type":"object"}');

        $arguments = $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());

        self::assertSame(
            ['type' => 'object', 'properties' => [], 'enum' => [1, 'a', null]],
            $arguments['input_schema'],
        );
    }

    public function testAnEnabledAbilityThatIsNotShownInRestSaysSo(): void
    {
        $this->write('input.json', '{"type":"object"}');
        $this->write('output.json', '{"type":"object"}');

        $arguments = $this->definition()->arguments(
            AbilityContracts::make(showInRest: false),
            'joos',
            $this->noop(),
            $this->noop(),
        );

        self::assertIsArray($arguments['meta']);
        self::assertFalse($arguments['meta']['show_in_rest']);
    }

    public function testLabelAndDescriptionAreTakenFromTheInputSchemaFirst(): void
    {
        $this->write('input.json', '{"title":"Read a profile","description":"Returns one profile."}');
        $this->write('output.json', '{"title":"Profile","description":"A profile."}');

        $arguments = $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());

        self::assertSame('Read a profile', $arguments['label']);
        self::assertSame('Returns one profile.', $arguments['description']);
    }

    public function testLabelAndDescriptionFallBackToTheOutputSchema(): void
    {
        $this->write('input.json', '{"type":"object"}');
        $this->write('output.json', '{"title":"Profile","description":"A profile."}');

        $arguments = $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());

        self::assertSame('Profile', $arguments['label']);
        self::assertSame('A profile.', $arguments['description']);
    }

    public function testAnEmptyOrNonStringTitleAndDescriptionAreIgnored(): void
    {
        $this->write('input.json', '{"title":"","description":7}');
        $this->write('output.json', '{"type":"object"}');

        $arguments = $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());

        self::assertSame('profile.get@v1', $arguments['label']);
        self::assertSame(
            'Runs the profile.get capability, version 1. It has no side effects.',
            $arguments['description'],
        );
    }

    public function testTheGeneratedDescriptionNamesEachSideEffect(): void
    {
        $this->write('input.json', '{"type":"object"}');
        $this->write('output.json', '{"type":"object"}');
        $expected = [
            [SideEffectClass::PURE, 'It has no side effects.'],
            [SideEffectClass::LOCAL_WRITE, 'It writes to this site.'],
            [SideEffectClass::EXTERNAL, 'It acts on a system outside this site.'],
            [SideEffectClass::MIXED, 'It writes to this site and acts on a system outside it.'],
        ];

        foreach ($expected as [$class, $sentence]) {
            $arguments = $this->definition()->arguments(
                AbilityContracts::make(sideEffect: $class, idempotency: IdempotencyRule::NONE),
                'joos',
                $this->noop(),
                $this->noop(),
            );

            self::assertSame('Runs the profile.get capability, version 1. ' . $sentence, $arguments['description']);
        }
    }

    public function testASchemaThatIsNotAnObjectCannotBeExposed(): void
    {
        $this->write('input.json', 'true');
        $this->write('output.json', '{"type":"object"}');

        $this->expectException(AbilityRegistrationException::class);
        $this->expectExceptionMessage('input.json');

        $this->definition()->arguments(AbilityContracts::make(), 'joos', $this->noop(), $this->noop());
    }

    private function definition(): AbilityDefinition
    {
        return new AbilityDefinition(new SchemaLoader('https://schemas.example.test/core/', $this->directory));
    }

    private function noop(): callable
    {
        return static fn (): bool => true;
    }

    private function write(string $file, string $contents): void
    {
        file_put_contents($this->directory . '/' . $file, $contents);
    }
}
