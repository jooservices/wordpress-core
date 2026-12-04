<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The central data claim, on a real WordPress: a transaction that wraps a Core
 * row and a wp_insert_post commits both or neither. Every scenario runs in one PHP
 * process and is then read back from a second one, so what is asserted is what a
 * different connection can see, that is what was really committed.
 */
final class UnitOfWorkTest extends TestCase
{
    private const HELPERS = <<<'PHP'
        use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
        use JOOservices\Core\Capability\Contract\TransactionMode;
        use JOOservices\Core\Persistence\Database;
        use JOOservices\Core\Persistence\Transaction\UnitOfWork;

        require_once WP_PLUGIN_DIR . '/jooservices-core/vendor/autoload.php';

        function joos_database(): Database
        {
            global $wpdb;

            return new WpdbDatabase($wpdb);
        }

        function joos_core_row(Database $database, string $marker): void
        {
            $now = gmdate('Y-m-d H:i:s');
            $database->execute(
                'INSERT INTO %i (kind, payload, run_after, created_at, updated_at) VALUES (%s, %s, %s, %s, %s)',
                [$database->table('joos_jobs'), $marker, '{}', $now, $now, $now],
            );
        }

        function joos_post(string $title): int
        {
            $id = wp_insert_post(['post_title' => $title, 'post_status' => 'publish', 'post_content' => $title], true);

            if (is_wp_error($id)) {
                throw new RuntimeException($id->get_error_message());
            }

            return $id;
        }

        function joos_has_post(int $id): bool
        {
            global $wpdb;

            return (int) $wpdb->get_var(
                $wpdb->prepare('SELECT COUNT(*) FROM %i WHERE ID = %d', $wpdb->posts, $id)
            ) === 1;
        }

