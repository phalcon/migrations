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
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function strtr;

/**
 * Since MariaDB 12.1, the name of a foreign key is unique only in its table, and MariaDB compares
 * the names with utf8mb3_general_ci. The test server is MySQL, which refuses the second name: the
 * adapter of the test reads the rows of MariaDB from two tables of the tests.
 *
 * @see https://github.com/phalcon/migrations/issues/780
 */
final class Issue780Test extends AbstractMysqlTestCase
{
    #[TestWith(['s', 'issue_780_other', 'fk_e'], 'another table')]
    #[TestWith(['ś', 'issue_780', 'fk_e'], 'a schema name that is equal for the collation')]
    #[TestWith(['s', 'issué_780', 'fk_e'], 'a table name that is equal for the collation')]
    #[TestWith(['s', 'issue_780', 'fk_é'], 'a key name that is equal for the collation')]
    #[TestWith(['S', 'issue_780', 'fk_e'], 'a schema name in another letter case')]
    #[TestWith(['s', 'Issue_780', 'fk_e'], 'a table name in another letter case')]
    #[TestWith(['s', 'issue_780', 'FK_E'], 'a key name in another letter case')]
    public function testAForeignKeyHasItsOwnRules(string $otherSchema, string $otherTable, string $otherKey): void
    {
        $references = $this->referencesWithRules(
            0,
            [$otherSchema, $otherTable, $otherKey, 'RESTRICT', 'CASCADE'],
            ['s', 'issue_780', 'fk_e', 'CASCADE', 'SET NULL']
        );

        $this->assertCount(1, $references);
        $this->assertSame('CASCADE', $references['fk_e']->getOnUpdate());
        $this->assertSame('SET NULL', $references['fk_e']->getOnDelete());
        $this->assertSame(['p_id'], $references['fk_e']->getColumns());
    }

    /**
     * MariaDB shows the schema and the table of a condition as the query wrote them, and in the
     * other view as they are stored
     */
    #[TestWith([1])]
    #[TestWith([2])]
    public function testTheLetterCaseDoesNotCountWithLowerCaseTableNames(int $lowerCaseTableNames): void
    {
        $references = $this->referencesWithRules(
            $lowerCaseTableNames,
            ['S', 'Issue_780', 'fk_e', 'CASCADE', 'SET NULL']
        );

        $this->assertSame('SET NULL', $references['fk_e']->getOnDelete());
    }

    /**
     * The foreign keys of the table issue_780, which has the key fk_e on p_id. A rule has the
     * schema, the table, the key, and the actions of an update and of a delete.
     *
     * @param array{string, string, string, string, string} ...$rules
     *
     * @return array<int|string, Reference>
     */
    private function referencesWithRules(int $lowerCaseTableNames, array ...$rules): array
    {
        $db      = $this->getPhalconDb();
        $options = ' DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci';
        $db->execute(
            'CREATE TABLE issue_780_keys (constraint_schema VARCHAR(64), constraint_name VARCHAR(64),'
            . ' table_schema VARCHAR(64), table_name VARCHAR(64), column_name VARCHAR(64), ordinal_position INT,'
            . ' referenced_table_schema VARCHAR(64), referenced_table_name VARCHAR(64),'
            . ' referenced_column_name VARCHAR(64))' . $options
        );
        $db->execute("INSERT INTO issue_780_keys VALUES ('s', 'fk_e', 's', 'issue_780', 'p_id', 1, 's', 'p', 'id')");
        $db->execute(
            'CREATE TABLE issue_780_rules (constraint_schema VARCHAR(64), table_name VARCHAR(64),'
            . ' constraint_name VARCHAR(64), update_rule VARCHAR(64), delete_rule VARCHAR(64))' . $options
        );
        foreach ($rules as [$schema, $table, $key, $update, $delete]) {
            $db->execute(
                'INSERT INTO issue_780_rules VALUES (:schema, :table, :key, :update, :delete)',
                ['schema' => $schema, 'table' => $table, 'key' => $key, 'update' => $update, 'delete' => $delete]
            );
        }

        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $adapter    = new class ($connection, $lowerCaseTableNames) extends Mysql {
            public function __construct(Connection $connection, private readonly int $lowerCaseTableNames)
            {
                parent::__construct($connection);
            }

            public function fetchAll(string $sql, array $values = []): array
            {
                return parent::fetchAll(strtr($sql, [
                    '@@lower_case_table_names'                   => (string) $this->lowerCaseTableNames,
                    'information_schema.KEY_COLUMN_USAGE'        => 'issue_780_keys',
                    'information_schema.REFERENTIAL_CONSTRAINTS' => 'issue_780_rules',
                ]), $values);
            }
        };

        return $adapter->listReferences('s', 'issue_780');
    }
}
