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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Utils\Config;

use function array_merge;
use function ob_end_clean;
use function ob_start;
use function scandir;

/**
 * With an empty schema in the configuration, the package looked in a schema with no name: generate wrote a drop file
 * for a table that exists, and a run of the file dropped the table with its rows
 *
 * @see https://github.com/phalcon/migrations/issues/776
 */
final class Issue776Test extends AbstractMysqlTestCase
{
    public function testGenerateAndRunWithAnEmptySchemaKeepTheTable(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE issue_776 (id INTEGER NOT NULL PRIMARY KEY)');
        $this->getPhalconDb()->execute('INSERT INTO issue_776 VALUES (1)');
        $config = static::getMigrationsConfig();
        $empty  = Config::fromArray(['database' => array_merge($config->toArray(), ['schema' => ''])]);
        $dir    = $this->getOutputDir('issue-776');

        ob_start();
        try {
            foreach ([$config, $empty] as $current) {
                Migrations::generate(['config' => $current, 'migrationsDir' => $dir, 'tableName' => 'issue_776']);
                Migrations::run(['config' => $current, 'migrationsDir' => $dir]);
            }
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['.', '..', '1.0.0'], scandir($dir));
        $this->assertNumRecords(1, 'issue_776');
    }
}
