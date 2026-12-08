<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Capability\Pagination;

use JOOservices\Core\Capability\Pagination\Cursor;
use JOOservices\Core\Error\ProblemException;
use PHPUnit\Framework\TestCase;

final class CursorTest extends TestCase
{
    private const BINDING = "jobs.list@v1\0{\"status\":\"pending\"}";

    public function testACursorComesBackAsThePositionItWasMadeFrom(): void
    {
        $signer = new TestSigner();

        $encoded = (new Cursor('row-42'))->encode($signer, self::BINDING);

        self::assertSame('row-42', Cursor::decode($encoded, $signer, self::BINDING)->after);
    }

    public function testTheCursorSaysNothingAboutThePositionItHolds(): void
    {
        // It is opaque so a caller cannot come to depend on what is inside it, which is
        // what lets the position change shape later without breaking every client.
        $encoded = (new Cursor('row-42'))->encode(new TestSigner(), self::BINDING);

        self::assertStringNotContainsString('row-42', $encoded);
    }

    public function testATamperedCursorIsRefusedRatherThanMisread(): void
    {
        $signer = new TestSigner();
        $encoded = (new Cursor('row-42'))->encode($signer, self::BINDING);
        [$version, $after, $binding, $signature] = explode('.', $encoded);
        $forged = $version . '.' . rtrim(strtr(base64_encode('row-9999'), '+/', '-_'), '=')
            . '.' . $binding . '.' . $signature;

        $this->expectException(ProblemException::class);

        try {
            Cursor::decode($forged, $signer, self::BINDING);
        } catch (ProblemException $refusal) {
            self::assertSame('joos.cursor.invalid', $refusal->problemCode());
            throw $refusal;
        }
    }

    public function testACursorFromAnotherRequestIsRefused(): void
    {
        $signer = new TestSigner();
        $encoded = (new Cursor('row-42'))->encode($signer, self::BINDING);

        $this->expectException(ProblemException::class);
        Cursor::decode($encoded, $signer, "jobs.list@v1\0{\"status\":\"failed\"}");
    }

    public function testACursorFromAnotherSiteIsRefused(): void
    {
        $encoded = (new Cursor('row-42'))->encode(new TestSigner('another-site'), self::BINDING);

        $this->expectException(ProblemException::class);
        Cursor::decode($encoded, new TestSigner(), self::BINDING);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformed(): array
    {
        return [
            'empty' => [''],
            'not four parts' => ['c1.abc'],
            'another version' => ['c0.YWJj.YWJj.YWJj'],
            'not base64' => ['c1.!!!.!!!.!!!'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformed')]
    public function testAnythingThatIsNotACursorIsRefusedTheSameWay(string $encoded): void
    {
        // Every failure is one refusal, because telling a caller which part was wrong
        // helps nobody but someone probing.
        $this->expectException(ProblemException::class);
        Cursor::decode($encoded, new TestSigner(), self::BINDING);
    }
}
