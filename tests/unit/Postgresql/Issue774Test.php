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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_diff;
use function array_keys;
use function array_values;
use function ob_get_clean;
use function ob_start;
use function scandir;
use function substr_count;

/**
 * PostgreSQL cuts a table name to 63 bytes: generate wrote a drop file for the long name of a migration file, and
 * a run of the file dropped the table with its rows
 *
 * @see https://github.com/phalcon/migrations/issues/774
 */
final class Issue774Test extends AbstractPostgresqlTestCase
{
    private const CUT = 'issue_774_customer_customer_customer_customer_customer_customer';

    private const LONG = self::CUT . '_orders';

    public function testExportPrintsTheNewestFileOfTheTable(): void
    {
        $dir = $this->getOutputDir('issue-774');
        $this->writeMigrationFile($dir, '1.0.0', self::LONG, ['id'], false);
        $this->writeMigrationFile($dir, '1.0.1', self::CUT, ['id', 'c'], false);

        $output = $this->act('export', $dir);

        $this->assertSame(1, substr_count($output, 'CREATE TABLE'), $output);
        $this->assertSame(1, substr_count($output, '"c"'), $output);
    }

    #[TestWith(['@'])]
    #[TestWith([self::LONG])]
    #[TestWith([self::CUT])]
    #[TestWith([self::LONG . ',' . self::CUT])]
    #[TestWith(['issue_774*'])]
    #[TestWith([self::CUT . '_o*'])]
    public function testGenerateAndRunKeepTheTable(string $tables): void
    {
        $dir = $this->tableOfTheLongName(self::LONG);

        $this->act('generate', $dir, ['tableName' => $tables]);
        $this->act('run', $dir);

        $this->assertSame([self::CUT . '.php'], $this->files($dir, '1.0.1'));
        $this->assertNumRecords(2, self::CUT);
    }

    /**
     * The character at the bytes 63 and 64 goes out as a whole
     */
    public function testGenerateAndRunKeepTheTableOfANameWithALetterOfTwoBytes(): void
    {
        $dir = $this->tableOfTheLongName('issue_774_customer_customer_customer_customer_customer_custome' . 'é_orders');

        $this->act('generate', $dir);
        $this->act('run', $dir);

        $this->assertSame(
            ['issue_774_customer_customer_customer_customer_customer_custome.php'],
            $this->files($dir, '1.0.1')
        );
        $this->assertNumRecords(2, 'issue_774_customer_customer_customer_customer_customer_custome');
    }

    public function testGenerateWithForceReplacesTheFileOfTheLongName(): void
    {
        $dir = $this->tableOfTheLongName(self::LONG);

        $this->act('generate', $dir, ['exportData' => 'always', 'force' => true, 'version' => '1.0.0']);

        $this->assertSame([self::CUT . '.dat', self::CUT . '.php'], $this->files($dir, '1.0.0'));
    }

    /**
     * The log table also has the cut name
     */
    public function testGenerateWritesNoFileForTheLogTable(): void
    {
        $dir = $this->getOutputDir('issue-774');
        $this->getPhalconDb()->execute('CREATE TABLE issue_774_other (id INTEGER)');
        $this->writeMigrationFile($dir, '1.0.0', 'issue_774_other', ['id'], false);
        $this->act('run', $dir, ['log-table' => self::LONG]);

        $this->act('generate', $dir, ['log-table' => self::LONG]);

        $this->assertSame(['issue_774_other.php'], $this->files($dir, '1.0.1'));
    }

    public function testGenerateWritesTheDropFileOfADroppedTable(): void
    {
        $dir = $this->tableOfTheLongName(self::LONG);
        $this->getPhalconDb()->execute('DROP TABLE ' . self::CUT);
        $this->getPhalconDb()->execute('CREATE TABLE issue_774_other (id INTEGER)');

        $this->act('generate', $dir);

        $this->assertSame([self::LONG . '.php', 'issue_774_other.php'], $this->files($dir, '1.0.1'));
    }

    /**
     * The version before has the definition of the table under its long name
     */
    public function testRollbackOfTheGeneratedFileKeepsTheTable(): void
    {
        $dir = $this->tableOfTheLongName(self::LONG);
        $this->getPhalconDb()->execute('ALTER TABLE ' . self::CUT . ' ADD COLUMN more INTEGER');
        $this->act('generate', $dir, ['tableName' => self::CUT]);
        $this->act('run', $dir);

        $this->act('run', $dir, ['version' => '1.0.0']);

        $this->assertSame(['id'], array_keys($this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::CUT)));
        $this->assertNumRecords(2, self::CUT);
    }

    /**
     * Runs the action, and gives its output
     */
    private function act(string $action, string $dir, array $options = []): string
    {
        ob_start();
        try {
            Migrations::$action($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
            ] + ($action === 'generate' ? ['tableName' => '@'] : []));
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * @return list<string>
     */
    private function files(string $dir, string $version): array
    {
        return array_values(array_diff((array) scandir($dir . '/' . $version), ['.', '..']));
    }

    /**
     * The folder of the migrations with the file of the table, which has two rows
     */
    private function tableOfTheLongName(string $name): string
    {
        $dir = $this->getOutputDir('issue-774');
        $this->writeMigrationFile($dir, '1.0.0', $name, ['id'], false);
        $this->act('run', $dir);
        $this->getPhalconDb()->execute('INSERT INTO "' . $name . '" VALUES (1), (2)');

        return $dir;
    }
}
