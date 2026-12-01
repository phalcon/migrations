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

use Phalcon\Migrations\Migration\Action\Generate;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use Phalcon\Migrations\Version\IncrementalItem;

use function file_get_contents;
use function file_put_contents;
use function iterator_to_array;
use function mkdir;

/**
 * The data file of a table with a boolean column and with column names that
 * need quotes: the writer writes a boolean as 1 or 0, the reader reads an
 * empty field of a boolean column as false, and the INSERT quotes the names.
 *
 * @see https://github.com/phalcon/migrations/issues/327
 */
final class Issue327Test extends AbstractPostgresqlTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migration::setup(static::getMigrationsConfig());

        $this->getPhalconDb()->execute(
            'CREATE TABLE "pg_327" ("id" INTEGER NOT NULL, "flag" BOOLEAN NULL, "active" BOOLEAN NULL,'
            . ' "note" TEXT NULL, "order" INTEGER NULL, "userId" INTEGER NULL)'
        );
    }

    public function testDataOfBooleanAndQuotedNamesLoadsBack(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO "pg_327" ("id", "flag", "order", "userId") VALUES (1, true, 5, 7), (2, false, 6, 8)');
        $dir = $this->getOutputDir('issue-327');
        mkdir($dir . '/1.0.0');

        $generate = new Generate('postgresql', $db->listColumns($this->getDefaultSchema(), 'pg_327'));
        iterator_to_array($generate->getColumns());
        $generate->createDumpFiles('pg_327', $dir . '/', $db, new IncrementalItem('1.0.0'), 'always');
        $this->assertSame("1,1,NULL,NULL,5,7\n2,0,NULL,NULL,6,8\n", file_get_contents($dir . '/1.0.0/pg_327.dat'));

        $db->execute('DELETE FROM "pg_327"');
        $this->migration($dir)->batchInsert('pg_327', ['id', 'flag', 'active', 'note', 'order', 'userId']);

        $this->assertSame(
            [
                ['id' => 1, 'flag' => true, 'order' => 5, 'userId' => 7],
                ['id' => 2, 'flag' => false, 'order' => 6, 'userId' => 8],
            ],
            $db->fetchAll('SELECT "id", "flag", "order", "userId" FROM "pg_327" ORDER BY "id"')
        );
    }

    /**
     * A file that an older version wrote: false is an empty field. An empty
     * field of a text column stays an empty text. A hand-written file can give
     * the names in quotes.
     */
    public function testEmptyFieldOfBooleanColumnLoadsAsFalse(): void
    {
        $dir = $this->getOutputDir('issue-327-old');
        mkdir($dir . '/1.0.0');
        file_put_contents($dir . '/1.0.0/pg_327.dat', "1,,,\n2,1,1,x\n");

        foreach ([['id', 'flag', 'active', 'note'], ['"id"', '"flag"', '"active"', '"note"']] as $fields) {
            $this->getPhalconDb()->execute('DELETE FROM "pg_327"');
            $this->migration($dir)->batchInsert('pg_327', $fields);

            $this->assertSame(
                [
                    ['id' => 1, 'flag' => false, 'active' => false, 'note' => ''],
                    ['id' => 2, 'flag' => true, 'active' => true, 'note' => 'x'],
                ],
                $this->getPhalconDb()->fetchAll('SELECT "id", "flag", "active", "note" FROM "pg_327" ORDER BY "id"')
            );
        }
    }

    private function migration(string $dir): MigrationFake
    {
        Migration::setMigrationPath($dir);
        $migration = new MigrationFake();
        $migration->setVersion('1.0.0');

        return $migration;
    }
}
