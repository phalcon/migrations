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

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function ob_get_clean;
use function ob_start;

use const PHP_EOL;

/**
 * PostgreSQL compares the exact names of the tables: clean --table drops only the table with the
 * exact name
 *
 * @see https://github.com/phalcon/migrations/issues/489
 */
final class Issue489Test extends AbstractPostgresqlTestCase
{
    public function testCleanWithANameDropsOnlyTheTableWithThatName(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "Users" ("id" INTEGER)');
        $db->execute('CREATE TABLE "users" ("id" INTEGER)');

        ob_start();
        try {
            Migrations::clean([
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
                'tableName'      => 'users',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $tables = $db->listTables($this->getDefaultSchema());
        $this->assertContains('Users', $tables);
        $this->assertNotContains('users', $tables);
        $this->assertSame(Color::success('Table users was dropped') . PHP_EOL, $output);
    }
}
