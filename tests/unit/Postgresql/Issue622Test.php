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

use function array_column;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;

/**
 * A change of the base type of a column: the morph writes USING, as the hint of PostgreSQL says.
 * A value that PostgreSQL cannot cast, or a value that is too long, still stops the run.
 *
 * @see https://github.com/phalcon/migrations/issues/622
 */
final class Issue622Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-test/issue-622';
    private const ID    = "'type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true";
    private const TABLE = 'issue_622';

    /**
     * A cast that PostgreSQL does only on request: 0 is false, each other value is true
     */
    public function testRunCastsIntegersToBooleans(): void
    {
        $this->createTable('c INTEGER', '(1, 5), (2, 0)');

        $this->runFile(['id' => self::ID, 'c' => "'type' => Column::TYPE_BOOLEAN"]);

        $this->assertSame('boolean', $this->dataType('c'));
        $this->assertSame(['true', 'false'], $this->values());
    }

    /**
     * The live default cannot be cast to the new type: the morph drops it in the same statement,
     * and then sets the default of the file
     */
    public function testRunCastsTextsToIntegers(): void
    {
        $this->createTable("c CHARACTER VARYING(10) DEFAULT '5'", "(1, '7')");

        $this->runFile(['id' => self::ID, 'c' => "'type' => Column::TYPE_INTEGER, 'default' => 5"]);

        $this->assertSame('integer', $this->dataType('c'));
        $this->assertSame(['7'], $this->values());
        $this->assertSame('5', $this->columnDefault());
    }

    public function testRunKeepsTheSequenceOfASerialKey(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id SERIAL PRIMARY KEY, c INTEGER)');
        $db->execute('INSERT INTO ' . self::TABLE . ' (c) VALUES (1)');

        $this->runFile([
            'id' => "'type' => Column::TYPE_BIGINTEGER, 'notNull' => true, 'primary' => true, 'autoIncrement' => true",
            'c'  => "'type' => Column::TYPE_INTEGER",
        ]);
        $db->execute('INSERT INTO ' . self::TABLE . ' (c) VALUES (2)');

        $this->assertSame('bigint', $this->dataType('id'));
        $this->assertSame(
            [1, 2],
            array_column($db->fetchAll('SELECT id FROM ' . self::TABLE . ' ORDER BY id'), 'id')
        );
    }

    /**
     * The cast in USING has no size: a value that is too long stops, and is not cut
     */
    public function testRunStopsOnAValueThatIsTooLong(): void
    {
        $this->createTable('c CHARACTER VARYING(20)', "(1, 'abcdefghijklmno')");

        $this->assertRunStops("'type' => Column::TYPE_CHAR, 'size' => 10", 'value too long for type character(10)');

        $this->assertSame('character varying', $this->dataType('c'));
        $this->assertSame(['abcdefghijklmno'], $this->values());
    }

    public function testRunStopsOnAValueWithNoCast(): void
    {
        $this->createTable('c CHARACTER VARYING(10)', "(1, 'abc')");

        $this->assertRunStops("'type' => Column::TYPE_INTEGER", 'invalid input syntax for type integer');

        $this->assertSame('character varying', $this->dataType('c'));
        $this->assertSame(['abc'], $this->values());
    }

    private function assertRunStops(string $options, string $message): void
    {
        try {
            $this->runFile(['id' => self::ID, 'c' => $options]);
            $this->fail('The run did not stop');
        } catch (FailedToModifyColumn $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function columnDefault(): ?string
    {
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT column_default FROM information_schema.columns WHERE table_schema = current_schema()"
            . " AND table_name = '" . self::TABLE . "' AND column_name = 'c'"
        );

        return $row['column_default'] ?? null;
    }

    /**
     * The table with the key id and one more column, with rows
     */
    private function createTable(string $column, string $rows): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE ' . self::TABLE . ' (id INTEGER NOT NULL PRIMARY KEY, ' . $column . ')');
        $db->execute('INSERT INTO ' . self::TABLE . ' VALUES ' . $rows);
    }

    private function dataType(string $column): string
    {
        $row = $this->getPhalconDb()->fetchOne(
            "SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema()"
            . " AND table_name = '" . self::TABLE . "' AND column_name = '" . $column . "'"
        );

        return (string) ($row['data_type'] ?? '');
    }

    /**
     * Runs a migration file of the package with the columns (the name, and the PHP code of the
     * options)
     *
     * @param array<string, string> $columns
     */
    private function runFile(array $columns): void
    {
        $code = '';
        foreach ($columns as $name => $options) {
            $code .= "            new Column('" . $name . "', [" . $options . "]),\n";
        }

        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0');
        file_put_contents(
            $dir . '/1.0.0/' . self::TABLE . '.php',
            "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n"
            . $code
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

    /**
     * The values of the column c as texts, in the order of the key
     *
     * @return list<mixed>
     */
    private function values(): array
    {
        return array_column(
            $this->getPhalconDb()->fetchAll('SELECT c::TEXT AS c FROM ' . self::TABLE . ' ORDER BY id'),
            'c'
        );
    }
}
