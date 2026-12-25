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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

/**
 * The type of a column in a file can be a text with values, for example with a CHECK. The SQL had
 * these values in upper case.
 *
 * @see https://github.com/phalcon/migrations/issues/679
 */
final class Issue679Test extends AbstractSqliteTestCase
{
    private const TABLE = 'issue_679';

    public function testTheCheckHasTheValuesOfTheFile(): void
    {
        Migration::setup(static::getMigrationsConfig());
        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', ['type' => "text CHECK (c IN ('a','B'))", 'notNull' => false]),
        ]]);

        $table = $this->getPhalconDb()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . self::TABLE . "'"
        );
        $this->assertStringContainsString("CHECK (c IN ('a','B'))", $table['sql']);
    }
}
