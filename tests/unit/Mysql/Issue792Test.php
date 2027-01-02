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
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\FailedToAddPrimaryKey;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Throwable;

use function array_filter;
use function array_values;
use function ob_end_clean;
use function ob_start;
use function preg_replace;
use function str_replace;
use function str_starts_with;

/**
 * A column of the primary key does not accept NULL: when it leaves the key, its NULL comes after the key steps.
 * MySQL refuses the other order, and MariaDB accepts it but keeps the column NOT NULL.
 *
 * @see https://github.com/phalcon/migrations/issues/792
 */
final class Issue792Test extends AbstractMysqlTestCase
{
    use VersionFilesTrait;

    /**
     * The table of the version after PRIMARY KEY (id, state), and for the two versions the attributes of the column
     * id and the foreign key
     *
     * @return array<string, array{0: string, 1?: string, 2?: string}>
     */
    public static function tableProvider(): array
    {
        return [
            'a smaller key'             => ['state INT NULL, note INT NOT NULL, PRIMARY KEY (id)'],
            'no key'                    => ['state INT NULL, note INT NOT NULL'],
            'another key'               => ['state INT NULL, note INT NOT NULL, PRIMARY KEY (note)'],
            'a new name and an index'   => ['status INT NULL, note INT NOT NULL, PRIMARY KEY (id), KEY a (status)'],
            'a new type and a default'  => ["state VARCHAR(20) NULL DEFAULT '5', note INT NOT NULL, PRIMARY KEY (id)"],
            'a unique index'            => ['state INT NULL, note INT NOT NULL, PRIMARY KEY (id), UNIQUE a (state)'],
            'an auto increment key'     => ['state INT NULL, note INT NOT NULL, PRIMARY KEY (id)', 'AUTO_INCREMENT'],
            'a foreign key needs a key' => [
                'state INT NULL, note INT NOT NULL, PRIMARY KEY (id)',
                '',
                ', CONSTRAINT fk_792 FOREIGN KEY (id) REFERENCES issue_792_p (id)',
            ],
        ];
    }

    #[DataProvider('tableProvider')]
    public function testColumnThatLeavesThePrimaryKeyAcceptsNull(
        string $after,
        string $id = '',
        string $foreignKey = ''
    ): void {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_792_p (id INT NOT NULL PRIMARY KEY)');
        $db->execute('INSERT INTO issue_792_p VALUES (1)');
        $this->writeVersion(
            '1.0.0',
            "id INT NOT NULL $id, state INT NOT NULL, note INT NOT NULL, PRIMARY KEY (id, state)" . $foreignKey
        );
        $expected = $this->writeVersion('1.0.1', "id INT NOT NULL $id, " . $after . $foreignKey);
        [, $first] = $this->runVersions(['version' => '1.0.0']);
        $db->execute('INSERT INTO issue_792 VALUES (1, 7, 9)');

        [, $second] = $this->runVersions();

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame($expected, $this->tableSql());
        $this->assertEquals([1, 7, 9], array_values($db->fetchOne('SELECT * FROM issue_792')));
    }

    /**
     * MySQL refuses an expression in a primary key: the error has the name of the table
     */
    public function testExpressionInThePrimaryKeyGivesTheErrorOfTheServer(): void
    {
        $this->createTable();

        [, $error] = $this->morph([
            'columns' => $this->columns(['notNull' => false]),
            'indexes' => [new Index('PRIMARY', [new IndexExpression('`id` + 1')], Index::TYPE_PRIMARY)],
        ]);

        $this->assertInstanceOf(FailedToAddPrimaryKey::class, $error);
        $this->assertStringContainsString("'issue_792'", $error->getMessage());
    }

    /**
     * The key steps make the column NOT NULL again when the old key comes back
     */
    public function testFailedVersionGivesTheOldPrimaryKeyBack(): void
    {
        $before = 'id INT NOT NULL, state INT NOT NULL, PRIMARY KEY (id, state)';
        $this->writeVersion('1.0.0', 'id INT NOT NULL, state INT NULL');
        $this->writeTable('1.0.0', 'issue_792_z', ['id'], [], ['up' => "throw new \\RuntimeException('The stop');"]);
        $this->getPhalconDb()->execute('CREATE TABLE issue_792 (' . $before . ')');
        $expected = $this->tableSql();

        [$output, $error] = $this->runVersions();

        $this->assertSame('The stop', $error?->getMessage());
        $this->assertStringContainsString("The primary key of the table 'issue_792'", $output);
        $this->assertSame($expected, $this->tableSql());
    }

    /**
     * The file does not change the key, so the column cannot accept NULL: the run stops, as before
     */
    public function testFileWithNoIndexesStops(): void
    {
        $this->createTable();

        [$sql, $error] = $this->morph(['columns' => $this->columns(['notNull' => false])]);

        $this->assertInstanceOf(FailedToModifyColumn::class, $error);
        $this->assertSame(['ALTER TABLE `issue_792` CHANGE COLUMN `state` `state` INT NULL'], $sql);
    }

