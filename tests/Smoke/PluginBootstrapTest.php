<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Smoke;

use PHPUnit\Framework\TestCase;

final class PluginBootstrapTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        DisposableSite::requireRunning();
        DisposableSite::installPlugin();
        DisposableSite::activatePlugin();
        DisposableSite::installWebProbe();
    }

    public static function tearDownAfterClass(): void
    {
        DisposableSite::removeWebProbe();
        parent::tearDownAfterClass();
    }

    public function testPluginIsActive(): void
    {
        self::assertTrue(DisposableSite::pluginIsActive());
    }

    public function testBootstrapBootsTheKernelInsideWordPress(): void
    {
        self::assertStringContainsString("kernel=booted\n", DisposableSite::kernelBootedInFreshLoad());

        $response = DisposableSite::webRequest();

        self::assertSame(200, $response['status'], $response['body']);
        self::assertStringNotContainsString('Fatal error', $response['body']);
        self::assertStringNotContainsString('critical error', strtolower($response['body']));
        self::assertSame('kernel=booted', $response['probe']);
    }

    public function testUnsupportedWordPressVersionDoesNotFatal(): void
    {
        foreach (['6.8.9' => '6.8.9', 'not a string' => null] as $label => $version) {
            $result = DisposableSite::includeBootstrapAtWordPressVersion($version);

            self::assertSame(0, $result['exitCode'], $label . "\n" . $result['stderr']);
            self::assertStringContainsString("no-fatal\n", $result['stdout']);
            self::assertStringNotContainsString('Fatal error', $result['stderr']);
        }
    }

    public function testUnsupportedPhpVersionDoesNotFatal(): void
    {
        $result = DisposableSite::includeBootstrapOnPhp82();

        self::assertSame(0, $result['exitCode'], $result['stderr']);
        self::assertStringContainsString("no-fatal\n", $result['stdout']);
        self::assertStringNotContainsString('Fatal error', $result['stderr']);
        self::assertStringNotContainsString('Fatal error', $result['stdout']);
    }

    public function testDirectAccessExitsWithoutAFatal(): void
    {
        $result = DisposableSite::directAccess();

        self::assertSame(0, $result['exitCode'], $result['stderr']);
        self::assertStringNotContainsString('Fatal error', $result['stdout']);
        self::assertStringNotContainsString('Fatal error', $result['stderr']);
    }

    public function testDisposableSiteReportsWordPressAndPhp(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', DisposableSite::wordpressVersion());
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', DisposableSite::phpVersion());
    }
}
