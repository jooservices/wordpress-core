<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Transients;

use JOOservices\Core\Adapter\WordPress\Transients\WordPressTransientWriter;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class WordPressTransientWriterTest extends TestCase
{
    public function testItStoresTheValueWithTheLifetimeItWasGiven(): void
    {
        require_once __DIR__ . '/../../../Fixtures/transients.php';
        $GLOBALS['joos_transients'] = [];
        $GLOBALS['joos_transient_writes'] = [];

        $writer = new WordPressTransientWriter();

        self::assertTrue($writer->write('update_core', '6.0', 60));
        self::assertSame([['update_core', '6.0', 60]], $GLOBALS['joos_transient_writes']);
        self::assertSame('6.0', $this->stored('update_core'));
    }

    public function testARefusedWriteIsPassedThroughAsFalse(): void
    {
        require_once __DIR__ . '/../../../Fixtures/transients.php';
        $GLOBALS['joos_transients'] = [];
        $GLOBALS['joos_transient_refuse'] = ['update_core'];

        self::assertFalse((new WordPressTransientWriter())->write('update_core', '6.1', 60));
    }

    public function testItRemovesATransientAndAnswersFalseWhenThereIsNone(): void
    {
        require_once __DIR__ . '/../../../Fixtures/transients.php';
        $GLOBALS['joos_transients'] = ['update_plugins' => ['value' => '1.2', 'expires_at' => null]];

        $writer = new WordPressTransientWriter();

        self::assertTrue($writer->delete('update_plugins'));
        self::assertFalse($this->holds('update_plugins'));
        self::assertFalse($writer->delete('update_plugins'));
    }

    /**
     * The value the fixture holds for the key, so a test can say what was stored
     * without reading a $GLOBALS entry whose shape PHPStan cannot see.
     */
    private function stored(string $key): mixed
    {
        $stored = $GLOBALS['joos_transients'] ?? [];
        self::assertIsArray($stored);
        $entry = $stored[$key] ?? null;
        self::assertIsArray($entry);

        return $entry['value'] ?? null;
    }

    private function holds(string $key): bool
    {
        $stored = $GLOBALS['joos_transients'] ?? [];
        self::assertIsArray($stored);

        return array_key_exists($key, $stored);
    }
}
