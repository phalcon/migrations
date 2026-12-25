<?php

/**
 * This file is part of the Phalcon Migrations.
 *
 * (c) Phalcon Team <team@phalcon.io>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Db\Adapter\Mysql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Exception\FourByteTextLost;
use Phalcon\Migrations\Exception\TemporaryTableNeedsPrivilege;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function copy;
use function implode;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function range;
use function str_contains;
use function str_starts_with;

/**
 * MySQL and MariaDB show ? for a character of 4 bytes in a value of an ENUM or a SET and in a literal
 * default. MariaDB also shows ???? for it in an expression. The read gets the real text.
 *
 * @see https://github.com/phalcon/migrations/issues/703
 */
final class Issue703Test extends AbstractMysqlTestCase
{
    private const DIR   = 'mysql-test/issue-703';
    private const EMOJI = "\u{1F600}";
    private const OTHER = "\u{1F601}";
    private const TABLE = 'issue_703';
    private const USER  = 'issue_703';
    private const VIEW  = 'issue_703_view';

    protected function tearDown(): void
    {
        $this->getPhalconDb()->execute("DROP USER IF EXISTS '" . self::USER . "'@'%'");
        $this->getPhalconDb()->execute('DROP VIEW IF EXISTS ' . self::VIEW);
        parent::tearDown();
    }

    /**
     * The SQL of the live column, the options and the default of the file, and the text that the file has
     * for the live text
     *
     * @return array<string, array{string, array<string, mixed>, string}>
     */
    public static function lostTextProvider(): array
    {
        $e = self::EMOJI;

        return [
            'a value of an ENUM' => [
                "ENUM('{$e}', 'y') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => ['?', 'y']],
                '?',
            ],
            'one more value'     => [
                "ENUM('y', '{$e}') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => ['y', '?', 'z']],
                '?',
            ],
            'values with keys'   => [
                "ENUM('y', '{$e}') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => ['a' => 'y', 'b' => '?']],
                '?',
            ],
            'a value of a SET'   => [
                "SET('y', 'a{$e}') NULL",
                ['type' => Column::TYPE_SET, 'options' => ['y', 'a?']],
                'a?',
            ],
            'a default'          => [
                "VARCHAR(20) DEFAULT 'a{$e}{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => 'a??'],
                'a??',
            ],
            'a corrected half'   => [
                "VARCHAR(20) DEFAULT 'a{$e}{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => "a?{$e}"],
                "a?{$e}",
            ],
            'a real ? before it' => [
                "VARCHAR(20) DEFAULT (concat('?{$e}'))",
                [
                    'type'              => Column::TYPE_VARCHAR,
                    'size'              => 20,
                    'default'           => "concat(_utf8mb4'?????')",
                    'defaultExpression' => true,
                ],
                "concat(_utf8mb4'?????')",
            ],
            'an expression'      => [
                "VARCHAR(20) DEFAULT (concat('{$e}', 'a'))",
                [
                    'type'              => Column::TYPE_VARCHAR,
                    'size'              => 20,
                    'default'           => "concat(_utf8mb4'????',_utf8mb4'a')",
                    'defaultExpression' => true,
                ],
                "concat(_utf8mb4'????',_utf8mb4'a')",
            ],
            'a generated column' => [
                "VARCHAR(20) GENERATED ALWAYS AS (concat('{$e}', id)) STORED",
                [
                    'type'      => Column::TYPE_VARCHAR,
                    'size'      => 20,
                    'generated' => "concat(_utf8mb4'????',`id`)",
                    'stored'    => true,
                ],
                "concat(_utf8mb4'????',`id`)",
            ],
        ];
    }

    /**
     * The SQL of the live column, the options and the default of the file, and a change of the column
     *
     * @return array<string, array{string, array<string, mixed>, bool}>
     */
    public static function noLostTextProvider(): array
    {
        $e = self::EMOJI;

        return [
            'the real values'       => [
                "ENUM('{$e}', '?') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => [$e, '?']],
                false,
            ],
            'a real question mark'  => [
                "ENUM('?', 'y') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => ['?', 'y']],
                false,
            ],
            'another character'     => [
                "ENUM('{$e}', '?') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => [self::OTHER, '?']],
                true,
            ],
            'one more value'        => [
                "ENUM('{$e}', 'y') NULL",
                ['type' => Column::TYPE_ENUM, 'options' => [$e, 'y', '?']],
                true,
            ],
            'a character of 3 bytes' => [
                "VARCHAR(20) DEFAULT '€'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => '?'],
                true,
            ],
            'a text before it'      => [
                "VARCHAR(20) DEFAULT '{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => 'a?'],
                true,
            ],
            'a text after it'       => [
                "VARCHAR(20) DEFAULT '{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => '?a'],
                true,
            ],
            'another default'       => [
                "VARCHAR(20) DEFAULT '{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => 'b'],
                true,
            ],
            'no default'            => [
                "VARCHAR(20) DEFAULT '{$e}'",
                ['type' => Column::TYPE_VARCHAR, 'size' => 20],
                true,
            ],
        ];
    }

