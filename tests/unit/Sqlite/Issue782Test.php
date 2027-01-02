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

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\TestWith;

use function ob_end_clean;
use function ob_start;
use function scandir;

/**
 * generate with a list of tables and the name of another database, which is empty, wrote a drop file, and a run on the
 * correct database dropped the live table with its rows
 *
 * @see https://github.com/phalcon/migrations/issues/782
 */
final class Issue782Test extends AbstractSqliteTestCase
{
    use VersionFilesTrait;

    #[TestWith([null], 'no data')]
    #[TestWith(['always'], 'with data')]
    public function testGenerateWithAListOnAnEmptyDatabaseKeepsTheLiveTable(?string $exportData): void
    {
        $this->writeTable('1.0.0', 'issue_782', ['id']);
        $this->runVersions();
        $this->getPhalconDb()->execute('INSERT INTO issue_782 VALUES (1)');
        $empty = $this->getOutputPath('sqlite-test') . '/empty.sqlite';
        $error = null;

        ob_start();
        try {
            Migrations::generate([
                'config'        => Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => $empty]]),
                'exportData'    => $exportData,
                'migrationsDir' => [$this->dir],
                'tableName'     => 'issue_782',
                'version'       => '1.1.0',
            ]);
        } catch (DatabaseTableNotFound $exception) {
            $error = $exception;
        } finally {
            ob_end_clean();
        }

        [, $runError] = $this->runVersions();

        $this->assertNull($runError);
        $this->assertSame([1], $this->ids('issue_782'));
        $this->assertSame(['.', '..', '1.0.0'], scandir($this->dir));
        $this->assertInstanceOf(DatabaseTableNotFound::class, $error);
    }

    /**
     * The prefix matches the log table, so generate does not stop
     */
    public function testGenerateWithAPrefixOfOnlyTheLogTableWritesNoDropFile(): void
    {
        $this->writeTable('1.0.0', 'phalcon_782', ['id']);
        $this->runVersions();
        $this->getPhalconDb()->execute('DROP TABLE phalcon_782');

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'tableName'     => 'phalcon*',
                'version'       => '1.1.0',
            ]);
        } finally {
            ob_end_clean();
        }

        $this->assertFileDoesNotExist($this->dir . '/1.1.0/phalcon_782.php');
    }
}
