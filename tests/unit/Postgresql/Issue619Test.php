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

use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * A migration file of an earlier version with the column class of Phalcon and a type from 30 to
 * 47: the bridge gave TYPE_VARCHAR, so the run made a CHARACTER VARYING column, and changed a live
 * column of such a type to it. Now TYPE_BYTEA (30) is a BYTEA column, and the run stops on a type
 * that the package does not have, before it changes the table.
 *
 * @see https://github.com/phalcon/migrations/issues/619
 */
final class Issue619Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-619';
    private const TABLE = 'issue_619';

    public function testRunKeepsALiveByteaColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, b BYTEA)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '\\xDEADBEEF')");

        $this->runFile('TYPE_BYTEA');

        $this->assertSame('bytea', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'b' => 'deadbeef']],
            $db->fetchAll("SELECT id, encode(b, 'hex') AS b FROM " . self::TABLE)
        );
    }

    public function testRunMakesAByteaColumn(): void
    {
        $this->runFile('TYPE_BYTEA');

        $this->assertSame('bytea', $this->dataType());
    }

    public function testRunStopsOnATypeWithNoPackageType(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, b INET)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '192.168.0.1')");

        try {
            $this->runFile('TYPE_INET');
            $this->fail('The run did not stop');
        } catch (UnknownColumnTypeException $exception) {
            $this->assertSame(
                'Unrecognized data type "31" for column "b" of the table "' . self::TABLE . '".',
                $exception->getMessage()
            );
        }

        $this->assertSame('inet', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'b' => '192.168.0.1']],
            $db->fetchAll('SELECT id, host(b) AS b FROM ' . self::TABLE)
        );
    }

    private function dataType(): string
    {
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema()"
            . " AND table_name = '" . self::TABLE . "' AND column_name = 'b'"
        );

        return (string) ($row['data_type'] ?? '');
    }

    /**
     * Runs the migration file of the issue with the type: it uses the column class of Phalcon (the
     * test shim)
     */
    private function runFile(string $type): void
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('b', ['type' => Column::" . $type . "]),\n"
            . "        ]]);\n    }\n};\n"
        );

        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $dir,
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