    /**
     * The export of the data is in a transaction: the read of the real text must work in it
     */
    public function testGeneratedFileMakesTheSameTable(): void
    {
        $e = self::EMOJI;
        $this->createTable(
            "a ENUM('{$e}', '" . self::OTHER . "', '?', 'y') NOT NULL,"
            . " `b``c` SET('{$e}', 'y') NOT NULL DEFAULT '{$e},y',"
            . " d VARCHAR(20) NOT NULL DEFAULT 'a{$e}''\\\\b?'"
        );
        $db = $this->getPhalconDb();
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, '{$e}', '{$e}', 'x'), (2, '" . self::OTHER . "', 'y', 'x'),"
            . " (3, '?', '{$e},y', 'x')"
        );
        $db->execute('INSERT INTO ' . self::TABLE . " (id, a) VALUES (4, 'y')");
        $rows = $this->rows();

        $dir = $this->getOutputDir(self::DIR);
        $this->generate();
        $db->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration();
        $db->execute('DELETE FROM ' . self::TABLE . ' WHERE id = 4');
        $db->execute('INSERT INTO ' . self::TABLE . " (id, a) VALUES (4, 'y')");
        $this->assertSame($rows, $this->rows());

        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $output = $this->runMigration();
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('CHANGE COLUMN', $output);
    }

    /**
     * A binary default is not a text of the server: the catalog has its real bytes
     */
    public function testReadOfAMariadbBinaryDefaultMakesNoTemporaryTable(): void
    {
        $this->createTable("b VARBINARY(4) DEFAULT '?'");

        $this->assertSame([], $this->temporaryTables($this->mariadbAdapter(['b' => ['default_value' => "'?'"]])));
    }

    /**
     * MariaDB shows one ? for each byte of the character in an expression. The test server is MySQL: the
     * adapter is MariaDB, and it gives the expressions as MariaDB shows them, with the quotes of the SQL
     * mode ANSI_QUOTES.
     */
    public function testReadOfAMariadbExpression(): void
    {
        $e = self::EMOJI;
        $this->createTable(
            "x VARCHAR(20) DEFAULT (concat('{$e}', '?')) COMMENT 'x', y VARCHAR(20) DEFAULT (concat('????')),"
            . " g VARCHAR(20) GENERATED ALWAYS AS (concat('{$e}', id)) VIRTUAL"
        );

        $columns = $this->mariadbAdapter([
            'x' => ['default_value' => "concat(_utf8mb4'????',_utf8mb4'?')"],
            'y' => ['default_value' => "concat(_utf8mb4'????')"],
            'g' => ['generation_expression' => "concat(_utf8mb4'????',\"id\")"],
        ])->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame("concat(_utf8mb4'{$e}',_utf8mb4'?')", $columns['x']->getDefault());
        $this->assertTrue($columns['x']->isDefaultExpression());
        $this->assertSame("concat(_utf8mb4'????')", $columns['y']->getDefault());
        $this->assertSame("concat(_utf8mb4'{$e}',`id`)", $columns['g']->getGenerated());
    }

    /**
     * MariaDB shows a literal default in quotes and with escapes. The search of an expression would find
     * the value abcd for the default ????.
     */
    public function testReadOfAMariadbLiteral(): void
    {
        $e = self::EMOJI;
        $this->createTable("d VARCHAR(20) DEFAULT 'a{$e}''\\\\b?', q ENUM('abcd', '????') DEFAULT '????'");

        $columns = $this->mariadbAdapter([
            'd' => ['default_value' => "'a?''\\\\b?'"],
            'q' => ['default_value' => "'????'"],
        ])->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame("a{$e}'\\b?", $columns['d']->getDefault());
        $this->assertFalse($columns['d']->isDefaultExpression());
        $this->assertSame('????', $columns['q']->getDefault());
    }

    /**
     * A temporary table from a view has the values, but no default: the default stays as the server shows it
     */
    public function testReadOfAView(): void
    {
        $e = self::EMOJI;
        $this->createTable("c ENUM('{$e}', 'x', '?') NOT NULL DEFAULT '?', d VARCHAR(20) NOT NULL DEFAULT 'a{$e}'");
        $db = $this->getPhalconDb();
        $db->execute('CREATE VIEW ' . self::VIEW . ' AS SELECT c, d FROM ' . self::TABLE);

        $columns = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::VIEW);

        $this->assertSame([$e, 'x', '?'], $columns['c']->getOptions());
        $this->assertSame('?', $columns['c']->getDefault());
        $this->assertSame('a?', $columns['d']->getDefault());
    }

    /**
     * The value 64 of a SET is a number over PHP_INT_MAX. A column in another charset has other bytes. A
     * temporary table of the read that stays would stop the read of the next column.
     */
    public function testReadOfTheRealText(): void
    {
        $e      = self::EMOJI;
        $values = array_merge(array_map(static fn (int $number): string => 'v' . $number, range(1, 63)), [$e]);
        $this->createTable(
            "s SET('" . implode("', '", $values) . "') NOT NULL,"
            . " u ENUM('é', '{$e}') CHARACTER SET utf16 DEFAULT '{$e}',"
            . " q ENUM('it''s ?', 'a\\\\b', '{$e}') NULL, t VARCHAR(9) CHARACTER SET utf16 NOT NULL DEFAULT '{$e}?'"
        );

        $columns = $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame($values, $columns['s']->getOptions());
        $this->assertNull($columns['s']->getDefault());
        $this->assertSame(['é', $e], $columns['u']->getOptions());
        $this->assertSame($e, $columns['u']->getDefault());
        $this->assertSame(["it's ?", 'a\\b', $e], $columns['q']->getOptions());
        $this->assertNull($columns['q']->getDefault());
        $this->assertSame($e . '?', $columns['t']->getDefault());
    }

    /**
     * The catalog has the same text for the two defaults. The line of the column a also has `c` with a
     * space after it, and the name of the first of the two columns starts with c`.
     */
    public function testReadOfTwoSimilarMariadbExpressions(): void
    {
        $this->createTable(
            "a INT NULL COMMENT '`c` ', `c``d` VARCHAR(20) DEFAULT (concat('" . self::EMOJI . "')),"
            . " c VARCHAR(20) DEFAULT (concat('" . self::OTHER . "'))"
        );

        $text    = ['default_value' => "concat(_utf8mb4'????')"];
        $columns = $this->mariadbAdapter(['c`d' => $text, 'c' => $text])
            ->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame("concat(_utf8mb4'" . self::EMOJI . "')", $columns['c`d']->getDefault());
        $this->assertSame("concat(_utf8mb4'" . self::OTHER . "')", $columns['c']->getDefault());
    }

    public function testReadWithNoPrivilegeStops(): void
    {
        $this->createTable("c ENUM('" . self::EMOJI . "', 'y') NOT NULL");
        $schema = $_ENV['MYSQL_TEST_DB_DATABASE'];
        $db     = $this->getPhalconDb();
        $db->execute("CREATE USER '" . self::USER . "'@'%' IDENTIFIED BY '" . self::USER . "'");
        $db->execute("GRANT SELECT ON `{$schema}`.* TO '" . self::USER . "'@'%'");
        $user    = ['username' => self::USER, 'password' => self::USER];
        $config  = ['database' => array_merge(static::getMigrationsConfig()->toArray(), $user)];
        $adapter = new Mysql(Connection::fromConfig(Config::fromArray($config)));

        $this->expectException(TemporaryTableNeedsPrivilege::class);
        $this->expectExceptionMessageMatches(
            "/the column 'c' of the table '" . self::TABLE . "'.*CREATE TEMPORARY TABLES.*Access denied/s"
        );

        $adapter->listColumns($schema, self::TABLE);
    }

    /**
     * An expression of MySQL has the real text, and a VARBINARY default is in hex
     */
    public function testReadWithNoSuchTextMakesNoTemporaryTable(): void
    {
        $this->createTable(
            "a ENUM('x', 'é') NOT NULL DEFAULT 'é', x VARCHAR(20) DEFAULT (concat('?', '" . self::EMOJI . "')),"
            . " b VARBINARY(4) DEFAULT '?', n VARCHAR(20) DEFAULT NULL COMMENT '?', d VARCHAR(20) DEFAULT 'é'"
        );
        $db = $this->getPhalconDb();

        $this->assertSame([], $this->temporaryTables($db));
        $columns = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        $this->assertSame(['x', 'é'], $columns['a']->getOptions());
    }

    /**
     * A server that requires a primary key also requires it for the temporary table. With
     * PAD_CHAR_TO_FULL_LENGTH, the server gives a CHAR value with spaces at its end.
     */
    public function testReadWithOtherServerSettings(): void
    {
        $e = self::EMOJI;
        $this->createTable("c CHAR(10) NOT NULL DEFAULT 'a{$e}', v VARCHAR(10) NOT NULL DEFAULT 'a{$e}  '");
        $db = new Mysql(Connection::fromConfig(static::getMigrationsConfig()));
        $db->execute("SET SESSION sql_mode = 'PAD_CHAR_TO_FULL_LENGTH', sql_require_primary_key = 1");

        $columns = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame("a{$e}", $columns['c']->getDefault());
        $this->assertSame("a{$e}  ", $columns['v']->getDefault());
    }

    /**
     * The server refuses the text. The compare with the live text must give no PHP warning before that.
     */
    public function testRunOfAFileThatIsNotUtf8GivesNoWarning(): void
    {
        $this->createTable("c VARCHAR(20) DEFAULT '" . self::EMOJI . "'");

        $this->expectException(FailedToModifyColumn::class);

        $this->morph(['type' => Column::TYPE_VARCHAR, 'size' => 20, 'default' => "\xFF?"]);
    }

    /**
     * A file that has no lost text does not stop: the morph compares it with the real text
     *
     * @param array<string, mixed> $file
     */
    #[DataProvider('noLostTextProvider')]
    public function testRunOfAFileWithNoLostTextDoesNotStop(string $live, array $file, bool $changes): void
    {
        $this->createTable('c ' . $live);

        $this->assertCount($changes ? 1 : 0, $this->morph($file));
    }

    /**
     * An old file has ? for the character of the live column: the run stops before a change of the table,
     * also of the column x
     *
     * @param array<string, mixed> $file
     */
    #[DataProvider('lostTextProvider')]
    public function testRunOfAnOldFileStops(string $live, array $file, string $text): void
    {
        $this->createTable('x INT NULL, c ' . $live);
        $before = $this->getPhalconDb()->fetchOne('SHOW CREATE TABLE ' . self::TABLE);

        try {
            $this->morph($file, [new Column('x', ['type' => Column::TYPE_BIGINTEGER, 'notNull' => false])]);
            $this->fail('The run did not stop');
        } catch (FourByteTextLost $exception) {
            $this->assertStringContainsString(
                "The column 'c' of the table '" . self::TABLE . "' in the migration file has the text {$text}, but",
                $exception->getMessage()
            );
        }

        $this->assertSame($before, $this->getPhalconDb()->fetchOne('SHOW CREATE TABLE ' . self::TABLE));
    }

    /**
     * The test table: the column id, the key and the other columns
     */
    private function createTable(string $columns): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, ' . $columns . ')'
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'exportData'    => 'always',
                'migrationsDir' => $this->getOutputPath(self::DIR),
                'tableName'     => self::TABLE,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * An adapter that is MariaDB, with other texts in the rows of the column read
     *
     * @param array<string, array<string, string>> $texts The texts of a row, by the name of the column
     */
    private function mariadbAdapter(array $texts): Mysql
    {
        return new class (Connection::fromConfig(static::getMigrationsConfig()), $texts) extends Mysql {
            /**
             * @param array<string, array<string, string>> $texts
             */
            public function __construct(Connection $connection, private readonly array $texts)
            {
                parent::__construct($connection);
            }

            public function isMariadb(): bool
            {
                return true;
            }

            protected function realTextRows(array $rows, string $schema, string $table): array
            {
                $rows = array_map(
                    fn (array $row): array => array_merge(
                        $row,
                        ['is_default_expression' => 0],
                        $this->texts[$row['name']] ?? []
                    ),
                    $rows
                );

                return parent::realTextRows($rows, $schema, $table);
            }
        };
    }

    /**
     * The morph of the test table with the column id, the key, the other columns and the column c
     *
     * @param array<string, mixed> $file
     * @param Column[]             $columns
     *
     * @return list<string> The changes of the table
     */
    private function morph(array $file, array $columns = []): array
    {
        Migration::setup(static::getMigrationsConfig());
        $logged = [];
        Migration::getAdapter()->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });

        (new MigrationFake())->morphTable(self::TABLE, [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                ...$columns,
                new Column('c', array_merge(['notNull' => false], $file)),
            ],
            'indexes' => [new Index('PRIMARY', ['id'], 'PRIMARY')],
        ]);

        return array_values(array_filter($logged, static fn (string $sql): bool => str_starts_with($sql, 'ALTER')));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getPhalconDb()->fetchAll('SELECT * FROM ' . self::TABLE . ' ORDER BY id');
    }

    private function runMigration(): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * @return list<string> The statements of the column read that have a temporary table
     */
    private function temporaryTables(Mysql $db): array
    {
        $logged = [];
        $db->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        } finally {
            $db->getConnection()->setLogger(null);
        }

        return array_values(array_filter($logged, static fn (string $sql): bool => str_contains($sql, 'TEMPORARY')));
    }
}
