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

use function file_get_contents;
use function ob_get_clean;
use function ob_start;

/**
 * generate --data=oncreate gives a table in export-data-from-tables the code of always, so a run
 * that creates the table loads each row one time
 *
 * @see https://github.com/phalcon/migrations/issues/493
 */
final class Issue493Test extends AbstractSqliteTestCase
{
    private const LISTED = ['exportData' => 'oncreate', 'exportDataFromTables' => ['issue_493_items']];

    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getPhalconDb();
        foreach (['issue_493_items', 'issue_493_users'] as $table) {
            $db->execute('CREATE TABLE "' . $table . '" ("id" INTEGER, "name" TEXT)');
            $db->execute('INSERT INTO "' . $table . '" ("id", "name") VALUES (1, \'one\'), (2, \'two\')');
        }
    }

    /**
     * export-data-from-tables with no data mode gives a table in the list the code of always
     */
    public function testListWithNoDataModeWritesTheAlwaysCodeForATableInTheList(): void
    {
        $this->generate('list', ['exportDataFromTables' => ['issue_493_items']]);
        $this->generate('always', ['exportData' => 'always']);

        $this->assertSame($this->file('always', 'issue_493_items'), $this->file('list', 'issue_493_items'));
    }

    /**
     * A table with a primary key: a second load of the rows stops the run (UNIQUE constraint failed)
     */
    public function testOncreateLoadsTheRowsOfATableWithAPrimaryKeyOneTime(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "issue_493_keys" ("id" INTEGER PRIMARY KEY, "name" TEXT)');
        $db->execute('INSERT INTO "issue_493_keys" ("id", "name") VALUES (1, \'one\'), (2, \'two\')');
        $this->generate('keys', ['exportData' => 'oncreate', 'exportDataFromTables' => ['issue_493_keys']]);
        $db->execute('DROP TABLE "issue_493_keys"');

        $this->runFolder('keys');

        $this->assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) AS rows FROM "issue_493_keys"')['rows']);
    }

    public function testOncreateLoadsTheRowsOfEachTableOneTime(): void
    {
        $this->generate('listed', self::LISTED);
        $db = $this->getPhalconDb();
        $db->execute('DROP TABLE "issue_493_items"');
        $db->execute('DROP TABLE "issue_493_users"');

        $this->runFolder('listed');

        $this->assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) AS rows FROM "issue_493_items"')['rows']);
        $this->assertSame(2, (int) $db->fetchOne('SELECT COUNT(*) AS rows FROM "issue_493_users"')['rows']);
    }

    public function testOncreateWritesTheAlwaysCodeForATableInTheList(): void
    {
        $this->generate('listed', self::LISTED);
        $this->generate('always', ['exportData' => 'always']);

        $this->assertSame($this->file('always', 'issue_493_items'), $this->file('listed', 'issue_493_items'));
    }

    public function testOncreateWritesTheOncreateCodeForATableNotInTheList(): void
    {
        $this->generate('listed', self::LISTED);
        $this->generate('oncreate', ['exportData' => 'oncreate']);

        $this->assertSame($this->file('oncreate', 'issue_493_users'), $this->file('listed', 'issue_493_users'));
    }

    /**
     * The text of the file of the table in version 1.0.0 of the folder
     */
    private function file(string $name, string $table): string
    {
        return (string) file_get_contents($this->getOutputPath('sqlite-test/' . $name . '/1.0.0/' . $table . '.php'));
    }

    /**
     * Generate version 1.0.0 of all the tables into the folder, with the options
     */
    private function generate(string $name, array $options): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->getOutputPath('sqlite-test/' . $name)],
                'tableName'     => '@',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * Run the versions of the folder, with the log in the database
     */
    private function runFolder(string $name): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->getOutputPath('sqlite-test/' . $name)],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_get_clean();
        }
    }
}
