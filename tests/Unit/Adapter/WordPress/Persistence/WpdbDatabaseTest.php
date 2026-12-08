<?php

declare(strict_types=1);

namespace JOOservices\Core\Tests\Unit\Adapter\WordPress\Persistence;

use JOOservices\Core\Adapter\WordPress\Persistence\WpdbDatabase;
use JOOservices\Core\Persistence\DatabaseException;
use JOOservices\Core\Tests\Unit\Fixtures\DbDeltaRecorder;
use PHPUnit\Framework\TestCase;
use wpdb;

final class WpdbDatabaseTest extends TestCase
{
    private wpdb $wpdb;

    private WpdbDatabase $database;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once __DIR__ . '/../../../Fixtures/wpdb.php';

        if (!defined('ABSPATH')) {
            define('ABSPATH', dirname(__DIR__, 3) . '/Fixtures/wordpress/');
        }
    }

    protected function setUp(): void
    {
        $this->wpdb = new wpdb();
        $this->database = new WpdbDatabase($this->wpdb);
    }

    public function testTheTableNameIsReadFromTheCurrentSiteOnEveryCall(): void
    {
        self::assertSame('wp_joos_jobs', $this->database->table('joos_jobs'));

        $this->wpdb->blogPrefix = 'wp_3_';

        self::assertSame('wp_3_joos_jobs', $this->database->table('joos_jobs'));
    }

    public function testTheCurrentDatabaseWrapsTheGlobalConnection(): void
    {
        global $wpdb;
        $previous = $wpdb ?? null;
        $wpdb = $this->wpdb;

        try {
            $this->wpdb->blogPrefix = 'wp_9_';

            self::assertSame('wp_9_joos_jobs', (new WpdbDatabase())->table('joos_jobs'));
        } finally {
            $wpdb = $previous;
        }
    }

    public function testAStatementWithoutAConnectionSaysSoInsteadOfFailingOnNull(): void
    {
        // The port is built with the container, before anything has run; a site with no
        // database must still boot, and only a statement that actually runs can fail.
        global $wpdb;
        $previous = $wpdb ?? null;
        $wpdb = null;

        try {
            $database = new WpdbDatabase();

            $this->expectException(DatabaseException::class);
            $this->expectExceptionMessage('WordPress has set up no database connection');
            $database->table('joos_jobs');
        } finally {
            $wpdb = $previous;
        }
    }

    public function testCharsetAndCollationComeFromTheSite(): void
    {
        self::assertSame(
            'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci',
            $this->database->charsetCollate(),
        );
    }

    public function testApplySchemaHandsTheStatementToDbDelta(): void
    {
        DbDeltaRecorder::$calls = [];

        $this->database->applySchema('CREATE TABLE a (id int);');
        $this->database->applySchema('CREATE TABLE b (id int);');

        self::assertSame(['CREATE TABLE a (id int);', 'CREATE TABLE b (id int);'], DbDeltaRecorder::$calls);
    }

    public function testTableExistsEscapesTheNameAndReadsTheAnswer(): void
    {
        $this->wpdb->varResult = 'wp_joos_jobs';

        self::assertTrue($this->database->tableExists('wp_joos_jobs'));
        self::assertSame(["SHOW TABLES LIKE %s /* wp\\_joos\\_jobs */"], $this->wpdb->queries);

        $this->wpdb->varResult = null;

        self::assertFalse($this->database->tableExists('wp_joos_jobs'));
    }

    public function testColumnReturnsStringsFromAPreparedQuery(): void
    {
        $this->wpdb->colResult = [3 => 'a', 7 => 12, 9 => null];

        self::assertSame(['a', '12', ''], $this->database->column('SELECT x FROM %i WHERE y = %s', ['t', 'v']));
        self::assertSame(['SELECT x FROM %i WHERE y = %s /* t|v */'], $this->wpdb->queries);
    }

    public function testRowsReturnEveryRowWithNullsKeptAndValuesAsStrings(): void
    {
        $this->wpdb->resultsResult = [
            ['id' => 4, 'note' => null, 'name' => 'a'],
            (object) ['id' => '5', 'note' => ['x'], 'name' => 'b'],
        ];

        self::assertSame(
            [
                ['id' => '4', 'note' => null, 'name' => 'a'],
                ['id' => '5', 'note' => null, 'name' => 'b'],
            ],
            $this->database->rows('SELECT * FROM %i WHERE a = %s', ['t', 'v']),
        );
        self::assertSame(['SELECT * FROM %i WHERE a = %s /* t|v */'], $this->wpdb->queries);
    }

    public function testRowsAreEmptyWhenTheDriverAnswersNothing(): void
    {
        $this->wpdb->resultsResult = null;

        self::assertSame([], $this->database->rows('SELECT 1'));
    }

    public function testRowIsTheFirstRowOrNull(): void
    {
        $this->wpdb->resultsResult = [['id' => 1], ['id' => 2]];

        self::assertSame(['id' => '1'], $this->database->row('SELECT id FROM %i', ['t']));

        $this->wpdb->resultsResult = [];

        self::assertNull($this->database->row('SELECT id FROM %i', ['t']));
    }

    public function testAStatementWithoutArgumentsIsNotPrepared(): void
    {
        $this->wpdb->colResult = [];
        $this->wpdb->prepareFails = true;

        self::assertSame([], $this->database->column('SELECT 1'));
        self::assertSame(['SELECT 1'], $this->wpdb->queries);
    }

    public function testExecuteReturnsTheAffectedRows(): void
    {
        $this->wpdb->queryResult = 1;

        self::assertSame(1, $this->database->execute('INSERT x %s', ['v']));
        self::assertSame(['INSERT x %s /* v */'], $this->wpdb->queries);
    }

    public function testExecuteFailureNamesTheDatabaseError(): void
    {
        $this->wpdb->queryResult = false;
        $this->wpdb->last_error = 'Duplicate column';

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('The statement failed: Duplicate column');

        $this->database->execute('ALTER nothing');
    }

    public function testAStatementThatCannotBePreparedIsRefused(): void
    {
        $this->wpdb->prepareFails = true;

        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('The statement could not be prepared.');

        $this->database->execute('INSERT x %s', ['v']);
    }

    public function testTheTransactionStatementsAreSentOnTheSharedConnection(): void
    {
        $this->database->begin();
        $this->database->savepoint('joos_sp_1');
        $this->database->releaseSavepoint('joos_sp_1');
        $this->database->rollBackToSavepoint('joos_sp_2');
        $this->database->commit();
        $this->database->rollBack();

        self::assertSame(
            [
                'START TRANSACTION', 'SAVEPOINT %i /* joos_sp_1 */', 'RELEASE SAVEPOINT %i /* joos_sp_1 */',
                'ROLLBACK TO SAVEPOINT %i /* joos_sp_2 */', 'COMMIT', 'ROLLBACK',
            ],
            $this->wpdb->queries,
        );
    }

    public function testASavepointNameThatIsNotAPlainIdentifierIsRefused(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('A savepoint name must be letters, digits and underscores.');

        $this->database->savepoint('x; DROP TABLE y');
    }

    public function testTablesWithoutTransactionsAreReadForTheNamedTablesOnly(): void
    {
        $this->wpdb->colResult = ['wp_legacy'];

        self::assertSame(
            ['wp_legacy'],
            $this->database->tablesWithoutTransactions(['wp_joos_jobs', 'wp_legacy']),
        );
        self::assertCount(1, $this->wpdb->queries);
        self::assertStringContainsString('information_schema.TABLES', $this->wpdb->queries[0]);
        // The named tables are what the query asks about: no prefix wildcard, so a
        // table nothing in the transaction writes is never examined.
        self::assertStringNotContainsString('LIKE', $this->wpdb->queries[0]);
        self::assertStringEndsWith('/* wp_joos_jobs,wp_legacy|InnoDB */', $this->wpdb->queries[0]);
    }

    public function testNoNamedTableMeansNoQuery(): void
    {
        self::assertSame([], $this->database->tablesWithoutTransactions([]));
        self::assertSame([], $this->wpdb->queries);
    }

    public function testWordPressTablesComeFromWordPressItself(): void
    {
        $this->wpdb->tableMap = ['posts' => 'wp_7_posts', 'users' => 'wp_users'];

        self::assertSame(['wp_7_posts', 'wp_users'], $this->database->wordPressTables());
    }
}
