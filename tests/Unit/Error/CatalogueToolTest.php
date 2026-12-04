<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Error;

use PHPUnit\Framework\TestCase;

/**
 * The generator and checker behind `make error-catalogue` and `make error-catalogue-check`.
 */
final class CatalogueToolTest extends TestCase
{
    private const TOOL = __DIR__ . '/../../../tools/generate-error-catalogue';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/joos-catalogue-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testTheCheckedInCatalogueIsCurrent(): void
    {
        [$status, $output] = $this->runTool(['--check'], false);

        self::assertSame(0, $status, $output);
    }

    public function testGeneratesAFileThatTheCheckAccepts(): void
    {
        $this->writeDeclaration([
            ['code' => 'joos.a', 'title' => 'A', 'status' => 400, 'detail' => "It's A."],
            ['code' => 'joos.b.c', 'title' => 'B', 'status' => 503, 'detail' => 'B.'],
        ]);

        [$status] = $this->runTool([]);
        self::assertSame(0, $status);

        $generated = (string) file_get_contents($this->dir . '/Catalogue.php');
        self::assertStringContainsString("'joos.a' => [", $generated);
        self::assertStringContainsString("'detail' => 'It\\'s A.'", $generated);
        self::assertSame(0, $this->runTool(['--check'])[0]);
    }

    public function testRefusesADuplicateCode(): void
    {
        $this->writeDeclaration([
            ['code' => 'joos.a', 'title' => 'A', 'status' => 400, 'detail' => 'A.'],
            ['code' => 'joos.a', 'title' => 'Again', 'status' => 409, 'detail' => 'Again.'],
        ]);

        foreach ([[], ['--check']] as $arguments) {
            [$status, $output] = $this->runTool($arguments);

            self::assertSame(1, $status);
            self::assertStringContainsString('duplicate code joos.a', $output);
        }
        self::assertFileDoesNotExist($this->dir . '/Catalogue.php');
    }

    public function testRefusesAMalformedDeclaration(): void
    {
        $cases = [
            'bad prefix' => [['code' => 'joo.a', 'title' => 'A', 'status' => 400, 'detail' => 'A.'], 'code'],
            'upper case' => [['code' => 'joos.A', 'title' => 'A', 'status' => 400, 'detail' => 'A.'], 'code'],
            'empty title' => [['code' => 'joos.a', 'title' => '', 'status' => 400, 'detail' => 'A.'], 'title'],
            'empty detail' => [['code' => 'joos.a', 'title' => 'A', 'status' => 400, 'detail' => ''], 'detail'],
            'status 200' => [['code' => 'joos.a', 'title' => 'A', 'status' => 200, 'detail' => 'A.'], 'status'],
            'status text' => [['code' => 'joos.a', 'title' => 'A', 'status' => '400', 'detail' => 'A.'], 'status'],
            'not an object' => ['joos.a', 'entry 0'],
        ];

        foreach ($cases as $label => [$entry, $member]) {
            $this->writeDeclaration([$entry]);
            [$status, $output] = $this->runTool([]);

            self::assertSame(1, $status, $label);
            self::assertStringContainsString($member, $output, $label);
        }
    }

    public function testRefusesAnUnreadableOrEmptyDeclaration(): void
    {
        foreach ([null, '{not json', '[]', '{"a": 1}'] as $content) {
            if ($content !== null) {
                file_put_contents($this->dir . '/catalogue.json', $content);
            }

            [$status] = $this->runTool([]);
            self::assertSame(1, $status, (string) $content);
        }
    }

    public function testCheckFailsWhenTheGeneratedFileIsStaleOrMissing(): void
    {
        $this->writeDeclaration([['code' => 'joos.a', 'title' => 'A', 'status' => 400, 'detail' => 'A.']]);

        [$status, $output] = $this->runTool(['--check']);
        self::assertSame(1, $status);
        self::assertStringContainsString('stale', $output);

        $this->runTool([]);
        file_put_contents($this->dir . '/Catalogue.php', '<?php // edited by hand');
        self::assertSame(1, $this->runTool(['--check'])[0]);
    }

    /** @param list<mixed> $entries */
    private function writeDeclaration(array $entries): void
    {
        file_put_contents($this->dir . '/catalogue.json', json_encode($entries, JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<string> $flags
     * @param bool $scratch use the scratch files rather than the checked-in ones
     * @return array{int, string}
     */
    private function runTool(array $flags, bool $scratch = true): array
    {
        $command = array_merge(
            [PHP_BINARY, self::TOOL],
            $flags,
            $scratch ? [$this->dir . '/catalogue.json', $this->dir . '/Catalogue.php'] : [],
        );
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $status = proc_close($process);

        return [$status, $output];
    }

    public function testTheProjectCheckRefusesACodeUsedWithoutBeingDeclared(): void
    {
        // Without this the catalogue is the one source of every code only by convention:
        // a joos.* code written straight into a class is tested, shipped and never
        // described, and a transport asked to render it answers joos.internal instead.
        $file = dirname(__DIR__, 3) . '/src/Module/ManifestException.php';
        $original = (string) file_get_contents($file);

        try {
            file_put_contents($file, str_replace(
                "declare(strict_types=1);",
                "declare(strict_types=1);\n\n// 'joos.module.declared_nowhere'",
                $original,
            ));

            [$status, $output] = $this->runTool(['--check'], false);

            self::assertSame(1, $status, $output);
            self::assertStringContainsString('joos.module.declared_nowhere', $output);
            self::assertStringContainsString('not declared in the catalogue', $output);
        } finally {
            file_put_contents($file, $original);
        }

        self::assertSame(0, $this->runTool(['--check'], false)[0]);
    }
}
