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

use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue345Trait;
use Phalcon\Migrations\Version\IncrementalItem;
use PHPUnit\Framework\Attributes\RequiresPhp;

use function mkdir;

/**
 * @see https://github.com/phalcon/migrations/issues/345
 */
final class Issue345Test extends AbstractSqliteTestCase
{
    use Issue345Trait;

    /**
     * From PHP 8.4, PDO reads the state of SQLite: after the COMMIT of the callback, the
     * transaction is not open (PHP 8.2 and 8.3 keep the flag of PDO)
     */
    #[RequiresPhp('>= 8.4')]
    public function testErrorOfTheRollbackDoesNotReplaceTheErrorOfTheCallback(): void
    {
        $this->assertRollbackErrorDoesNotReplaceTheErrorOfTheCallback();
    }

    /**
     * With no data export, generate writes no data file
     */
    public function testGenerateWithNoExportWritesNoDataFile(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE issue_345_items (id INTEGER NOT NULL PRIMARY KEY)');
        $this->getPhalconDb()->execute('INSERT INTO issue_345_items VALUES (1)');
        $dir = $this->getOutputDir('issue-345-no-export');
        mkdir($dir . '/1.0.0');

        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($dir);
        Migration::generate(new IncrementalItem('1.0.0'), 'issue_345_items');

        $this->assertFileDoesNotExist($dir . '/1.0.0/issue_345_items.dat');
    }
}
