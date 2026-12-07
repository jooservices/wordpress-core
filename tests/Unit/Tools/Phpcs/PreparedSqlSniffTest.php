<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Tools\Phpcs;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real phpcs with the project's phpcs.xml over a snippet, so the test fails
 * if the sniff is wrong or if phpcs.xml stops wiring it: a gate that cannot fail is
 * not a gate.
 */
final class PreparedSqlSniffTest extends TestCase
{
    private const SNIFF = 'JOOservices.Persistence.PreparedSql';

    /**
     * @return array<string, array{string, int}> body of a method, expected number of errors
     */
    public static function violations(): array
    {
        return [
            'concatenated SQL' => ['$this->database->execute("DELETE FROM " . $table . " WHERE id = " . $id);', 1],
            'concatenation of single-quoted parts' => ["\$database->column('SELECT a FROM ' . \$table);", 1],
            'interpolated SQL' => ['$database->rows("SELECT * FROM {$table} WHERE a = $a");', 1],
            'double-quoted literal' => ['$database->row("SELECT 1");', 1],
            'variable SQL' => ['$database->execute($sql, [1]);', 1],
            'function call building SQL' => ['$database->column(sprintf(self::SQL, $a), []);', 1],
            'nullsafe call' => ['$database?->rows($sql);', 1],
            'no argument at all' => ['$database->execute();', 1],
            'a dangling namespace separator' => ['$database->execute(Foo::);', 1],
            'heredoc' => ["\$database->execute(<<<SQL\nDELETE FROM t\nSQL);", 1],
            'two violations are two errors' => ["\$database->execute(\$a);\n\$database->row(\$b);", 2],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowed(): array
    {
        return [
            'single-quoted literal' => ["\$this->database->execute('DELETE FROM %i WHERE id = %d', [\$t, 1]);"],
            'self constant' => ['$database->rows(self::SQL, [$t]);'],
            'qualified constant' => ['$database->row(\Foo\Bar::SQL, [$t]);'],
            'static constant' => ['$database->column(static::SQL);'],
            'global constant' => ['$database->column(SQL);'],
            'literal then a computed argument' => ["\$database->execute('SELECT %s', [\$a . \$b]);"],
            'another object with a method of the same name' => ['$command->execute($contract, $input);'],
            'a property called execute' => ['$database->execute;'],
            'no database receiver at all' => ['$this->execute($sql);'],
            'a function named like the method' => ['row($sql);'],
        ];
    }

    #[DataProvider('violations')]
    public function testASqlThatIsNotFixedTextFailsTheGate(string $body, int $errors): void
    {
        $found = $this->errorsIn($this->snippet($body));

        self::assertCount($errors, $found);
        self::assertSame(self::SNIFF . '.NotLiteral', $found[0]);
    }

    #[DataProvider('allowed')]
    public function testFixedTextPasses(string $body): void
    {
        self::assertSame([], $this->errorsIn($this->snippet($body)));
    }

    public function testAPortCalledSomethingElseIsJudgedByItsDeclaredType(): void
    {
        // The receiver's name was once the whole rule, so a repository that called its
        // port anything but $database or $db escaped the gate entirely.
        $code = "<?php\ndeclare(strict_types=1);\nnamespace A;\n"
            . "use JOOservices\\Core\\Persistence\\Database;\n"
            . "final class Repo\n{\n"
            . "    public function __construct(private readonly Database \$connection)\n    {\n    }\n\n"
            . "    public function go(string \$table): void\n    {\n"
            . "        \$this->connection->execute('DELETE FROM ' . \$table);\n    }\n}\n";

        self::assertSame([self::SNIFF . '.NotLiteral'], $this->errorsIn($code));
    }

    public function testAnUntypedReceiverWithAnotherNameIsNotJudged(): void
    {
        // Nothing in the file says this is the port, and a sniff cannot resolve types
        // across files: the limit is recorded rather than guessed at.
        $code = "<?php\ndeclare(strict_types=1);\nnamespace A;\nfinal class Repo\n{\n"
            . "    public function go(\$connection, string \$sql): void\n    {\n"
            . "        \$connection->execute(\$sql);\n    }\n}\n";

        self::assertSame([], $this->errorsIn($code));
    }

    public function testTheOnlyViolationInAClassImplementingDatabaseIsFoundThroughThis(): void
    {
        $code = "<?php\ndeclare(strict_types=1);\nnamespace A;\n"
            . "final class Impl implements \\JOOservices\\Core\\Persistence\\Database\n"
            . "{\n    public function go(string \$sql): void\n    {\n        \$this->column(\$sql);\n    }\n}\n";

        self::assertSame([self::SNIFF . '.NotLiteral'], $this->errorsIn($code));
    }

    public function testThisInAClassThatIsNotADatabaseIsLeftAlone(): void
    {
        $code = "<?php\ndeclare(strict_types=1);\nnamespace A;\nfinal class Other\n"
            . "{\n    public function go(string \$sql): void\n    {\n        \$this->column(\$sql);\n    }\n}\n";

        self::assertSame([], $this->errorsIn($code));
    }

    public function testThisOutsideAnyClassIsLeftAlone(): void
    {
        self::assertSame([], $this->errorsIn("<?php\n\$this->column(\$sql);\n"));
    }

    public function testTestsAreNotJudged(): void
    {
        self::assertSame([], $this->errorsIn($this->snippet('$database->execute($sql);'), 'tests/Unit/X.php'));
    }

    public function testASourceFileIsJudged(): void
    {
        self::assertCount(1, $this->errorsIn($this->snippet('$database->execute($sql);'), 'src/Persistence/X.php'));
    }

    private function snippet(string $body): string
    {
        return "<?php\n\ndeclare(strict_types=1);\n\nnamespace A;\n\nfinal class Repo\n{\n"
            . "    public function go(): void\n    {\n        " . $body . "\n    }\n}\n";
    }

    /**
     * @return list<string> the code of every error the sniff reported
     */
    private function errorsIn(string $code, string $path = 'src/Persistence/Snippet.php'): array
    {
        $root = dirname(__DIR__, 4);
        $process = proc_open(
            [
                PHP_BINARY, $root . '/vendor/bin/phpcs', '--standard=' . $root . '/phpcs.xml',
                '--sniffs=' . self::SNIFF, '--report=json', '--stdin-path=' . $path, '-',
            ],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root,
        );
        self::assertIsResource($process);
        fwrite($pipes[0], $code);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        /** @var array{files: array<string, array{messages: list<array{source: string}>}>} $report */
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        $codes = [];

        foreach ($report['files'] as $file) {
            foreach ($file['messages'] as $message) {
                $codes[] = $message['source'];
            }
        }

        return $codes;
    }
}
