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
use Phalcon\Migrations\Exception\MorphDropsKeyColumn;
use Phalcon\Migrations\Exception\RollbackDropsTablesWithData;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

use function file_put_contents;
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
        $this->assertFalse($db->tableExists('issue_681'));
        // For SQLite, "É" and "é" are two names
        $this->assertTrue($db->tableExists('é'));
        $this->assertFalse($db->tableExists('É'));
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
     * @param array<string, string> $options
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

    private function writeMigration(string $version, string $table): void
    {
        $dir = $this->getOutputPath(self::DIR) . '/' . $version;
        mkdir($dir, 0755, true);
        file_put_contents($dir . '/' . $table . '.php', sprintf(
            <<<'PHP'
                <?php

                use Phalcon\Migrations\Db\Column;
                use Phalcon\Migrations\Mvc\Model\Migration;

                class %sMigration_%s extends Migration
                {
                    public function morph(): void
                    {
                        $this->morphTable('%s', ['columns' => [
                            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
                        ]]);
                    }
                }
                PHP,
            str_replace('_', '', ucwords($table, '_')),
            str_replace('.', '', $version),
            $table
        ));
    }
}
