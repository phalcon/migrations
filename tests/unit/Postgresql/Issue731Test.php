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

use Phalcon\Migrations\Exception\TableNotInMigrations;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_get_clean;
use function ob_start;

/**
 * PostgreSQL keeps the case of a table name: the file Users.php is not the file of the table users
 *
 * @see https://github.com/phalcon/migrations/issues/731
 */
final class Issue731Test extends AbstractPostgresqlTestCase
{
    public function testRunStopsForANameWithAnotherLetterCase(): void
    {
        $dir = $this->getOutputDir('issue-731');
        $this->writeMigrationFile($dir, '1.0.0', 'Issue731', ['id'], false);

        $this->expectException(TableNotInMigrations::class);

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$dir],
                'migrationsInDb' => true,
                'tableName'      => 'issue731',
            ]);
        } finally {
            ob_get_clean();
            $this->assertFalse($this->getPhalconDb()->tableExists('Issue731'));
        }
    }
}
