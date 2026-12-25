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
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Exception\TemporaryTableNeedsPrivilege;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Utils\Config;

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

    protected function tearDown(): void
    {
        $this->getPhalconDb()->execute("DROP USER IF EXISTS '" . self::USER . "'@'%'");
        parent::tearDown();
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
     * MariaDB shows a literal default in quotes and with escapes
     */
    public function testReadOfAMariadbLiteral(): void
    {
        $e = self::EMOJI;
        $this->createTable("d VARCHAR(20) DEFAULT 'a{$e}''\\\\b?'");

        $columns = $this->mariadbAdapter(['d' => ['default_value' => "'a?''\\\\b?'"]])
            ->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        $this->assertSame("a{$e}'\\b?", $columns['d']->getDefault());
        $this->assertFalse($columns['d']->isDefaultExpression());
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
        $db     = $this->getPhalconDb();
        $logged = [];
        $db->getConnection()->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $columns = $db->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);
        } finally {
            $db->getConnection()->setLogger(null);
        }

        $this->assertSame(['x', 'é'], $columns['a']->getOptions());
        $this->assertSame(
            [],
            array_values(array_filter($logged, static fn (string $sql): bool => str_contains($sql, 'TEMPORARY')))
        );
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
}
