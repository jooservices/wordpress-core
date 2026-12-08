<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Audit;

use JOOservices\Core\Audit\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class RedactorTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function secretNames(): array
    {
        return [
            'password' => ['password'],
            'camel case token' => ['refreshToken'],
            'api key with an underscore' => ['api_key'],
            'a header name' => ['Authorization'],
            'upper case' => ['SECRET'],
            'a name that contains one' => ['customer_password_hint'],
        ];
    }

    #[DataProvider('secretNames')]
    public function testAMemberWhoseNameSaysItIsASecretIsRedactedWhateverItHolds(string $name): void
    {
        // The value here is harmless; the name is what decides, because a field called
        // password holds a password even when this particular one looks like nothing.
        self::assertSame(
            [$name => Redactor::PLACEHOLDER],
            (new Redactor())->redact([$name => 'abc']),
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function secretValues(): array
    {
        return [
            'a bearer token' => ['Bearer eyJhbGciOiJIUzI1NiJ9'],
            'basic credentials' => ['Basic YWRhOmxvdmVsYWNl'],
            'a JSON web token' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2ln'],
            'a WordPress application password' => ['abcd EFGH 1234 ijkl MNOP 5678'],
        ];
    }

    #[DataProvider('secretValues')]
    public function testAValueShapedLikeACredentialIsRedactedWhateverItIsCalled(string $value): void
    {
        self::assertSame(
            ['note' => Redactor::PLACEHOLDER],
            (new Redactor())->redact(['note' => $value]),
        );
    }

    public function testAnIdentifierIsNotMistakenForASecret(): void
    {
        // A request id, a content hash and an ordinary word all survive: a rule that
        // redacted every long opaque string would hide what the trail exists to carry.
        $kept = [
            'request_id' => '0123456789abcdef0123456789abcdef',
            'sha' => 'da39a3ee5e6b4b0d3255bfef95601890afd80709',
            'name' => 'Ada Lovelace',
            'count' => 36,
            'flag' => true,
            'nothing' => null,
        ];

        self::assertSame($kept, (new Redactor())->redact($kept));
    }

    public function testEveryDepthOfAStructureIsRedacted(): void
    {
        $object = new stdClass();
        $object->token = 'abc';
        $object->keep = 'visible';

        $redacted = (new Redactor())->redact([
            'outer' => ['inner' => ['password' => 'abc', 'keep' => 'visible']],
            'list' => [['secret' => 'abc']],
            'object' => $object,
        ]);

        self::assertIsArray($redacted);
        self::assertSame(
            ['inner' => ['password' => Redactor::PLACEHOLDER, 'keep' => 'visible']],
            $redacted['outer'],
        );
        self::assertSame([['secret' => Redactor::PLACEHOLDER]], $redacted['list']);
        self::assertInstanceOf(stdClass::class, $redacted['object']);
        self::assertSame(Redactor::PLACEHOLDER, $redacted['object']->token);
        self::assertSame('visible', $redacted['object']->keep);
    }

    public function testAListKeepsItsPositionsWhenAMemberIsRedacted(): void
    {
        // The key of a list member is an integer and says nothing about secrecy, so the
        // member is judged by its own value.
        self::assertSame(
            ['keep', Redactor::PLACEHOLDER],
            (new Redactor())->redact(['keep', 'Bearer abc']),
        );
    }

    public function testASecretInsideASentenceIsRemovedFromText(): void
    {
        self::assertSame(
            'the call sent Authorization: ' . Redactor::PLACEHOLDER . ' and failed',
            (new Redactor())->redactText('the call sent Authorization: Bearer abc.def and failed'),
        );
    }

    public function testTextWithNothingToHideIsUnchanged(): void
    {
        self::assertSame('nothing to hide here', (new Redactor())->redactText('nothing to hide here'));
    }

    public function testAQueryParameterIsJudgedByItsNameAndByItsDecodedValue(): void
    {
        $redactor = new Redactor();

        // Percent-encoding hides a credential's shape from a plain text scan, so the
        // value is decoded before it is judged, and the name is read as a name.
        self::assertSame(
            '/x?api_key=' . Redactor::PLACEHOLDER . '&key=blogname&h=' . Redactor::PLACEHOLDER,
            $redactor->redactUrl('/x?api_key=abc&key=blogname&h=Bearer%20abc'),
        );
        self::assertSame('/x?flag', $redactor->redactUrl('/x?flag'));
        self::assertSame('/x', $redactor->redactUrl('/x'));
    }

    public function testAWholeValueGivenWithoutANameIsStillJudgedByItsShape(): void
    {
        self::assertSame(Redactor::PLACEHOLDER, (new Redactor())->redact('Bearer abc'));
        self::assertSame('ordinary', (new Redactor())->redact('ordinary'));
    }
}
