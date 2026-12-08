<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Transients;

use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Container\CoreServiceGraph;
use PHPUnit\Framework\TestCase;

/**
 * The transient schemas carry the lifetime a write needs and refuse a shape the
 * handler would otherwise have to turn into an internal fault.
 */
final class TransientSchemaTest extends TestCase
{
    public function testAGetAndADeleteRequireAKeyAndNothingElse(): void
    {
        self::assertSame([], $this->pointers('schemas/transients/get-input.json', ['key' => 'update_core']));
        self::assertSame([], $this->pointers('schemas/transients/delete-input.json', ['key' => 'update_core']));
        self::assertNotSame([], $this->pointers('schemas/transients/get-input.json', [
            'key' => 'update_core',
            'extra' => 1,
        ]));
        self::assertNotSame([], $this->pointers('schemas/transients/get-input.json', []));
    }

    public function testASetRequiresAValueAndANonNegativeExpiration(): void
    {
        self::assertSame([], $this->pointers('schemas/transients/set-input.json', [
            'key' => 'update_core',
            'value' => '6.0',
            'expiration' => 0,
        ]));

        foreach (
            [
                ['key' => 'update_core', 'value' => '6.0'],
                ['key' => 'update_core', 'expiration' => 0],
                ['key' => 'update_core', 'value' => '6.0', 'expiration' => '0'],
                ['key' => 'update_core', 'value' => '6.0', 'expiration' => -1],
                ['key' => 'update_core', 'value' => '6.0', 'expiration' => 1.5],
            ] as $input
        ) {
            self::assertNotSame([], $this->pointers('schemas/transients/set-input.json', $input));
        }
    }

    public function testASetAcceptsNullAndArrayValuesTheWayASettingsWriteDoes(): void
    {
        self::assertSame([], $this->pointers('schemas/transients/set-input.json', [
            'key' => 'update_core',
            'value' => null,
            'expiration' => 30,
        ]));
        self::assertSame([], $this->pointers('schemas/transients/set-input.json', [
            'key' => 'update_core',
            'value' => ['latest' => '6.0'],
            'expiration' => 30,
        ]));
    }

    public function testTheOutputsKeepTheLifetimeAndTheKeyAsTheyWereSent(): void
    {
        self::assertSame([], $this->pointers('schemas/transients/get-output.json', [
            'key' => 'update_core',
            'value' => false,
        ]));
        self::assertSame([], $this->pointers('schemas/transients/set-output.json', [
            'key' => 'update_core',
            'value' => '6.0',
            'expiration' => 60,
        ]));
        self::assertSame([], $this->pointers('schemas/transients/delete-output.json', ['key' => 'update_core']));
        self::assertNotSame([], $this->pointers('schemas/transients/set-output.json', [
            'key' => 'update_core',
            'value' => '6.0',
        ]));
    }

    /**
     * @return list<string>
     */
    private function pointers(string $schema, mixed $payload): array
    {
        $loader = CoreServiceGraph::schemaLoader();
        $pointers = [];

        foreach ((new SchemaValidator($loader))->validate($payload, $loader->load($schema)) as $violation) {
            $pointers[] = $violation->pointer;
        }

        return $pointers;
    }
}
