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

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function ob_get_clean;
use function ob_start;

use const PHP_EOL;

/**
 * SQLite compares the names of the tables with the case of the letters not counted: clean --table
 * drops a table with its name in another case
 *
 * @see https://github.com/phalcon/migrations/issues/489
 */
final class Issue489Test extends AbstractSqliteTestCase
{
    public function testCleanDataOnlyWithANameInAnotherCaseDeletesTheRows(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "Users" ("id" INTEGER)');
        $db->execute('INSERT INTO "Users" ("id") VALUES (1)');

        $output = $this->clean(['tableName' => 'users', 'data-only' => true]);

        $this->assertSame(['Users'], $db->listTables(''));
        $this->assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) AS rows FROM "Users"')['rows']);
        $this->assertSame(Color::success('The data of table Users was deleted') . PHP_EOL, $output);
    }

    public function testCleanWithNamesInAnotherCaseDropsOnlyThoseTables(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE "Users" ("id" INTEGER)');
        $db->execute('CREATE TABLE "Orders" ("id" INTEGER)');
        $db->execute('CREATE TABLE "items" ("id" INTEGER)');

        $output = $this->clean(['tableName' => 'users, ORDERS']);

        $this->assertSame(['items'], $db->listTables(''));
        $this->assertSame(
            Color::success('Table Orders was dropped') . PHP_EOL
            . Color::success('Table Users was dropped') . PHP_EOL,
            $output
        );
    }

    /**
     * The output of clean with the options
     */
    private function clean(array $options): string
    {
        ob_start();
        try {
            Migrations::clean($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsInDb' => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
