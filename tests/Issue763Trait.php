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

use Phalcon\Migrations\Exception\DatabaseColumnsNotVisible;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\TestWith;

use function array_merge;
use function file_get_contents;
use function ob_end_clean;
use function ob_start;
use function scandir;
use function substr_count;

/**
 * The database shows only the columns on which the user has a right: generate wrote a file with only these
 * columns, and a run of the file dropped the other columns with their data
 *
 * @see https://github.com/phalcon/migrations/issues/763
 */
trait Issue763Trait
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->dropUser();
        $this->getPhalconDb()->execute(
            'CREATE TABLE issue_763 (id INTEGER NOT NULL PRIMARY KEY, name VARCHAR(10), note VARCHAR(10))'
        );
        $this->createUser();
    }

    protected function tearDown(): void
    {
        // Close the connection of the user before the drop of the user
        Migration::setup(static::getMigrationsConfig());
        $this->dropUser();

        parent::tearDown();
    }

    #[TestWith(['SELECT (id)', 'issue_763'])]
    #[TestWith(['SELECT (id, name)', 'issue_763'])]
    #[TestWith(['UPDATE (note)', 'issue_763'])]
    #[TestWith(['SELECT (id), DELETE', 'issue_763'])]
    #[TestWith(['SELECT (id, name), DELETE', 'issue_763'])]
    #[TestWith(['SELECT (id)', '@'])]
    public function testGenerateStopsForARightOnSomeColumns(string $right, string $tables): void
    {
        $this->grant($right);

        $this->assertStops($tables);
    }

    #[TestWith(['SELECT'])]
    #[TestWith(['INSERT'])]
    #[TestWith(['SELECT (id, name, note), DELETE'])]
    public function testGenerateWritesAllTheColumnsForARightOnTheTable(string $right): void
    {
        $this->grant($right);

        $this->assertSame(3, $this->generatedColumns());
    }

    private function assertStops(string $tables): void
    {
        $dir = $this->getOutputDir('issue-763');
        try {
            $this->generate($dir, $tables);
        } catch (DatabaseColumnsNotVisible $exception) {
            $this->assertStringContainsString("'issue_763'", $exception->getMessage());
            // Also no hidden folder
            $this->assertSame(['.', '..'], scandir($dir));

            return;
        }

        $this->fail('generate did not stop');
    }

    private function generate(string $dir, string $tables): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => Config::fromArray(['database' => array_merge(
                    static::getMigrationsConfig()->toArray(),
                    ['username' => 'issue_763', 'password' => 'issue_763']
                )]),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    private function generatedColumns(): int
    {
        $dir = $this->getOutputDir('issue-763');
        $this->generate($dir, 'issue_763');

        return substr_count((string) file_get_contents($dir . '/1.0.0/issue_763.php'), 'new Column(');
    }
}
