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

use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * A migration file of an earlier version with the column class of Phalcon and its TYPE_UUID (29):
 * the bridge had no row for 29 and gave TYPE_VARCHAR, so the run made a CHARACTER VARYING column,
 * and changed a live UUID column to it. Now the type is UUID.
 *
 * @see https://github.com/phalcon/migrations/issues/617
 */
final class Issue617Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-617';
    private const TABLE = 'issue_617';

    /**
     * A run of an earlier version changed the column to CHARACTER VARYING. The run changes it back
     * with USING, and the value stays (#622).
     */
    public function testRunChangesALiveVarcharColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, u CHARACTER VARYING)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, 'a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11')");

        $this->runFile();

        $this->assertSame('uuid', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'u' => 'a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11']],
            $db->fetchAll('SELECT id, u FROM ' . self::TABLE)
        );
    }

    public function testRunKeepsALiveUuidColumn(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, u UUID)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, 'a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11')");

        $this->runFile();

        $this->assertSame('uuid', $this->dataType());
        $this->assertSame(
            [['id' => 1, 'u' => 'a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11']],
            $db->fetchAll('SELECT id, u FROM ' . self::TABLE)
        );
    }

    public function testRunMakesAUuidColumn(): void
    {
        $this->runFile();

        $this->assertSame('uuid', $this->dataType());
    }

    /**
     * A text that is not a UUID, for example an empty text, stops the run, and the column does not
     * change (#622)
     */
    public function testRunStopsOnAnEmptyText(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, u CHARACTER VARYING)');
        $db->execute('INSERT INTO ' . self::TABLE . " VALUES (1, '')");

        try {
            $this->runFile();
            $this->fail('The run did not stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertStringContainsString('invalid input syntax for type uuid', $exception->getMessage());
        }
        $this->assertSame('character varying', $this->dataType());
    }

    private function dataType(): string
    {
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema()"
            . " AND table_name = '" . self::TABLE . "' AND column_name = 'u'"
        );

        return (string) ($row['data_type'] ?? '');
    }

    /**
     * Runs the migration file of the issue: it uses the column class of Phalcon (the test shim)
     */
    private function runFile(): void
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),\n"
            . "            new Column('u', ['type' => Column::TYPE_UUID]),\n"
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
