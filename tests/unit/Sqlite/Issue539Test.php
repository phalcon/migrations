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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_column;
use function array_map;
use function ob_get_clean;
use function ob_start;

/**
 * SQLite keeps the bytes of a name that is not UTF-8. The printer of the file stopped on such a
 * name. The file has an escape for each byte from 0x80 of such a name.
 *
 * @see https://github.com/phalcon/migrations/issues/539
 */
final class Issue539Test extends AbstractSqliteTestCase
{
    private const DIR = 'sqlite-test/issue-539';

    private const TABLE = 'issue_539';

    public function testRunCreatesTableWithTheSameNames(): void
    {
        $this->createTable();
        $names = $this->names();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration(__FUNCTION__);

        $this->assertSame($names, $this->names());
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $names = $this->names();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame($names, $this->names());
    }

    /**
     * A table with a column and an index that have a name that is not UTF-8
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE TABLE issue_539 (id INTEGER PRIMARY KEY, \"a\xFF\" TEXT)");
        $db->execute("CREATE INDEX \"issue_539_\xFF\" ON issue_539 (\"a\xFF\")");
        $db->execute("INSERT INTO issue_539 (\"a\xFF\") VALUES ('data')");
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->getOutputPath(self::DIR . '/' . $name)],
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * The names of the columns and of the indexes of the table, in hex
     *
     * @return array<string, list<string>>
     */
    private function names(): array
    {
        $db = $this->getPhalconDb();

        return [
            'columns' => array_map('bin2hex', array_column($db->fetchAll('PRAGMA table_info(issue_539)'), 'name')),
            'indexes' => array_map('bin2hex', array_column($db->fetchAll('PRAGMA index_list(issue_539)'), 'name')),
        ];
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->getOutputPath(self::DIR . '/' . $name)],
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
