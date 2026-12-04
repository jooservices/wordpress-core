<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class DependencyDirectionTest extends TestCase
{
    public function testAC2TheSourceTreeKeepsTheDependencyDirection(): void
    {
        $sources = self::sources(dirname(__DIR__, 2) . '/src');

        self::assertNotSame([], $sources, 'The architecture suite found no source file to check.');
        self::assertSame([], DependencyRules::violations($sources));
    }

    /**
     * @return array<string, string>
     */
    private static function sources(string $directory): array
    {
        $sources = [];
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach (array_keys(iterator_to_array($files)) as $path) {
            if (pathinfo((string) $path, PATHINFO_EXTENSION) !== 'php') {
                continue;
            }

            $label = 'src' . substr((string) $path, strlen($directory));
            $sources[$label] = (string) file_get_contents((string) $path);
        }

        ksort($sources);

        return $sources;
    }
}
