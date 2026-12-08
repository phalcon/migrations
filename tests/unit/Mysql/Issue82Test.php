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

namespace Phalcon\Migrations\Tests\Unit\Mysql;

use Phalcon\Cop\Parser;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration as ModelMigration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Console\Commands\MigrationFake;

use function array_map;
use function array_merge;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sort;
use function unlink;
use function var_export;

/**
 * A boolean CLI option with "=false" turns off a "true" of the config file.
 * Each test uses its own tables, because the class name comes from the table
 * name.
 *
 * @see https://github.com/phalcon/migrations/issues/82
 */
final class Issue82Test extends AbstractMysqlTestCase
{
    protected function tearDown(): void
    {
        ModelMigration::setSkipAutoIncrement(false);
        ModelMigration::setTruncate(false);

        parent::tearDown();
    }

    public function testGenerateNoAutoIncrementOfCliWinsOverConfig(): void
    {
        $table = 'issue_82_auto';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE `' . $table . '` (`id` INT NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`))');
        $db->execute('INSERT INTO `' . $table . '` (`id`) VALUES (1), (2), (3)');
        $dir = $this->getOutputDir($table);

        $this->command($dir, ['no-auto-increment' => true], [
            'generate',
            '--table=' . $table,
            '--version=1.0.0',
            '--no-auto-increment=false',
        ]);

        // The option writes an empty value; with no option, the file has the value
        $this->assertMatchesRegularExpression(
            "/'AUTO_INCREMENT' => '[0-9]+'/",
            (string) file_get_contents($dir . '/m/1.0.0/' . $table . '.php')
        );
    }

    public function testGenerateSkipRefSchemaOfCliWinsOverConfig(): void
    {
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `issue_82_ref_parent` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `issue_82_ref_child` (`id` INT NOT NULL, `parent_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_issue_82_ref` FOREIGN KEY (`parent_id`) REFERENCES `issue_82_ref_parent` (`id`))'
        );
        $dir = $this->getOutputDir('issue_82_ref');

        $this->command($dir, ['skip-ref-schema' => true], [
            'generate',
            '--table=issue_82_ref_child',
            '--version=1.0.0',
            '--skip-ref-schema=false',
        ]);

        $this->assertStringContainsString(
            "'referencedSchema' => '" . $_ENV['MYSQL_TEST_DB_DATABASE'] . "'",
            (string) file_get_contents($dir . '/m/1.0.0/issue_82_ref_child.php')
        );
    }

    public function testRunSkipForeignChecksOfCliWinsOverConfig(): void
    {
        // The table "a" refers to the table "z", and the version has no file of "z"
        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE `issue_82_fk_z` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute(
            'CREATE TABLE `issue_82_fk_a` (`id` INT NOT NULL, `z_id` INT NOT NULL, PRIMARY KEY (`id`),'
            . ' CONSTRAINT `fk_issue_82_fk` FOREIGN KEY (`z_id`) REFERENCES `issue_82_fk_z` (`id`))'
        );
        $dir = $this->getOutputDir('issue_82_fk');
        $this->generate($dir, 'issue_82_fk_a,issue_82_fk_z', null);
        unlink($dir . '/m/1.0.0/issue_82_fk_z.php');
        $db->execute('DROP TABLE `issue_82_fk_a`');
        $db->execute('DROP TABLE `issue_82_fk_z`');

        // With the foreign key checks, the referenced table must exist
        $this->expectExceptionMessage('1824 Failed to open the referenced table');

        $this->command($dir, ['skip-foreign-checks' => true], ['run', '--skip-foreign-checks=false']);
    }

    public function testRunTruncateOfCliWinsOverConfig(): void
    {
        $table = 'issue_82_truncate';
        $db    = $this->getPhalconDb();
        $db->execute('CREATE TABLE `' . $table . '` (`id` INT NOT NULL, PRIMARY KEY (`id`))');
        $db->execute('INSERT INTO `' . $table . '` (`id`) VALUES (1), (2)');
        $dir = $this->getOutputDir($table);
        $this->generate($dir, $table, 'always');
        $db->execute('DELETE FROM `' . $table . '`');
        $db->execute('INSERT INTO `' . $table . '` (`id`) VALUES (3)');

        $this->command($dir, ['truncate' => true], ['run', '--truncate=false']);

        // No truncate: the rows of the file are added to the row 3
        $ids = array_map('strval', $this->grabColumnFromDatabase($table, 'id'));
        sort($ids);
        $this->assertSame(['1', '2', '3'], $ids);
    }

    /**
     * Writes config.php for the test database with the application block,
     * and runs the migration command in the folder.
     */
    private function command(string $dir, array $application, array $argv): void
    {
        if (!is_dir($dir . '/m')) {
            mkdir($dir . '/m');
        }

        file_put_contents(
            $dir . '/config.php',
            '<?php return ' . var_export([
                // The file log (#59)
                'application' => $application + ['log-in-db' => false],
                'database'    => [
                    'adapter'  => 'mysql',
                    'dbname'   => $_ENV['MYSQL_TEST_DB_DATABASE'],
                    'host'     => $_ENV['MYSQL_TEST_DB_HOST'],
                    'password' => $_ENV['MYSQL_TEST_DB_PASSWORD'],
                    'port'     => $_ENV['MYSQL_TEST_DB_PORT'],
                    'username' => $_ENV['MYSQL_TEST_DB_USER'],
                ],
            ], true) . ';'
        );

        $parser = new Parser();
        $parser->parse(
            array_merge(['script'], $argv, ['--directory=' . $dir, '--config=config.php', '--migrations=m'])
        );

        ob_start();
        try {
            (new MigrationFake($parser))->run();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * Generates the version 1.0.0 of the tables in the "m" folder
     */
    private function generate(string $dir, string $tables, ?string $exportData): void
    {
        mkdir($dir . '/m');

        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'exportData'    => $exportData,
                'migrationsDir' => [$dir . '/m'],
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
