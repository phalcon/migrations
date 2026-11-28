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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;

use function file_put_contents;
use function ob_end_clean;
use function ob_start;

/**
 * Only SQLite has internal sqlite_ tables: on MySQL, a table with this name is
 * a table of the user.
 *
 * @see https://github.com/phalcon/migrations/issues/279
 */
final class Issue279Test extends AbstractMysqlTestCase
{
    public function testImportLogCountsATableNamedSqlite(): void
    {
        $this->getPhalconDb()->createTable('sqlite_data', $_ENV['MYSQL_TEST_DB_DATABASE'], [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            ],
        ]);
        $logPath = $this->getOutputDir('issue-279-mysql') . '/migration-version';
        file_put_contents($logPath, "1.0.0\n");

        ob_start();
        try {
            Migrations::importLog([
                'config'    => static::getMigrationsConfig(),
                'log-path'  => $logPath,
                'log-table' => 'issue_279_log',
            ]);
        } finally {
            ob_end_clean();
        }

        $versions = $this->getPhalconDb()->fetchAll('SELECT version FROM issue_279_log');
        $this->assertSame([['version' => '1.0.0']], $versions);
    }
}
