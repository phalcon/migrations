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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_end_clean;
use function ob_start;

/**
 * A table with one data column writes an empty text as an empty line in the data file. The read
 * gave SQL NULL for an empty line, so the run loaded NULL, and in a NOT NULL column the run
 * stopped. Now an empty line is an empty text.
 *
 * @see https://github.com/phalcon/migrations/issues/613
 */
final class Issue613Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-613';
    private const TABLE = 'issue_613';

    public function testRunKeepsAnEmptyTextOfANotNullColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (t TEXT NOT NULL)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (''), ('a')");

        $this->roundTrip();

        $this->assertSame(
            [['t' => ''], ['t' => 'a']],
            $db->fetchAll('SELECT t FROM ' . self::TABLE . ' ORDER BY t')
        );
    }

    /**
     * An empty text and SQL NULL stay different
     */
    public function testRunKeepsAnEmptyTextOfOneColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (t TEXT)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (''), ('a'), (NULL)");

        $this->roundTrip();

        $this->assertSame(
            [['t' => '', 'n' => false], ['t' => 'a', 'n' => false], ['t' => null, 'n' => true]],
            $db->fetchAll('SELECT t, t IS NULL AS n FROM ' . self::TABLE . ' ORDER BY t NULLS LAST')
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
