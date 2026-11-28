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

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;

use function ob_end_clean;
use function ob_start;
use function str_contains;

/**
 * A table created from a generated migration file has the same primary key,
 * and the same AUTOINCREMENT.
 *
 * @see https://github.com/phalcon/migrations/issues/267
 */
final class Issue267Test extends AbstractTestCase
{
    private const TABLES = ['issue_267_auto', 'issue_267_rowid', 'issue_267_text', 'issue_267_two'];

    private AdapterInterface $db;
    private string $dbname = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dbname = $this->getOutputDir('issue-267') . '/pk.sqlite';
        $this->db     = AdapterFactory::create(Connection::fromConfig($this->config()));
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testListColumnsReadsAutoIncrementOfLibraryTable(): void
    {
        // The SQL of this library has quoted names, one column on each line
        $this->db->createTable('issue_267_lib', '', [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => true,
                    'primary'       => true,
                    'autoIncrement' => true,
                ]),
                new Column('name', ['type' => Column::TYPE_TEXT]),
            ],
        ]);

        $columns = $this->db->listColumns('', 'issue_267_lib');

        $this->assertTrue($columns['id']->isAutoIncrement());
        $this->assertFalse($columns['name']->isAutoIncrement());
    }

    public function testListColumnsReadsAutoIncrementOfOneLineTable(): void
    {
        // A text that has the word in a default value does not count
        $this->db->execute(
            "CREATE TABLE issue_267_line (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT DEFAULT 'x')"
        );
        $this->db->execute("CREATE TABLE issue_267_word (id INTEGER PRIMARY KEY, note TEXT DEFAULT 'AUTOINCREMENT')");

        $line = $this->db->listColumns('', 'issue_267_line');
        $word = $this->db->listColumns('', 'issue_267_word');

        $this->assertTrue($line['id']->isAutoIncrement());
        $this->assertFalse($line['name']->isAutoIncrement());
        $this->assertFalse($word['id']->isAutoIncrement());
    }

    public function testRunCreatesSamePrimaryKeys(): void
    {
        $this->db->execute('CREATE TABLE issue_267_auto (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        $this->db->execute('CREATE TABLE issue_267_rowid (id INTEGER PRIMARY KEY, name TEXT)');
        $this->db->execute('CREATE TABLE issue_267_text (code TEXT NOT NULL PRIMARY KEY, name TEXT)');
        $this->db->execute(
            'CREATE TABLE issue_267_two (a INTEGER NOT NULL, b INTEGER NOT NULL, name TEXT, PRIMARY KEY (a, b))'
        );
        $expected = $this->describePrimaryKeys();

        $dir = $this->getOutputDir('issue-267-migrations');
        ob_start();
        try {
            Migrations::generate([
                'config'        => $this->config(),
                'migrationsDir' => [$dir],
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);

            foreach (self::TABLES as $table) {
                $this->db->dropTable($table, '');
            }

            Migrations::run([
                'config'         => $this->config(),
                'migrationsDir'  => [$dir],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertSame($expected, $this->describePrimaryKeys());
    }

    private function config(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dbname,
            ],
        ]);
    }

    /**
     * The primary key columns (with their order in the key) of each table,
     * and if the table has AUTOINCREMENT
     */
    private function describePrimaryKeys(): array
    {
        $result = [];
        foreach (self::TABLES as $table) {
            $keys = [];
            foreach ($this->db->fetchAll('PRAGMA table_info(' . $table . ')') as $row) {
                $keys[$row['name']] = (int) $row['pk'];
            }

            $sql            = (string) $this->db->fetchOne(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . $table . "'"
            )['sql'];
            $result[$table] = [
                'autoIncrement' => str_contains($sql, 'AUTOINCREMENT'),
                'keys'          => $keys,
            ];
        }

        return $result;
    }
}
