<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools;

use JOOservices\Core\Capability\Contract\CapabilityContract;
use JOOservices\Core\Capability\Registry\CoreCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * The phase is only demonstrable if the demo still demonstrates it. These checks fail when
 * the demo stops covering an acceptance criterion, or when the evidence file stops matching
 * what Core actually ships, which is the way a phase closes with nothing to look at.
 */
final class DemoPhase1Test extends TestCase
{
    private string $demo;

    private string $evidence;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);
        $this->demo = (string) file_get_contents($root . '/tools/demo-phase1');
        $this->evidence = (string) file_get_contents($root . '/docs/evidence/phase-1.md');
    }

    public function testTheDemoIsExecutableAndTakesNoArguments(): void
    {
        $path = dirname(__DIR__, 3) . '/tools/demo-phase1';

        self::assertFileExists($path);
        self::assertTrue(is_executable($path), 'tools/demo-phase1 must be executable.');
        self::assertStringContainsString('This command does not accept arguments.', $this->demo);
    }

    public function testTheDemoCoversEveryAcceptanceCriterion(): void
    {
        // AC1 three surfaces, AC2 the schema before and after, AC3 a problem document and
        // the boundary gate, AC4 the teardown and its verification.
        $covered = [
            'resolved from the registry by key and version',
            'wp joos core migrate',
            '/wp-json/joos/v1/capabilities/settings/get/v1',
            'wp-abilities/v1/abilities/joos/settings-get-v1/run',
            'wp joos core',
            'problem document',
            'boundary',
            'verify_teardown',
        ];

        foreach ($covered as $needle) {
            self::assertStringContainsString($needle, $this->demo, $needle);
        }
    }

    public function testTheDemoRemovesTheViolationItWritesWhateverHappens(): void
    {
        // A demo that left a deliberate boundary violation behind would break the next
        // build it ran in.
        self::assertSame(2, substr_count($this->demo, 'rm -f "$violation"'));
    }

    public function testTheEvidenceNamesTheCapabilityTheDemoCalls(): void
    {
        // The evidence is the record of one run, so it names what that run called, not
        // every capability a later phase adds. What must stay true is that the
        // capability the demo dispatches is one Core really ships.
        $called = 'settings.get@v1';
        $shipped = array_map(
            static fn (CapabilityContract $contract): string => $contract->key->toString(),
            CoreCapabilities::contracts(),
        );

        self::assertContains($called, $shipped);
        self::assertStringContainsString($called, $this->demo);
        self::assertStringContainsString($called, $this->evidence);
    }

    public function testTheEvidenceShowsTheThreeSurfacesAgreeing(): void
    {
        // The same value under all three headings is the phase's whole claim.
        self::assertSame(
            3,
            substr_count($this->evidence, '"value":"Core Integration Test"')
                + substr_count($this->evidence, '"value": "Core Integration Test"'),
        );
    }

    public function testTheEvidenceRecordsTheTeardownVerification(): void
    {
        self::assertStringContainsString('Teardown verification: PASS', $this->evidence);
    }
}