        function joos_has_row(string $marker): bool
        {
            global $wpdb;

            return (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE kind = %s',
                joos_database()->table('joos_jobs'),
                $marker
            )) === 1;
        }
        PHP;

    private string $run = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Site::requireRunning();
        Site::install();
        Site::evaluate(
            self::HELPERS . <<<'PHP'

            \JOOservices\Core\Adapter\WordPress\Activation::activate();
            joos_result(['activated' => true]);
            PHP
        );
    }

    protected function setUp(): void
    {
        $this->run = bin2hex(random_bytes(6));
    }

    public function testACommittedBlockKeepsTheCoreRowAndTheWordPressPost(): void
    {
        $written = $this->scenario(<<<'PHP'
            $unit = new UnitOfWork($database);
            $id = $unit->run(TransactionMode::REQUIRED, function () use ($database, $run): int {
                joos_core_row($database, $run . '-a');

                return joos_post('committed ' . $run);
            });
            joos_result(['post' => $id]);
            PHP);

        $seen = $this->seen($written['post'], [$this->run . '-a']);

        self::assertTrue($seen['post']);
        self::assertSame([true], $seen['rows']);
    }

    public function testAFailureAfterWpInsertPostLeavesNeitherThePostNorTheCoreRow(): void
    {
        $written = $this->scenario(<<<'PHP'
            $unit = new UnitOfWork($database);
            $id = 0;
            $message = '';
            try {
                $unit->run(TransactionMode::REQUIRED, function () use ($database, $run, &$id): void {
                    joos_core_row($database, $run . '-a');
                    $id = joos_post('rolled back ' . $run);
                    throw new RuntimeException('failed after the post');
                });
            } catch (RuntimeException $failure) {
                $message = $failure->getMessage();
            }
            joos_result(['post' => $id, 'message' => $message, 'visibleInside' => $id > 0]);
            PHP);

        self::assertSame('failed after the post', $written['message']);
        self::assertGreaterThan(0, $written['post']);

        $seen = $this->seen($written['post'], [$this->run . '-a']);

        self::assertFalse($seen['post']);
        self::assertSame([false], $seen['rows']);
    }

    public function testAnInnerFailureTheOuterBlockSurvivesKeepsOnlyTheOuterWork(): void
    {
        $written = $this->scenario(<<<'PHP'
            $unit = new UnitOfWork($database);
            $ids = [];
            $unit->run(TransactionMode::REQUIRED, function () use ($unit, $database, $run, &$ids): void {
                joos_core_row($database, $run . '-outer-1');
                $ids['outer1'] = joos_post('outer one ' . $run);
                try {
                    $unit->run(TransactionMode::REQUIRED, function () use ($database, $run, &$ids): void {
                        joos_core_row($database, $run . '-inner');
                        $ids['inner'] = joos_post('inner ' . $run);
                        throw new RuntimeException('inner failed');
                    });
                } catch (RuntimeException) {
                    // The outer block carries on without the inner work.
                }
                joos_core_row($database, $run . '-outer-2');
                $ids['outer2'] = joos_post('outer two ' . $run);
            });
            joos_result($ids);
            PHP);

        $outer = $this->seen($written['outer1'], [$this->run . '-outer-1', $this->run . '-outer-2']);
        $inner = $this->seen($written['inner'], [$this->run . '-inner']);
        $second = $this->seen($written['outer2'], []);

        self::assertTrue($outer['post']);
        self::assertSame([true, true], $outer['rows']);
        self::assertTrue($second['post']);
        self::assertFalse($inner['post']);
        self::assertSame([false], $inner['rows']);
    }

    public function testAnInnerFailureThatPropagatesRollsBackTheOuterWorkToo(): void
    {
        $written = $this->scenario(<<<'PHP'
            $unit = new UnitOfWork($database);
            $ids = [];
            try {
                $unit->run(TransactionMode::REQUIRED, function () use ($unit, $database, $run, &$ids): void {
                    joos_core_row($database, $run . '-outer');
                    $ids['outer'] = joos_post('outer ' . $run);
                    $unit->run(TransactionMode::REQUIRED, function () use ($database, $run, &$ids): void {
                        joos_core_row($database, $run . '-inner');
                        $ids['inner'] = joos_post('inner ' . $run);
                        throw new RuntimeException('inner failed');
                    });
                });
            } catch (RuntimeException) {
                $ids['thrown'] = 1;
            }
            joos_result($ids);
            PHP);

        self::assertSame(1, $written['thrown']);

        $outer = $this->seen($written['outer'], [$this->run . '-outer']);
        $inner = $this->seen($written['inner'], [$this->run . '-inner']);

        self::assertFalse($outer['post']);
        self::assertSame([false], $outer['rows']);
        self::assertFalse($inner['post']);
        self::assertSame([false], $inner['rows']);
    }

    public function testAnInnerBlockThatSucceedsDoesNotCommitAnOuterBlockThatThenFails(): void
    {
        $written = $this->scenario(<<<'PHP'
            $unit = new UnitOfWork($database);
            $ids = [];
            try {
                $unit->run(TransactionMode::REQUIRED, function () use ($unit, $database, $run, &$ids): void {
                    $unit->run(TransactionMode::REQUIRED, function () use ($database, $run, &$ids): void {
                        joos_core_row($database, $run . '-inner');
                        $ids['inner'] = joos_post('inner ' . $run);
                    });
                    throw new RuntimeException('outer failed after the inner block ended');
                });
            } catch (RuntimeException) {
                $ids['thrown'] = 1;
            }
            joos_result($ids);
            PHP);

        self::assertSame(1, $written['thrown']);

        $seen = $this->seen($written['inner'], [$this->run . '-inner']);

        self::assertFalse($seen['post']);
        self::assertSame([false], $seen['rows']);
    }

    public function testATableOnMyIsamMakesTheUnitOfWorkRefuseAndNameTheTable(): void
    {
        $written = $this->scenario(<<<'PHP'
            global $wpdb;
            $legacy = $database->table('joos_myisam_probe');
            $wpdb->query($wpdb->prepare('CREATE TABLE %i (id int NOT NULL) ENGINE=MyISAM', $legacy));
            $out = ['legacy' => $legacy, 'ran' => false, 'refusal' => '', 'optionalRan' => false, 'optionalPost' => 0];
            try {
                $unit = new UnitOfWork($database);
                $started = hrtime(true);
                $out['reported'] = $database->tablesWithoutTransactions();
                $out['checkMicroseconds'] = (int) ((hrtime(true) - $started) / 1000);
                $out['tables'] = (int) $wpdb->get_var($wpdb->prepare(
                    'SELECT COUNT(*) FROM information_schema.TABLES'
                    . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s',
                    $wpdb->esc_like($wpdb->get_blog_prefix()) . '%'
                ));
                try {
                    $unit->run(TransactionMode::REQUIRED, function () use ($database, $run, &$out): void {
                        $out['ran'] = true;
                        joos_core_row($database, $run . '-refused');
                        joos_post('refused ' . $run);
                    });
                } catch (\JOOservices\Core\Persistence\Transaction\TransactionException $refusal) {
                    $out['refusal'] = $refusal->getMessage();
                }
                $out['optionalResult'] = $unit->run(TransactionMode::OPTIONAL, function () use (&$out): string {
                    $out['optionalRan'] = true;

                    return 'without a transaction';
                });
            } finally {
                $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $legacy));
            }
            joos_result($out + ['rowSeen' => joos_has_row($run . '-refused')]);
            PHP);

        $legacy = $written['legacy'];
        $refusal = $written['refusal'];
        $microseconds = $written['checkMicroseconds'];
        $tables = $written['tables'];

        self::assertIsString($legacy);
        self::assertIsString($refusal);
        self::assertIsInt($microseconds);
        self::assertIsInt($tables);
        self::assertSame([$legacy], $written['reported']);
        self::assertFalse($written['ran']);
        self::assertStringContainsString($legacy, $refusal);
        self::assertStringContainsString('InnoDB', $refusal);
        self::assertFalse($written['rowSeen']);
        self::assertTrue($written['optionalRan']);
        self::assertSame('without a transaction', $written['optionalResult']);

        fwrite(STDERR, sprintf(
            "\nengine check: %d us over %d tables with the site prefix\n",
            $microseconds,
            $tables,
        ));
    }

    public function testAPlainSiteReportsNoTableThatCannotTakePartInATransaction(): void
    {
        $result = Site::evaluate(
            self::HELPERS . <<<'PHP'

            joos_result(['unsupported' => joos_database()->tablesWithoutTransactions()]);
            PHP
        );

        self::assertSame([], $result['unsupported']);
    }

    /**
     * Run a scenario body in the site; $database and $run are in scope.
     *
     * @return array<string, mixed>
     */
    private function scenario(string $body): array
    {
        return Site::evaluate(
            self::HELPERS . "\n\$run = " . var_export($this->run, true) . ";\n\$database = joos_database();\n" . $body,
        );
    }

    /**
     * What a fresh connection sees of a post and of Core rows.
     *
     * @param list<string> $markers
     * @return array{post: bool, rows: list<bool>}
     */
    private function seen(mixed $post, array $markers): array
    {
        $result = Site::evaluate(
            self::HELPERS . "\n\$markers = " . var_export($markers, true) . ";\n"
            . 'joos_result([\'post\' => joos_has_post(' . (int) (is_scalar($post) ? $post : 0) . '),'
            . ' \'rows\' => array_map(\'joos_has_row\', $markers)]);',
        );

        /** @var array{post: bool, rows: list<bool>} $result */
        return $result;
    }
}
