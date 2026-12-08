<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Pagination;

use JOOservices\Core\Adapter\WordPress\Pagination\WordPressCursorSigner;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressCursorSignerTest extends TestCase
{
    public function testItSignsWithTheSitesOwnSecretAndAcceptsOnlyItsOwnSignature(): void
    {
        require_once __DIR__ . '/../../../Fixtures/wordpress-salt.php';
        $GLOBALS['joos_salt'] = 'this-site';
        $signer = new WordPressCursorSigner();

        $signature = $signer->sign('c1.payload');

        self::assertTrue($signer->verify('c1.payload', $signature));
        self::assertFalse($signer->verify('c1.another-payload', $signature));
    }

    public function testACursorFromAnotherSiteIsNotAcceptedHere(): void
    {
        // The secret is the installation's own, so a cursor issued elsewhere is refused
        // without Core storing a key or remembering what it handed out.
        require_once __DIR__ . '/../../../Fixtures/wordpress-salt.php';
        $GLOBALS['joos_salt'] = 'another-site';
        $elsewhere = (new WordPressCursorSigner())->sign('c1.payload');

        $GLOBALS['joos_salt'] = 'this-site';

        self::assertFalse((new WordPressCursorSigner())->verify('c1.payload', $elsewhere));
    }
}
