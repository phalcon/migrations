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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;

/**
 * PostgreSQL shows a character of 4 bytes, so a ? in the file is not a lost character
 *
 * @see https://github.com/phalcon/migrations/issues/703
 */
final class Issue703Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_703';

    public function testMorphChangesTheDefaultToARealQuestionMark(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . " (id INTEGER NOT NULL, c VARCHAR(20) DEFAULT '\u{1F600}')");
        Migration::setup(static::getMigrationsConfig());

        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', ['type' => Column::TYPE_VARCHAR, 'size' => 20, 'notNull' => false, 'default' => '?']),
        ]]);

        $this->assertSame('?', $db->listColumns($this->getDefaultSchema(), self::TABLE)['c']->getDefault());
    }
}
