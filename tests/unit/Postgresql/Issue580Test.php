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
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_column;
use function array_combine;
use function array_keys;
use function array_replace;
use function file_put_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function var_export;

/**
 * A file with a constant that PostgreSQL stores as another type: the morph compares the stored
 * types, so a run of the file changes no column after the first run
 *
 * @see https://github.com/phalcon/migrations/issues/580
 */
final class Issue580Test extends AbstractPostgresqlTestCase
{
    /**
     * The constant of the file and the stored constant of each column
     */
    private const COLUMNS = [
        'c_datetime'   => [Column::TYPE_DATETIME, Column::TYPE_TIMESTAMP],
        'c_enum'       => [Column::TYPE_ENUM, Column::TYPE_VARCHAR],
        'c_float'      => [Column::TYPE_FLOAT, Column::TYPE_DOUBLE],
        'c_longblob'   => [Column::TYPE_LONGBLOB, Column::TYPE_BLOB],
        'c_longtext'   => [Column::TYPE_LONGTEXT, Column::TYPE_TEXT],
        'c_mediumblob' => [Column::TYPE_MEDIUMBLOB, Column::TYPE_BLOB],
        'c_mediumint'  => [Column::TYPE_MEDIUMINTEGER, Column::TYPE_INTEGER],
        'c_mediumtext' => [Column::TYPE_MEDIUMTEXT, Column::TYPE_TEXT],
        'c_tinyblob'   => [Column::TYPE_TINYBLOB, Column::TYPE_BLOB],
        'c_tinyint'    => [Column::TYPE_TINYINTEGER, Column::TYPE_SMALLINTEGER],
        'c_tinytext'   => [Column::TYPE_TINYTEXT, Column::TYPE_TEXT],
    ];

    /**
     * The other options of a column: the usual options of such a column give no change too
     */
    private const OPTIONS = [
        'c_datetime'  => ['notNull' => false],
        'c_enum'      => ['options' => ['a', 'b'], 'default' => 'a'],
        'c_float'     => ['default' => 1.5],
        'c_mediumint' => ['notNull' => false, 'default' => 5],
        'c_tinytext'  => ['notNull' => false, 'default' => 'x'],
    ];

    private const TABLE = 'issue_580';

    /**
     * The control: the test sees a change of the stored type
     */
    public function testRunOfAFileWithAnotherTypeChangesTheColumn(): void
    {
        $this->writeFile(__FUNCTION__, ['c_tinyint' => Column::TYPE_BIGINTEGER]);
        $this->runMigration(__FUNCTION__, '1.0.0');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringContainsString('ALTER COLUMN "c_tinyint" TYPE BIGINT', $output);
    }

    public function testRunOfAFileWithStoredTypesChangesNoColumn(): void
    {
        $this->writeFile(__FUNCTION__);
        $this->runMigration(__FUNCTION__, '1.0.0');

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertStringNotContainsString('CREATE TABLE', $output);
    }

    public function testRunOfTheFileMakesTheStoredTypes(): void
    {
        $this->writeFile(__FUNCTION__);

        $this->runMigration(__FUNCTION__, '1.0.0');

        $types = [];
        foreach ($this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE) as $name => $column) {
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
     *
     * @param array<string, string> $types
     */
    private function fileCode(array $types): string
    {
        $columns = "            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),\n";
        foreach ($types as $name => $type) {
            $columns .= "            new Column('" . $name . "', "
                . var_export(['type' => $type] + (self::OPTIONS[$name] ?? []), true) . "),\n";
        }

        return "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . self::TABLE . "', ['columns' => [\n" . $columns
            . "        ]]);\n    }\n};\n";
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

    /**
     * The file in the versions 1.0.0 and 1.0.1; the second version has the changes
     *
     * @param array<string, string> $changes
     */
    private function writeFile(string $name, array $changes = []): void
    {
        $dir   = $this->getOutputDir($name);
        $types = array_combine(array_keys(self::COLUMNS), array_column(self::COLUMNS, 0));
        foreach (['1.0.0' => $types, '1.0.1' => array_replace($types, $changes)] as $version => $versionTypes) {
            mkdir($dir . '/' . $version);
            file_put_contents($dir . '/' . $version . '/' . self::TABLE . '.php', $this->fileCode($versionTypes));
        }
    }
}
