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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Utils\Config;

use function array_keys;
use function array_map;
use function array_values;
use function sprintf;

/**
 * A rename keeps the data when the type of the column stays the same. The
 * morph renames the column and changes its other attributes in one change.
 * The morph stops before it drops a column with data and adds a column.
 *
 * @see https://github.com/phalcon/migrations/issues/340
 */
final class Issue340Test extends AbstractMysqlTestCase
{
    private const STOP = "The morph of the table '%s' drops the column '%s', which has data, and adds the column '%s'."
        . ' The morph cannot tell a rename from a new column. To rename a column, keep its type and its place'
        . ' (see "Renamed columns"). To replace a column, drop it in one version and add the new column in the'
        . ' next version.';

    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());
    }

    public function testAddAndDropOfAColumnWithOnlyNullValuesDoesNotStop(): void
    {
        $this->morph('issue_340_nulls', [$this->int('id'), $this->int('group', ['notNull' => false])]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_nulls` (`id`, `group`) VALUES (1, NULL)');

        // The read of the stop quotes the name of the column
        $this->morph('issue_340_nulls', [$this->int('id'), $this->varchar('label', ['notNull' => false])]);

        $this->assertSame(['id', 'label'], array_keys($this->columns('issue_340_nulls')));
    }

    /**
     * A generated column has no data of its own
     */
    public function testDropOfAGeneratedColumnAndAnAddDoesNotStop(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen', [$this->int('qty')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_gen` (`id`, `qty`) VALUES (1, 7)');

        $this->morph(
            'issue_340_gen',
            [$this->int('id'), $this->int('qty'), $this->varchar('note', ['notNull' => false])]
        );

        $this->assertSame(['id', 'qty', 'note'], array_keys($this->columns('issue_340_gen')));
        $this->assertSame(7, (int) $this->row('issue_340_gen')['qty']);
    }

    /**
     * The message has only the column with data of its own
     */
    public function testDropOfAGeneratedColumnAndOfAColumnWithDataStops(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen_two', [$this->int('qty'), $this->int('old')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_gen_two` (`id`, `qty`, `old`) VALUES (1, 7, 9)');

        $message = $this->morphError(
            'issue_340_gen_two',
            [$this->int('id'), $this->int('qty'), $this->varchar('note', ['notNull' => false])]
        );

        $this->assertSame(sprintf(self::STOP, 'issue_340_gen_two', 'old', 'note'), $message);
        $this->assertSame(['id', 'qty', 'old', 'twice'], array_keys($this->columns('issue_340_gen_two')));
    }

    public function testNewColumnBeforeAColumnWithTheSameDefinitionIsAnAdd(): void
    {
        $this->morph('issue_340_before', [$this->int('id'), $this->int('b', ['notNull' => false])]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_before` (`id`, `b`) VALUES (1, 7)');

        $this->morph('issue_340_before', [
            $this->int('id'),
            $this->int('a_new', ['notNull' => false]),
            $this->int('b', ['notNull' => false]),
        ]);

        $row = $this->row('issue_340_before');
        $this->assertEqualsCanonicalizing(['id', 'a_new', 'b'], array_keys($this->columns('issue_340_before')));
        $this->assertSame(7, (int) $row['b']);
        $this->assertNull($row['a_new']);
    }

    /**
     * The stop of a rename counts a generated column: MySQL cannot rename a column that a generated
     * column uses
     */
    public function testRenameNextToADroppedGeneratedColumnStops(): void
    {
        $this->tableWithAGeneratedColumn('issue_340_gen_rename', [$this->int('qty')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_gen_rename` (`id`, `qty`) VALUES (1, 7)');

        $message = $this->morphError('issue_340_gen_rename', [$this->int('id'), $this->int('quantity')]);

        $this->assertStringContainsString(
            "renames the column 'qty' to 'quantity' and drops the column 'twice'",
            $message
        );
        $this->assertSame(['id', 'qty', 'twice'], array_keys($this->columns('issue_340_gen_rename')));
    }

    public function testRenameThatAllowsNullKeepsTheData(): void
    {
        $this->morph('issue_340_null', [$this->int('id'), $this->int('qty')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_null` (`id`, `qty`) VALUES (1, 7)');

        $this->morph('issue_340_null', [$this->int('id'), $this->int('quantity', ['notNull' => false])]);

        $columns = $this->columns('issue_340_null');
        $this->assertSame(['id', 'quantity'], array_keys($columns));
        $this->assertFalse($columns['quantity']->isNotNull());
        $this->assertSame(7, (int) $this->row('issue_340_null')['quantity']);
    }

    public function testRenameWithANewDefaultKeepsTheData(): void
    {
        $after = [$this->int('id'), $this->int('quantity', ['default' => '1'])];
        $this->morph('issue_340_default', [$this->int('id'), $this->int('qty', ['default' => '0'])]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_default` (`id`, `qty`) VALUES (1, 7)');

        $this->morph('issue_340_default', $after);

        $columns = $this->columns('issue_340_default');
        $this->assertSame(['id', 'quantity'], array_keys($columns));
        $this->assertSame('1', (string) $columns['quantity']->getDefault());
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);

        // A second morph with the same file
        $this->morph('issue_340_default', $after);

        $this->assertSame(['id', 'quantity'], array_keys($this->columns('issue_340_default')));
        $this->assertSame(7, (int) $this->row('issue_340_default')['quantity']);
    }

    public function testRenameWithAnotherTypeStops(): void
    {
        $this->morph('issue_340_type', [$this->int('id'), $this->int('qty')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_type` (`id`, `qty`) VALUES (1, 7)');

        $message = $this->morphError('issue_340_type', [$this->int('id'), $this->varchar('quantity')]);

        $this->assertSame(sprintf(self::STOP, 'issue_340_type', 'qty', 'quantity'), $message);
        $this->assertSame(['id', 'qty'], array_keys($this->columns('issue_340_type')));
        $this->assertSame(7, (int) $this->row('issue_340_type')['qty']);
    }

    /**
     * The stop comes before the drop of the foreign key of a dropped column
     */
    public function testStopKeepsTheForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `issue_340_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `issue_340_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_issue_340` FOREIGN KEY (`parent_id`) REFERENCES `issue_340_parent` (`id`))'
        );
        $db->execute('INSERT INTO `issue_340_parent` (`id`) VALUES (1)');
        $db->execute('INSERT INTO `issue_340_child` (`id`, `parent_id`) VALUES (1, 1)');

        $message = $this->morphError('issue_340_child', [$this->int('id'), $this->varchar('owner_id')]);

        $references = $db->listReferences($_ENV['MYSQL_TEST_DB_DATABASE'], 'issue_340_child');
        $this->assertSame(sprintf(self::STOP, 'issue_340_child', 'parent_id', 'owner_id'), $message);
        $this->assertSame(
            ['fk_issue_340'],
            array_map(static fn (Reference $reference): string => $reference->getName(), array_values($references))
        );
    }

    /**
     * The read of the stop uses the schema of the config, not the database of
     * the connection
     */
    public function testStopReadsTheTableInTheSchemaOfTheConfig(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('DROP DATABASE IF EXISTS `issue_340_other`');
        $db->execute('CREATE DATABASE `issue_340_other`');
        try {
            $db->execute('CREATE TABLE `issue_340_other`.`issue_340_type` (`id` INT NOT NULL, `qty` INT NOT NULL)');
            $db->execute('INSERT INTO `issue_340_other`.`issue_340_type` (`id`, `qty`) VALUES (1, 7)');
            Migration::setup(Config::fromArray([
                'database' => [
                    'adapter'  => 'mysql',
                    'host'     => $_ENV['MYSQL_TEST_DB_HOST'],
                    'port'     => $_ENV['MYSQL_TEST_DB_PORT'],
                    'username' => $_ENV['MYSQL_TEST_DB_USER'],
                    'password' => $_ENV['MYSQL_TEST_DB_PASSWORD'],
                    'dbname'   => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'schema'   => 'issue_340_other',
                ],
            ]));

            $message = $this->morphError('issue_340_type', [$this->int('id'), $this->varchar('quantity')]);

            $this->assertSame(sprintf(self::STOP, 'issue_340_type', 'qty', 'quantity'), $message);
        } finally {
            $db->execute('DROP DATABASE IF EXISTS `issue_340_other`');
        }
    }

    /**
     * The neighbor of the second renamed column is a renamed column too, so
     * it has no pair
     */
    public function testTwoRenamedColumnsAtTheEndStop(): void
    {
        $this->morph('issue_340_end', [$this->int('id'), $this->int('a'), $this->int('b')]);
        $this->getPhalconDb()->execute('INSERT INTO `issue_340_end` (`id`, `a`, `b`) VALUES (1, 7, 8)');

        $message = $this->morphError('issue_340_end', [$this->int('id'), $this->int('a2'), $this->int('b2')]);

        $row = $this->row('issue_340_end');
        $this->assertSame(sprintf(self::STOP, 'issue_340_end', 'b', 'b2'), $message);
        $this->assertSame(['id', 'a', 'b'], array_keys($this->columns('issue_340_end')));
        $this->assertSame(7, (int) $row['a']);
        $this->assertSame(8, (int) $row['b']);
    }

    /**
     * @return Column[]
     */
    private function columns(string $table): array
    {
        return $this->getPhalconDb()->listColumns($_ENV['MYSQL_TEST_DB_DATABASE'], $table);
    }

    private function int(string $name, array $more = []): Column
    {
        return new Column($name, $more + ['type' => Column::TYPE_INTEGER, 'notNull' => true]);
    }

    /**
     * @param Column[] $columns
     */
    private function morph(string $table, array $columns): void
    {
        (new MigrationFake())->morphTable($table, ['columns' => $columns]);
    }

    /**
     * @param Column[] $columns
     */
    private function morphError(string $table, array $columns): string
    {
        try {
            $this->morph($table, $columns);
        } catch (RuntimeException $exception) {
            return $exception->getMessage();
        }

        $this->fail('The morph did not stop');
    }

    private function row(string $table): array
    {
        return $this->getPhalconDb()->fetchOne('SELECT * FROM `' . $table . '`');
    }

    /**
     * The columns id, the given columns, and the generated column twice
     *
     * @param Column[] $columns
     */
    private function tableWithAGeneratedColumn(string $table, array $columns): void
    {
        $this->morph($table, [
            $this->int('id'),
            ...$columns,
            $this->int('twice', ['notNull' => false, 'generated' => 'qty * 2', 'stored' => true]),
        ]);
    }

    private function varchar(string $name, array $more = []): Column
    {
        return new Column($name, $more + ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]);
    }
}
