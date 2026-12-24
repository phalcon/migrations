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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Throwable;

use function array_column;
use function array_map;
use function array_values;
use function file_get_contents;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function preg_quote;
use function preg_replace;
use function sort;
use function str_replace;

/**
 * The helpers of the tests that write the migration files of versions in a folder and run them
 */
trait VersionFilesTrait
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        // A test that calls Migration before a run must not use the connection of the test before it
        Migration::setup(static::getMigrationsConfig());
        $this->dir = $this->getOutputDir('version-files');
    }

    protected function tearDown(): void
    {
        // A new adapter closes the connection of the run
        Migrations::resetStorage();
        Migration::setup(static::getMigrationsConfig());
        $this->removeDir($this->dir);

        parent::tearDown();
    }

    /**
     * The dialect adds and drops the foreign keys and the primary key of a table that exists (MySQL,
     * PostgreSQL)
     */
    private function changesKeys(): bool
    {
        return DialectFactory::create((string) static::getMigrationsConfig()->adapter)->changesKeys();
    }

    /**
     * @return string[]
     */
    private function columnNames(string $table): array
    {
        return array_values(array_map(
            static fn (Column $column): string => $column->getName(),
            Migration::getAdapter()->listColumns((string) Migration::getSchema(), $table)
        ));
    }

    /**
     * @return int[]
     */
    private function ids(string $table): array
    {
        return array_map(
            'intval',
            array_column(Migration::getAdapter()->fetchAll('SELECT id FROM ' . $table . ' ORDER BY id'), 'id')
        );
    }

    /**
     * @return string[]
     */
    private function indexNames(string $table): array
    {
        return array_values(array_map(
            static fn (Index $index): string => $index->getName(),
            Migration::getAdapter()->listIndexes((string) Migration::getSchema(), $table)
        ));
    }

    /**
     * @return string[]
     */
    private function logged(): array
    {
        $versions = array_column(
            Migration::getAdapter()->fetchAll('SELECT version FROM phalcon_migrations'),
            'version'
        );
        sort($versions);

        return $versions;
    }

    /**
     * The tables that the foreign keys of the table refer to
     *
     * @return string[]
     */
    private function referencedTables(string $table): array
    {
        $tables = array_map(
            static fn (Reference $reference): string => $reference->getReferencedTable(),
            Migration::getAdapter()->listReferences((string) Migration::getSchema(), $table)
        );
        sort($tables);

        return $tables;
    }

    /**
     * Removes a key (for example 'columns') from the morphTable() call of a file of writeTable()
     */
    private function removeDefinitionKey(string $version, string $table, string $key): void
    {
        $file = $this->dir . '/' . $version . '/' . $table . '.php';
        file_put_contents($file, (string) preg_replace(
            "/^ +'" . preg_quote($key, '/') . "' +=> .*\n/m",
            '',
            (string) file_get_contents($file)
        ));
    }

    /**
     * Replaces a text in the file of the table that writeTable() wrote
     */
    private function replaceInFile(string $version, string $table, string $search, string $replace): void
    {
        $file = $this->dir . '/' . $version . '/' . $table . '.php';
        file_put_contents($file, str_replace($search, $replace, (string) file_get_contents($file)));
    }

    /**
     * Runs the versions of the folder, with the database log
     *
     * @return array{0: string, 1: Throwable|null} The output and the error of the run
     */
    private function runVersions(array $options = []): array
    {
        $error = null;
        ob_start();
        try {
            Migrations::run($options + [
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->dir],
                'migrationsInDb' => true,
            ]);
        } catch (Throwable $exception) {
            $error = $exception;
        } finally {
            $output = (string) ob_get_clean();
        }

        return [$output, $error];
    }

    /**
     * @return string[]
     */
    private function tables(): array
    {
        return Migration::getAdapter()->listTables((string) Migration::getSchema());
    }

    /**
     * Puts code before and after the morphTable() call in the morph() of the file of the table
     */
    private function wrapMorphTable(string $version, string $table, string $before, string $after): void
    {
        $file = $this->dir . '/' . $version . '/' . $table . '.php';
        file_put_contents($file, str_replace(
            ["        \$this->morphTable(", "        ]);\n    }\n"],
            ["        " . $before . "\$this->morphTable(", "        ]);" . $after . "\n    }\n"],
            (string) file_get_contents($file)
        ));
    }

    /**
     * Writes the migration file of the table: a file that returns an anonymous class. The first
     * column is the integer primary key; the other columns are integers that accept null.
     *
     * @param string[]                     $columns
     * @param array<string, string[]>      $references    The referenced table and column, by column
     * @param array<string, string>        $methods       The body of each other method, by name
     * @param string[]                     $uniqueIndexes A unique index on each of these columns
     */
    private function writeTable(
        string $version,
        string $table,
        array $columns,
        array $references = [],
        array $methods = [],
        array $uniqueIndexes = []
    ): void {
        $definition = [];
        foreach ($columns as $position => $column) {
            $options      = $position === 0 ? "'notNull' => true, 'primary' => true, " : '';
            $definition[] = "new Column('" . $column . "', [" . $options . "'type' => Column::TYPE_INTEGER])";
        }

        $indexes = ["new Index('PRIMARY', ['id'], 'PRIMARY')"];
        foreach ($uniqueIndexes as $column) {
            $indexes[] = "new Index('" . $table . '_' . $column . "', ['" . $column . "'], 'UNIQUE')";
        }

        $keys = [];
        foreach ($references as $column => [$referencedTable, $referencedColumn]) {
            $keys[] = "new Reference('fk_" . $table . '_' . $column . "', ['referencedTable' => '"
                . $referencedTable . "', 'columns' => ['" . $column . "'], 'referencedColumns' => ['"
                . $referencedColumn . "']])";
        }

        $code = "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Db\\Reference;\nuse Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\n"
            . "return new class extends Migration {\n    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . $table . "', [\n"
            . "            'columns'    => [" . implode(', ', $definition) . "],\n"
            . "            'indexes'    => [" . implode(', ', $indexes) . "],\n"
            . "            'references' => [" . implode(', ', $keys) . "],\n"
            . "        ]);\n    }\n";
        foreach ($methods as $name => $body) {
            $code .= "\n    public function " . $name . "(): void\n    {\n        " . $body . "\n    }\n";
        }

        $folder = $this->dir . '/' . $version;
        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        file_put_contents($folder . '/' . $table . '.php', $code . "};\n");
    }
}
