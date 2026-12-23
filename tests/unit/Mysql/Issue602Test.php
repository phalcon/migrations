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
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function str_contains;

/**
 * The read of a MariaDB JSON column. MariaDB makes a JSON column as a LONGTEXT column with the
 * column check json_valid() of the column, and information_schema shows the type longtext: the
 * read gave TYPE_LONGTEXT. The test server is MySQL: the adapter of the tests is MariaDB, and it
 * gives the column checks of MariaDB.
 *
 * @see https://github.com/phalcon/migrations/issues/602
 */
final class Issue602Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_602';

    /**
     * MariaDB or not, the column LEVEL in CHECK_CONSTRAINTS (null: the real read of the server)
     * and the column of the table
     *
     * @return array<string, array{bool, bool|null, string}>
     */
    public static function noCheckProvider(): array
    {
        return [
            'mysql'       => [false, true, 'j LONGTEXT NULL'],
            'no level'    => [true, null, 'j LONGTEXT NULL'],
            'no longtext' => [true, true, 'j MEDIUMTEXT NULL'],
        ];
    }

    #[DataProvider('noCheckProvider')]
    public function testReadAsksForNoCheck(bool $mariadb, ?bool $level, string $column): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, ' . $column . ')'
        );
        $adapter = $this->adapter($mariadb, $level, ['json_valid(`j`)']);

        $read = $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE)['j'];

        $this->assertNotSame(Column::TYPE_JSON, $read->getType());
        $this->assertSame([], $adapter->checkQueries);
    }

    public function testReadOfAMariadbJsonColumn(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL PRIMARY KEY, j LONGTEXT NULL,'
            . ' jb LONGTEXT NOT NULL, `a``b` LONGTEXT NULL, t LONGTEXT NULL, m MEDIUMTEXT NULL)'
        );
        $adapter = $this->adapter(
            true,
            true,
            ['json_valid(`j`)', 'json_valid(`jb`)', 'json_valid(`a``b`)', 'json_valid(`m`)', "`t` <> ''"]
        );

        $columns = $adapter->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], self::TABLE);

        foreach (['j', 'jb', 'a`b'] as $name) {
            $this->assertSame(Column::TYPE_JSON, $columns[$name]->getType(), $name);
            $this->assertNull($columns[$name]->getSize(), $name);
        }
        $this->assertFalse($columns['j']->isNotNull());
        $this->assertTrue($columns['jb']->isNotNull());
        $this->assertSame(Column::TYPE_LONGTEXT, $columns['t']->getType());
        $this->assertSame(Column::TYPE_MEDIUMTEXT, $columns['m']->getType());
        $this->assertSame(
            [['schema' => $_ENV['MYSQL_TEST_DB_DATABASE'], 'table' => self::TABLE]],
            $adapter->checkQueries
        );
    }

    /**
     * An adapter that is MariaDB or not, and that gives the column checks of the list for the
     * query of the column checks. It keeps the values of each such query.
     *
     * @param string[] $clauses
     */
    private function adapter(bool $mariadb, ?bool $level, array $clauses): Mysql
    {
        $connection = Connection::fromConfig(static::getMigrationsConfig());

        return new class ($connection, $mariadb, $level, $clauses) extends Mysql {
            /**
             * @var array<int, array<string, mixed>>
             */
            public array $checkQueries = [];

            /**
             * @param string[] $clauses
             */
            public function __construct(
                Connection $connection,
                private readonly bool $mariadb,
                private readonly ?bool $level,
                private readonly array $clauses
            ) {
                parent::__construct($connection);
            }

            public function fetchAll(string $sql, array $values = []): array
            {
                if (!str_contains($sql, 'check_constraints')) {
                    return parent::fetchAll($sql, $values);
                }

                $this->checkQueries[] = $values;
                $rows                 = [];
                foreach ($this->clauses as $clause) {
                    $rows[] = ['clause' => $clause];
                }

                return $rows;
            }

            protected function checkConstraintsHaveLevel(): bool
            {
                return $this->level ?? parent::checkConstraintsHaveLevel();
            }

            protected function isMariadb(): bool
            {
                return $this->mariadb;
            }
        };
    }
}
