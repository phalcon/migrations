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
use function array_values;
use function copy;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * SQLite takes each declared type name. A name that is not in the list of the package read as
 * VARCHAR, so the file had TYPE_TEXT and a run made a TEXT column, which stores the values in
 * another way. Now the read gives the type of the affinity of the name.
 *
 * @see https://github.com/phalcon/migrations/issues/582
 */
final class Issue582Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-582';
    private const TABLE = 'issue_582';

    /**
     * generate of an earlier version wrote TYPE_TEXT for a column with a declared type that is not
     * a known name, or with no type. The run of such a file does not change the live column: the
     * morph on SQLite changes only the name of a column (upgrade step 61).
     */
    public function testRunOfAnOldFileChangesNothing(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, c TEXT, n TEXT)');
        $this->generate('1.0.0', []);
        $db->execute('DROP TABLE ' . self::TABLE);
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, c INT8, n)');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES (1, 2, 2.5)');
        $sql = $this->tableSql();

        $this->runMigration();

        $this->assertSame($sql, $this->tableSql());
        $this->assertSame(
            ['integer', 'real'],
            array_values($db->fetchOne('SELECT typeof(c) AS c, typeof(n) AS n FROM ' . self::TABLE))
        );
    }

    /**
     * The values come back from the data file with the type of before. A data file gives each
     * value as a text, and a BLOB column keeps a text as a text: for the BLOB columns, the check
     * is the declared type.
     */
    public function testRunOfTheGeneratedFileKeepsTheAffinity(): void
    {
        $this->createTable();
        $this->generate('1.0.0', ['exportData' => 'always']);
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration();

        $this->assertSame(
            ['integer', 'real', 'text', 'integer'],
            array_values($this->getPhalconDb()->fetchOne(
                'SELECT typeof(c_int8), typeof(c_dprec), typeof(c_clob), typeof(c_bool) FROM ' . self::TABLE
            ))
        );
        $types = $this->declaredTypes();
        $this->assertSame('BLOB', $types['c_none']);
        $this->assertSame('BLOB', $types['c_blob']);
    }

    /**
     * The read of the made table gives the types of the file: a second run of the file does not
     * make the table again
     */
    public function testSecondRunOfTheGeneratedFileChangesNothing(): void
    {
        $this->createTable();
        $this->generate('1.0.0', []);
        $dir = $this->getOutputPath(self::DIR);
        mkdir($dir . '/1.0.1');
        copy($dir . '/1.0.0/' . self::TABLE . '.php', $dir . '/1.0.1/' . self::TABLE . '.php');
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);

        $this->runMigration('1.0.0');
        $before = $this->tableSql();
        $this->runMigration();

        $this->assertSame($before, $this->tableSql());
    }

    /**
     * The columns of the names that are not in the list of the package, and one row
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, c_none, c_int8 INT8, '
            . 'c_dprec DOUBLE PRECISION, c_clob CLOB, c_bool BOOL, c_blob TINYBLOB)'
        );
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, 1, 2, 2.5, 'x', 1, X'01ff')");
    }

    /**
     * @return array<string, string> The declared type of each column
     */
    private function declaredTypes(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll("PRAGMA table_info('" . self::TABLE . "')"),
            'type',
            'name'
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $version, array $options): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => $version,
            ] + $options);
        } finally {
            ob_end_clean();
        }
    }

    private function runMigration(?string $version = null): void
    {
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputPath(self::DIR),
            'migrationsInDb' => true,
        ];
        if ($version !== null) {
            $options['version'] = $version;
        }

        ob_start();
        try {
            Migrations::run($options);
        } finally {
            ob_end_clean();
        }
    }

    private function tableSql(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . self::TABLE . "'"
        )['sql'];
    }
}
