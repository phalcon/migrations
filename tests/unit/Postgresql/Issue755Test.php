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

use ErrorException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_end_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;

/**
 * PDO gives the NaN of a REAL or DOUBLE PRECISION column as a PHP float. PHP 8.5 gives a warning for the cast of this
 * float to a text: an error handler that throws stopped generate.
 *
 * @see https://github.com/phalcon/migrations/issues/755
 */
final class Issue755Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-755';
    private const TABLE = 'issue_755';

    public function testRunKeepsTheSpecialNumbers(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            'CREATE TABLE ' . self::TABLE . ' (id INTEGER PRIMARY KEY, r REAL, d DOUBLE PRECISION, n NUMERIC)'
        );
        $db->execute(
            'INSERT INTO ' . self::TABLE . " VALUES (1, 'NaN', 'NaN', 'NaN'), (2, 'Infinity', '-Infinity', 1),"
            . ' (3, 1.5, -0.1, 2)'
        );
        $before = $this->rows();

        $this->generate();
        $db->execute('DROP TABLE ' . self::TABLE);
        $this->runMigration();

        $this->assertSame(['id' => 1, 'r' => 'NaN', 'd' => 'NaN', 'n' => 'NaN'], $before[0]);
        $this->assertSame($before, $this->rows());
    }

    private function generate(): void
    {
        set_error_handler(static function (int $level, string $message, string $file, int $line): never {
            throw new ErrorException($message, 0, $level, $file, $line);
        });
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
            restore_error_handler();
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getPhalconDb()->fetchAll(
            'SELECT id, r::text AS r, d::text AS d, n::text AS n FROM ' . self::TABLE . ' ORDER BY id'
        );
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
