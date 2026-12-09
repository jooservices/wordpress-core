<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tokens;

use JOOservices\Core\Capability\Contract\CapabilityKey;
use JOOservices\Core\Capability\Schema\SchemaValidator;
use JOOservices\Core\Container\CoreServiceGraph;
use PHPUnit\Framework\TestCase;

/**
 * The shape token.issue@v1 accepts.
 *
 * The one rule worth a test of its own is the grammar of a capability key: the schema
 * refuses a scope before the handler sees it, so a key this installation registers and
 * the schema rejects would be a capability nobody could ever put in a token.
 */
final class TokenSchemaTest extends TestCase
{
    private const INPUT = 'schemas/tokens/issue-input.json';

    public function testEveryKeyACapabilityMayCarryIsAcceptedInAScope(): void
    {
        // Each of these is a key CapabilityKey::fromString() accepts, so each is a key a
        // contract may be registered under.
        foreach (['settings.get@v1', 'cache-flush@v1', 'profile.2@v1', 'a_b.c-1@v12'] as $key) {
            self::assertSame($key, CapabilityKey::fromString($key)->toString());
            self::assertSame(
                [],
                $this->pointers(['label' => 'An integration', 'capabilities' => [$key]]),
                $key . ' is a registrable key the schema refused.',
            );
        }
    }

    public function testWhatIsNotACapabilityKeyIsRefused(): void
    {
        foreach (['Settings.get@v1', 'settings.get', 'settings.get@v0', '.get@v1', 'settings..get@v1'] as $key) {
            self::assertNotSame(
                [],
                $this->pointers(['label' => 'An integration', 'capabilities' => [$key]]),
                $key . ' is not a capability key and was accepted.',
            );
        }
    }

    public function testAScopeIsAListOfAtLeastOneDistinctKey(): void
    {
        self::assertNotSame([], $this->pointers(['label' => 'An integration', 'capabilities' => []]));
        self::assertNotSame([], $this->pointers(['label' => 'An integration']));
        self::assertNotSame([], $this->pointers(['capabilities' => ['settings.get@v1']]));
        self::assertNotSame([], $this->pointers([
            'label' => 'An integration',
            'capabilities' => ['settings.get@v1', 'settings.get@v1'],
        ]));
    }

    /**
     * @return list<string>
     */
    private function pointers(mixed $payload): array
    {
        $loader = CoreServiceGraph::schemaLoader();
        $pointers = [];

        foreach ((new SchemaValidator($loader))->validate($payload, $loader->load(self::INPUT)) as $violation) {
            $pointers[] = $violation->pointer;
        }

        return $pointers;
    }
}
