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

use Phalcon\Migrations\Exception\IndexColumnNotInTable;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * An index on a column that the table does not have: the morph stops before it changes the
 * table, with the name of the index and of the column.
 *
 * @see https://github.com/phalcon/migrations/issues/578
 */
final class Issue578Test extends AbstractPostgresqlTestCase
{
    private const DIR     = 'pg-test/issue-578';
    private const MESSAGE = "The index 'idx_b' of the table 'issue_578' has the column 'b', which the table "
        . 'does not have.';
    private const TABLE   = 'issue_578';

    /**
     * The file adds the column c: the morph stops before the add
     */
    public function testRunOfALiveTableStops(): void
    {
        $this->getPhalconDb()->execute('CREATE TABLE ' . self::TABLE . ' (a INTEGER)');
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER]), "
            . "new Column('c', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertSame(
            ['a'],
            array_keys($this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE))
        );
    }

    public function testRunOfANewTableStops(): void
    {
        $this->writeFile(
            "['columns' => [new Column('a', ['type' => Column::TYPE_INTEGER])], "
            . "'indexes' => [new Index('idx_b', ['b'])]]"
        );

        $this->assertStop();

        $this->assertFalse($this->getPhalconDb()->tableExists(self::TABLE, $this->getDefaultSchema()));
    }

    private function assertStop(): void
    {
        try {
            $this->runMigration();
            $this->fail('The run did not stop');
        } catch (IndexColumnNotInTable $exception) {
            $this->assertSame(self::MESSAGE, $exception->getMessage());
        }
    }

    private function runMigration(): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath(self::DIR),
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The file of the version 1.0.0, with the definition of the table
     */
    private function writeFile(string $definition): void
    {
        $dir = $this->getOutputDir(self::DIR) . '/1.0.0';
        mkdir($dir);
        file_put_contents(
            $dir . '/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', " . $definition . ");\n    }\n};\n"
        );
    }
}