    /**
     * A change of the column in the same version: the type with the column steps, and only the NULL after the key
     */
    #[TestWith([['notNull' => false], ''])]
    #[TestWith([['notNull' => false, 'default' => null], ' DEFAULT NULL'])]
    public function testNullComesAfterTheKey(array $options, string $end): void
    {
        $this->createTable();

        [$sql, $error] = $this->morph([
            'columns' => $this->columns(['type' => Column::TYPE_BIGINTEGER] + $options),
            'indexes' => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertNull($error);
        $this->assertSame(
            [
                'ALTER TABLE `issue_792` CHANGE COLUMN `state` `state` BIGINT NOT NULL',
                'ALTER TABLE `issue_792` DROP PRIMARY KEY',
                'ALTER TABLE `issue_792` ADD PRIMARY KEY (`id`)',
                'ALTER TABLE `issue_792` CHANGE COLUMN `state` `state` BIGINT NULL' . $end,
            ],
            $sql
        );
    }

    /**
     * A foreign key with SET NULL needs a column that accepts NULL, also in a morph with no run()
     */
    public function testNullComesBeforeTheForeignKey(): void
    {
        $this->createTable();
        $this->getPhalconDb()->execute('CREATE TABLE issue_792_p (id INT NOT NULL PRIMARY KEY)');

        [, $error] = $this->morph([
            'columns'    => $this->columns(['notNull' => false]),
            'indexes'    => [new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY), new Index('a', ['state'])],
            'references' => [
                new Reference('fk_792', [
                    'referencedTable'   => 'issue_792_p',
                    'columns'           => ['state'],
                    'referencedColumns' => ['id'],
                    'onDelete'          => 'SET NULL',
                ]),
            ],
        ]);

        $this->assertNull($error);
        $this->assertSame(['issue_792_p'], $this->referencedTables('issue_792'));
    }

    /**
     * The key makes the column NOT NULL: NULL in the file has no effect. With no indexes, the flag of the column is
     * the key.
     */
    #[TestWith([['notNull' => false], ['id', 'state']])]
    #[TestWith([['notNull' => false, 'default' => null], ['id', 'state']])]
    #[TestWith([['notNull' => false, 'primary' => true], null])]
    public function testNullOfAKeyColumnChangesNothing(array $options, ?array $key): void
    {
        $this->createTable();

        [$sql, $error] = $this->morph(
            ['columns' => $this->columns($options)]
            + ($key === null ? [] : ['indexes' => [new Index('PRIMARY', $key, Index::TYPE_PRIMARY)]])
        );

        $this->assertNull($error);
        $this->assertSame([], $sql);
    }

    /**
     * MySQL compares the name of a column in any letter case: the column stays in the key
     */
    public function testNullOfAKeyColumnInAnotherLetterCase(): void
    {
        $this->createTable();
        $expected = $this->tableSql();

        [, $error] = $this->morph([
            'columns' => $this->columns(['notNull' => false]),
            'indexes' => [new Index('PRIMARY', ['id', 'STATE'], Index::TYPE_PRIMARY)],
        ]);

        $this->assertNull($error);
        $this->assertSame($expected, $this->tableSql());
    }

    /**
     * The rollback puts the column back into the key
     */
    public function testRollbackMakesTheOldPrimaryKey(): void
    {
        $expected = $this->writeVersion('1.0.0', 'id INT NOT NULL, state INT NOT NULL, PRIMARY KEY (id, state)');
        $this->writeVersion('1.0.1', 'id INT NOT NULL, state INT NULL, PRIMARY KEY (id)');

        [, $error] = $this->runVersions();
        [, $back]  = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertNull($back);
        $this->assertSame($expected, $this->tableSql());
    }

    /**
     * The columns of createTable(), with other options of the column state
     *
     * @return Column[]
     */
    private function columns(array $options): array
    {
        return [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('state', $options + ['type' => Column::TYPE_INTEGER]),
        ];
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_792 (id INT NOT NULL, state INT NOT NULL, PRIMARY KEY (id, state))'
        );
    }

    /**
     * Morphs the table with no run()
     *
     * @return array{0: string[], 1: Throwable|null} The changes of the table and the error
     */
    private function morph(array $definition): array
    {
        $connection = Migration::getAdapter()->getConnection();
        $logged     = [];
        $error      = null;
        $connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = str_replace('`' . $_ENV['MYSQL_TEST_DB_DATABASE'] . '`.', '', $sql);
        });
        try {
            (new MigrationFake())->morphTable('issue_792', $definition);
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            $connection->setLogger(null);
        }

        $changes = array_filter($logged, static fn (string $sql): bool => str_starts_with($sql, 'ALTER'));

        return [array_values($changes), $error];
    }

    private function tableSql(): string
    {
        return (string) preg_replace(
            '/ AUTO_INCREMENT=\d+/',
            '',
            (string) array_values($this->getPhalconDb()->fetchOne('SHOW CREATE TABLE issue_792'))[1]
        );
    }

    /**
     * Makes the table, generates its file, and drops the table
     *
     * @return string The SQL of the table
     */
    private function writeVersion(string $version, string $definition): string
    {
        $this->getPhalconDb()->execute('CREATE TABLE issue_792 (' . $definition . ')');
        $sql = $this->tableSql();
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_792',
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }

        $this->getPhalconDb()->execute('DROP TABLE issue_792');

        return $sql;
    }
}
