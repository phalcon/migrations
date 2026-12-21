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
use Phalcon\Migrations\Db\Dialect\SqliteDialect;
use Phalcon\Migrations\Db\FieldDefinition;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_column;
use function array_combine;
use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function var_export;

/**
 * A file with a constant that SQLite stores as another type: the morph compares the stored types,
 * so it finds no change of the column after the first run. SQLite sends no statement for a
 * change of the type, so the tests also check the compare of the morph.
 *
 * @see https://github.com/phalcon/migrations/issues/580
 */
final class Issue580Test extends AbstractSqliteTestCase
{
    /**
     * The constant of the file and the stored constant of each column
     */
    private const COLUMNS = [
        'c_bigint'     => [Column::TYPE_BIGINTEGER, Column::TYPE_INTEGER],
        'c_bit'        => [Column::TYPE_BIT, Column::TYPE_INTEGER],
        'c_boolean'    => [Column::TYPE_BOOLEAN, Column::TYPE_INTEGER],
        'c_char'       => [Column::TYPE_CHAR, Column::TYPE_VARCHAR],
        'c_double'     => [Column::TYPE_DOUBLE, Column::TYPE_FLOAT],
        'c_enum'       => [Column::TYPE_ENUM, Column::TYPE_TEXT],
        'c_json'       => [Column::TYPE_JSON, Column::TYPE_TEXT],
        'c_jsonb'      => [Column::TYPE_JSONB, Column::TYPE_TEXT],
        'c_longblob'   => [Column::TYPE_LONGBLOB, Column::TYPE_BLOB],
        'c_longtext'   => [Column::TYPE_LONGTEXT, Column::TYPE_TEXT],
        'c_mediumblob' => [Column::TYPE_MEDIUMBLOB, Column::TYPE_BLOB],
        'c_mediumint'  => [Column::TYPE_MEDIUMINTEGER, Column::TYPE_INTEGER],
        'c_mediumtext' => [Column::TYPE_MEDIUMTEXT, Column::TYPE_TEXT],
        'c_smallint'   => [Column::TYPE_SMALLINTEGER, Column::TYPE_INTEGER],
        'c_time'       => [Column::TYPE_TIME, Column::TYPE_TEXT],
        'c_timestamp'  => [Column::TYPE_TIMESTAMP, Column::TYPE_DATETIME],
        'c_tinyblob'   => [Column::TYPE_TINYBLOB, Column::TYPE_BLOB],
        'c_tinyint'    => [Column::TYPE_TINYINTEGER, Column::TYPE_INTEGER],
        'c_tinytext'   => [Column::TYPE_TINYTEXT, Column::TYPE_TEXT],
        'c_varchar'    => [Column::TYPE_VARCHAR, Column::TYPE_TEXT],
    ];

    /**
     * The other options of a column, as a file from MySQL has them
     */
    private const OPTIONS = [
        'c_char'    => ['size' => 10],
        'c_enum'    => ['options' => ['a', 'b']],
        'c_varchar' => ['size' => 20],
    ];

    private const TABLE = 'issue_580';

    /**
     * The control: the compare finds a change of the stored type
     */
    public function testCompareFindsAnotherStoredType(): void
    {
        $this->writeFile(__FUNCTION__);
        $this->runMigration(__FUNCTION__);

        $current = $this->getPhalconDb()->listColumns('', self::TABLE)['c_tinytext'];

        $this->assertTrue($this->isChanged(new Column('c_tinytext', ['type' => Column::TYPE_BLOB]), $current));
    }

    public function testCompareFindsNoChangeForTheStoredTypes(): void
    {
        $this->writeFile(__FUNCTION__);
        $this->runMigration(__FUNCTION__);

        $columns = $this->getPhalconDb()->listColumns('', self::TABLE);
        foreach (self::COLUMNS as $name => [$type]) {
            $file = new Column($name, ['type' => $type] + (self::OPTIONS[$name] ?? []));
            $this->assertFalse($this->isChanged($file, $columns[$name]), $name);
        }
    }

    public function testRunOfAFileWithStoredTypesChangesNoColumn(): void
    {
        $this->writeFile(__FUNCTION__);
        $this->runMigration(__FUNCTION__, '1.0.0');
        $before = $this->tableSql();

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertStringNotContainsString('CREATE TABLE', $output);
        $this->assertSame($before, $this->tableSql());
    }

    public function testRunOfTheFileMakesTheStoredTypes(): void
    {
        $this->writeFile(__FUNCTION__);

        $this->runMigration(__FUNCTION__, '1.0.0');

        $types = [];
        foreach ($this->getPhalconDb()->listColumns('', self::TABLE) as $name => $column) {
            $types[$name] = $column->getType();
        }
        $this->assertSame(
            ['id' => Column::TYPE_INTEGER]
            + array_combine(array_keys(self::COLUMNS), array_column(self::COLUMNS, 1)),
            $types
        );
    }

    /**
     * The code of a file with the table and a column for each type
     */
    private function fileCode(): string
    {
        $columns = "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),\n";
        foreach (self::COLUMNS as $name => [$type]) {
            $columns .= "            new Column('" . $name . "', "
                . var_export(['type' => $type] + (self::OPTIONS[$name] ?? []), true) . "),\n";
        }

        return "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n" . $columns
            . "        ]]);\n    }\n};\n";
    }

    /**
     * The compare of the morph: each column in its normal form
     */
    private function isChanged(Column $file, Column $current): bool
    {
        $dialect = new SqliteDialect();

        return (new FieldDefinition($file, compareColumn: $dialect->normalizeColumn($file)))
            ->isChanged(new FieldDefinition($current, compareColumn: $dialect->normalizeColumn($current)));
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name, ?string $version = null): string
    {
        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputPath($name),
            'migrationsInDb' => true,
            'verbose'        => true,
        ];
        if ($version !== null) {
            $options['version'] = $version;
        }

        ob_start();
        try {
            Migrations::run($options);
        } finally {
            $output = (string) ob_get_clean();
        }
        Migrations::resetStorage();

        return $output;
    }

    private function tableSql(): string
    {
        return (string) $this->getPhalconDb()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = '" . self::TABLE . "'"
        )['sql'];
    }

    /**
     * The same file in the versions 1.0.0 and 1.0.1
     */
    private function writeFile(string $name): void
    {
        $dir = $this->getOutputDir($name);
        foreach (['1.0.0', '1.0.1'] as $version) {
            mkdir($dir . '/' . $version);
            file_put_contents($dir . '/' . $version . '/' . self::TABLE . '.php', $this->fileCode());
        }
    }
}
