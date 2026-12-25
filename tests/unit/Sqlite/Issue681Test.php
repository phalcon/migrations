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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\MorphDropsKeyColumn;
use Phalcon\Migrations\Exception\RollbackDropsTablesWithData;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function file_put_contents;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;
use function str_replace;
use function ucwords;

/**
 * SQLite finds a table in each letter case. The package did not find the table when the file had
 * its name in another letter case: a rollback dropped the table with its rows, and a run stopped.
 *
 * @see https://github.com/phalcon/migrations/issues/681
 */
final class Issue681Test extends AbstractSqliteTestCase
{
    private const DIR        = 'sqlite-test/issue-681';
    private const FILE_TABLE = 'Issue681';
    private const TABLE      = 'issue681';

    public function testARollbackStopsForATableWithRows(): void
    {
        $db = $this->getPhalconDb();
        $this->writeMigration('1.0.0', 'issue681_first');
        $this->writeMigration('1.0.1', self::FILE_TABLE);
        $this->runMigration();
        // SQLite does not change only the letter case of a name in one step
        $db->execute('ALTER TABLE ' . self::FILE_TABLE . ' RENAME TO issue681_step');
        $db->execute('ALTER TABLE issue681_step RENAME TO ' . self::TABLE);
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1), (2)');

        try {
            $this->runMigration(['version' => '1.0.0']);
            $this->fail('The rollback did not stop');
        } catch (RollbackDropsTablesWithData $error) {
            $this->assertStringContainsString("'" . self::FILE_TABLE . "'", $error->getMessage());
        }

        $this->assertSame([['id' => 1], ['id' => 2]], $db->fetchAll('SELECT id FROM ' . self::TABLE));
    }

    public function testTableExistsFindsTheNameInEachLetterCase(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER)');
        $db->execute('CREATE TABLE "é" (id INTEGER)');

        $this->assertTrue($db->tableExists(self::TABLE));
        $this->assertTrue($db->tableExists(self::FILE_TABLE));
        $this->assertTrue($db->tableExists(self::FILE_TABLE, 'main'));
        // "_" is not a wildcard
        $this->assertFalse($db->tableExists('issue68_'));
        // For SQLite, "É" and "é" are two names
        $this->assertTrue($db->tableExists('é'));
        $this->assertFalse($db->tableExists('É'));
    }

    /**
     * With the foreign key checks on, SQLite refuses to drop a table that a row refers to
     */
    public function testTheDropsOfAVersionKeepTheOrderOfTheForeignKeys(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY)');
        $db->execute('CREATE TABLE issue681_child (id INTEGER REFERENCES ' . self::TABLE . ' (id))');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1)');
        $db->execute('INSERT INTO issue681_child VALUES (1)');
        $this->writeMigration(
            '2.0.0',
            'issue681_checks',
            '$this->getConnection()->execute("PRAGMA foreign_keys = ON");'
        );
        $this->writeMigration('2.0.1', self::FILE_TABLE, '$this->dropTable("' . self::FILE_TABLE . '");');
        $this->writeMigration('2.0.1', 'issue681_child', '$this->dropTable("issue681_child");');

        $this->runMigration(['skip-transaction' => true]);

        $this->assertFalse($db->tableExists(self::TABLE));
        $this->assertFalse($db->tableExists('issue681_child'));
    }

    /**
     * The log table has the same name in each letter case, so two runs have the same lock
     */
    public function testTheLockIsTheSameForTheLogTableInEachLetterCase(): void
    {
        $config = static::getMigrationsConfig();
        $first  = new RunLock($this->getPhalconDb()->getConnection(), $config, 'migrations_log');
        $second = new RunLock($this->getPhalconDb()->getConnection(), $config, 'Migrations_Log');
        try {
            $this->assertTrue($first->acquire(0));
            $this->assertFalse($second->acquire(0));
        } finally {
            $first->release();
            $second->release();
        }
    }

    public function testTheMorphChangesTheLiveTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL)');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1)');

        $this->morph([
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
        ]);

        $this->assertSame([self::TABLE], $db->listTables(''));
        $this->assertSame([['id' => 1, 'n' => null]], $db->fetchAll('SELECT * FROM ' . self::TABLE));
    }

    public function testTheMorphDoesNotDropAColumnOfAForeignKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue681_other (id INTEGER PRIMARY KEY)');
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL, other_id INTEGER REFERENCES issue681_other (id))'
        );

        $this->assertDropStops('other_id');
    }

    public function testTheMorphDoesNotDropAColumnThatAForeignKeyRefersTo(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL, code TEXT)');
        $db->execute(
            'CREATE TABLE issue681_other (id INTEGER, code TEXT REFERENCES ' . self::TABLE . ' (code))'
        );

        $this->assertDropStops('code');
    }

    /**
     * The file has only the column id
     */
    private function assertDropStops(string $column): void
    {
        try {
            $this->morph([new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])]);
            $this->fail('The morph did not stop');
        } catch (MorphDropsKeyColumn $error) {
            $this->assertStringContainsString("'" . $column . "'", $error->getMessage());
        }
    }

    /**
     * @param Column[] $columns
     */
    private function morph(array $columns): void
    {
        Migration::setup(static::getMigrationsConfig());
        (new MigrationFake())->morphTable(self::FILE_TABLE, ['columns' => $columns]);
    }

    /**
     * @param array<string, bool|string> $options
     */
    private function runMigration(array $options = []): void
    {
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * With no code, the morph() of the file makes the table with the column id
     */
    private function writeMigration(string $version, string $table, ?string $code = null): void
    {
        $code ??= '$this->morphTable("' . $table . '", ["columns" => ['
            . 'new Column("id", ["type" => Column::TYPE_INTEGER, "notNull" => true])]]);';
        $dir = $this->getOutputPath(self::DIR) . '/' . $version;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($dir . '/' . $table . '.php', sprintf(
            <<<'PHP'
                <?php

                use Phalcon\Migrations\Db\Column;
                use Phalcon\Migrations\Mvc\Model\Migration;

                class %sMigration_%s extends Migration
                {
                    public function morph(): void
                    {
                        %s
                    }
                }
                PHP,
            str_replace('_', '', ucwords($table, '_')),
            str_replace('.', '', $version),
            $code
        ));
    }
}
