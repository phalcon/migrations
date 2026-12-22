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

use function ob_end_clean;
use function ob_start;

/**
 * A table with one data column writes an empty text as an empty line in the data file. The read
 * gave SQL NULL for an empty line, so the run loaded NULL, and in a NOT NULL column the run
 * stopped. Now an empty line is an empty text.
 *
 * @see https://github.com/phalcon/migrations/issues/613
 */
final class Issue613Test extends AbstractSqliteTestCase
{
    private const DIR   = 'sqlite-test/issue-613';
    private const TABLE = 'issue_613';

    public function testRunKeepsAnEmptyTextOfANotNullColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (t TEXT NOT NULL)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (''), ('a')");

        $this->roundTrip();

        $this->assertSame(
            [['t' => '', 'tt' => 'text'], ['t' => 'a', 'tt' => 'text']],
            $db->fetchAll('SELECT t, typeof(t) AS tt FROM ' . self::TABLE . ' ORDER BY t')
        );
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir(self::DIR),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => 'always',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * generate with the data, drop the table, then run
     */
    private function roundTrip(): void
    {
        $this->generate();
        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration();
    }

    private function runMigration(): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
