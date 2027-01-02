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
use Phalcon\Migrations\Tests\VersionFilesTrait;

use function file_get_contents;
use function ob_end_clean;
use function ob_start;

/**
 * An infinite number of a numeric column is a number after a run, and the text INF of a text column is a text
 *
 * @see https://github.com/phalcon/migrations/issues/788
 */
final class Issue788Test extends AbstractSqliteTestCase
{
    use VersionFilesTrait;

    public function testInfiniteNumberIsANumber(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_788 (id INTEGER NOT NULL PRIMARY KEY, r REAL, d DECIMAL(10,2), t TEXT)');
        $db->execute(
            "INSERT INTO issue_788 VALUES (1, 9e999, -9e999, 'INF'), (2, -9e999, 9e999, '-INF'), (3, 1, 2, '')"
        );
        $sql  = 'SELECT typeof(r) AS r_type, r > 1e308 AS r_max, r < -1e308 AS r_min, typeof(d) AS d_type,'
            . ' d > 1e308 AS d_max, d < -1e308 AS d_min, t FROM issue_788 ORDER BY id';
        $rows = $db->fetchAll($sql);

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'exportData'    => 'always',
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_788',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $db->execute('DROP TABLE issue_788');
        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertStringStartsWith(
            "1,INF,-INF,INF\n2,-INF,INF,-INF\n",
            (string) file_get_contents($this->dir . '/1.0.0/issue_788.dat')
        );
        $this->assertSame($rows, $db->fetchAll($sql));
    }
}
