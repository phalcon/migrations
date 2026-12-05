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

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Throwable;

use function array_column;
use function array_map;
use function file_put_contents;
use function implode;
use function is_dir;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function sort;

/**
 * The helpers of the tests of a version that fails: migration files with methods, and a run that
 * keeps its output and its error. The table issue_350_a loads its rows; the method of issue_350_b
 * sends SQL to a table that does not exist.
 *
 * @see https://github.com/phalcon/migrations/issues/350
 */
trait Issue350Trait
{
    private string $dir = '';

    /**
     * A new adapter closes the connection of the run: a transaction that a failed test leaves
     * open must not lock the next test
     */
    private function closeRun(): void
    {
        Migrations::resetStorage();
        Migration::setup(static::getMigrationsConfig());
    }

    /**
     * @return string[]
     */
    private function columns(string $table): array
    {
        $names = [];
        foreach (Migration::getAdapter()->listColumns((string) Migration::getSchema(), $table) as $column) {
            $names[] = $column->getName();
        }

        return $names;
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
     * The PDO state of the connection of the run
     */
    private function inTransaction(): bool
    {
        return Migration::getAdapter()->getConnection()->inTransaction();
    }

    /**
     * The open transaction levels of the connection of the run
     */
    private function level(): int
    {
        return Migration::getAdapter()->getConnection()->getTransactionLevel();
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
     * The error line of a forward version that stops with no transaction
     */
    private function stoppedMessage(string $version): string
    {
        return Color::error(
            'Version ' . $version . ' stopped with no transaction: the tables before the error are changed, and'
            . ' the version is not in the log. Correct the error and run again. If the version loads data, run'
            . ' again with --truncate.'
        );
    }

    /**
     * The error line of a rollback that stops with no transaction
     */
    private function stoppedRollbackMessage(string $version): string
    {
        return Color::error(
            'The rollback of version ' . $version . ' stopped with no transaction: the tables before the error'
            . ' are changed, and the version is still in the log. Correct the error and run again.'
        );
    }

    /**
     * @return string[]
     */
    private function tables(): array
    {
        return Migration::getAdapter()->listTables((string) Migration::getSchema());
    }

    /**
     * issue_350_b: the method sends SQL to a table that does not exist
     */
    private function writeFailingTable(string $version, string $method = 'up'): void
    {
        $this->writeTable($version, 'issue_350_b', [
            $method => "\$this->getConnection()->execute('INSERT INTO issue_350_missing VALUES (1)');",
        ]);
    }

    /**
     * issue_350_a: the method loads the rows of the .dat file
     *
     * @param string[] $columns
     */
    private function writeLoadedTable(
        string $version,
        array $columns = ['id'],
        string $rows = "1\n2\n",
        string $method = 'up'
    ): void {
        $this->writeTable($version, 'issue_350_a', [$method => "\$this->batchInsert('issue_350_a', ['id']);"], $columns);
        file_put_contents($this->dir . '/' . $version . '/issue_350_a.dat', $rows);
    }

    /**
     * Writes the migration file of the table: a file that returns an anonymous class. The first
     * column is the integer primary key; the other columns are integers that accept null. Each
     * index is on the column id.
     *
     * @param array<string, string> $methods The body of each other method, by name
     * @param string[]              $columns
     * @param string[]              $indexes
     */
    private function writeTable(
        string $version,
        string $table,
        array $methods = [],
        array $columns = ['id'],
        array $indexes = []
    ): void {
        $definition = [];
        foreach ($columns as $position => $column) {
            $options      = $position === 0 ? "'notNull' => true, 'primary' => true, " : '';
            $definition[] = "new Column('" . $column . "', [" . $options . "'type' => Column::TYPE_INTEGER])";
        }

        $keys = "'columns' => [" . implode(', ', $definition) . ']';
        if ($indexes !== []) {
            $keys .= ", 'indexes' => [" . implode(', ', array_map(
                static fn (string $index): string => "new Index('" . $index . "', ['id'])",
                $indexes
            )) . ']';
        }

        $code = "<?php\n\nuse Phalcon\\Migrations\\Db\\Column;\nuse Phalcon\\Migrations\\Db\\Index;\n"
            . "use Phalcon\\Migrations\\Mvc\\Model\\Migration;\n\nreturn new class extends Migration {\n"
            . "    public function morph(): void\n    {\n"
            . "        \$this->morphTable('" . $table . "', [" . $keys . "]);\n    }\n";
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
