<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Proves the rules are able to fail: each case feeds the rules a source that breaks
 * (or keeps) the dependency direction and checks what is reported, so a green run on
 * the real source tree means something.
 */
final class DependencyRulesTest extends TestCase
{
    private static function source(string $namespace, string $body): string
    {
        $header = "<?php\n\ndeclare(strict_types=1);\n\n";

        return $header . 'namespace JOOservices\\Core\\' . $namespace . ";\n\n" . $body . "\n";
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    private static function cases(): iterable
    {
        yield 'domain imports the adapter' => [
            'Domain\\Content',
            implode("\n", [
                'use JOOservices\\Core\\Adapter\\WordPress\\Content\\Gateway;',
                '',
                'final class Post {}',
            ]),
            [
                'src/File.php:7 Domain must not depend on Adapter '
                . '(JOOservices\\Core\\Adapter\\WordPress\\Content\\Gateway)',
            ],
        ];
        yield 'domain refers to a port by full name' => [
            'Domain\\Content',
            implode("\n", [
                'final class Post',
                '{',
                '    public function run(): \\JOOservices\\Core\\Port\\ContentPort {}',
                '}',
            ]),
            [
                'src/File.php:9 Domain must not depend on Port (JOOservices\\Core\\Port\\ContentPort)',
            ],
        ];
        yield 'domain refers to a class through an alias' => [
            'Domain\\Content',
            implode("\n", [
                'use JOOservices\\Core as C;',
                '',
                'final class Post',
                '{',
                '    public function run(): C\\Application\\Handler {}',
                '}',
            ]),
            [
                'src/File.php:11 Domain must not depend on Application (JOOservices\\Core\\Application\\Handler)',
            ],
        ];
        yield 'domain refers to a sibling by relative name' => [
            'Domain\\Content',
            implode("\n", [
                'final class Post',
                '{',
                '    public function run(): Shared\\Id {}',
                '}',
            ]),
            [],
        ];
        yield 'domain uses a vendor class and its own layer' => [
            'Domain\\Content',
            implode("\n", [
                'use JOOservices\\Core\\Domain\\Shared\\Id;',
                'use Psr\\Clock\\ClockInterface;',
                '',
                'final class Post {}',
            ]),
            [],
        ];
        yield 'port imports application' => [
            'Port',
            implode("\n", [
                'use JOOservices\\Core\\Application\\Handler;',
                '',
                'interface ContentPort {}',
            ]),
            [
                'src/File.php:7 Port must not depend on Application (JOOservices\\Core\\Application\\Handler)',
            ],
        ];
        yield 'port imports domain' => [
            'Port',
            implode("\n", [
                'use JOOservices\\Core\\Domain\\Content\\Post;',
                '',
                'interface ContentPort {}',
            ]),
            [],
        ];
        yield 'application imports the adapter' => [
            'Application\\Content',
            implode("\n", [
                'use JOOservices\\Core\\Adapter\\WordPress\\Content\\Gateway;',
                '',
                'final class Publish {}',
            ]),
            [
                'src/File.php:7 Application must not depend on Adapter '
                . '(JOOservices\\Core\\Adapter\\WordPress\\Content\\Gateway)',
            ],
        ];
        yield 'application imports persistence' => [
            'Application\\Content',
            implode("\n", [
                'use JOOservices\\Core\\Persistence\\UnitOfWork;',
                '',
                'final class Publish {}',
            ]),
            [
                'src/File.php:7 Application must not depend on Persistence '
                . '(JOOservices\\Core\\Persistence\\UnitOfWork)',
            ],
        ];
        yield 'application imports port, domain and capability' => [
            'Application\\Content',
            implode("\n", [
                'use JOOservices\\Core\\{Port\\ContentPort, Domain\\Content\\Post as Entity};',
                'use JOOservices\\Core\\Capability\\Dispatcher;',
                '',
                'final class Publish {}',
            ]),
            [],
        ];
        yield 'capability imports the adapter' => [
            'Capability',
            implode("\n", [
                'use JOOservices\\Core\\Adapter\\InMemory\\Store;',
                '',
                'final class Registry {}',
            ]),
            [
                'src/File.php:7 Capability must not depend on Adapter '
                . '(JOOservices\\Core\\Adapter\\InMemory\\Store)',
            ],
        ];
        yield 'middleware imports application and policy' => [
            'Middleware',
            implode("\n", [
                'use JOOservices\\Core\\Application\\Handler;',
                'use JOOservices\\Core\\Policy\\PolicyRegistry;',
                '',
                'final class Authenticate {}',
            ]),
            [],
        ];
        yield 'adapter may import anything of ours' => [
            'Adapter\\WordPress\\Content',
            implode("\n", [
                'use JOOservices\\Core\\Port\\ContentPort;',
                'use JOOservices\\Core\\Adapter\\InMemory\\Store;',
                '',
                'final class Gateway {}',
            ]),
            [],
        ];
        yield 'closure use is not an import, function and const imports are' => [
            'Domain\\Content',
            implode("\n", [
                'use function JOOservices\\Core\\Port\\helper;',
                '',
                'final class Post',
                '{',
                '    public function run(): void',
                '    {',
                '        $x = 1;',
                '        $f = static function () use ($x): void {};',
                '    }',
                '}',
            ]),
            [
                'src/File.php:7 Domain must not depend on Port (JOOservices\\Core\\Port\\helper)',
            ],
        ];
        yield 'global namespace is ignored' => [
            '',
            implode("\n", [
                'use JOOservices\\Core\\Adapter\\WordPress\\Content\\Gateway;',
                '',
                'final class Boot {}',
            ]),
            [],
        ];
    }

    public function testAC2TheRulesReportOnlyRealViolations(): void
    {
        foreach (self::cases() as $case => [$namespace, $body, $expected]) {
            $source = $namespace === ''
                ? "<?php\n\ndeclare(strict_types=1);\n\n" . $body . "\n"
                : self::source($namespace, $body);

            self::assertSame($expected, DependencyRules::violations(['src/File.php' => $source]), $case);
        }
    }

    public function testAC2ASourceWithoutNamespaceBraceFormIsStillRead(): void
    {
        $scan = DependencyScanner::scan("<?php\nnamespace {\n}\n");

        self::assertSame('', $scan['namespace']);
        self::assertSame([], $scan['references']);
    }
}
