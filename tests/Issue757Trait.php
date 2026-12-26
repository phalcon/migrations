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

use Phalcon\Migrations\Exception\DatabaseTableNotFound;
use Phalcon\Migrations\Migrations;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function basename;
use function glob;
use function implode;
use function ob_end_clean;
use function ob_start;
use function scandir;

/**
 * generate with the name of a view wrote a table file, and the next generate wrote a drop file. Now it stops
 * for each name that is not in the list of the tables.
 *
 * @see https://github.com/phalcon/migrations/issues/757
 */
trait Issue757Trait
{
    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getPhalconDb();
        $db->execute('CREATE TABLE issue_757_a (id INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('INSERT INTO issue_757_a VALUES (7)');
        $db->execute('CREATE VIEW issue_757_view AS SELECT id FROM issue_757_a');
    }

    protected function tearDown(): void
    {
        $this->getPhalconDb()->execute('DROP VIEW issue_757_view');

        parent::tearDown();
    }

    /**
     * No file of the table in the list
     *
     * @param array<string, mixed> $options
     */
    #[TestWith(['issue_757_a,issue_757_view', []])]
    #[TestWith(['issue_757_a,issue_757_view', ['exportData' => 'always']])]
    #[TestWith(['issue_757_view,issue_757_a', []])]
    public function testGenerateOfATableAndAViewWritesNoFile(string $tables, array $options): void
    {
        $this->assertStops($tables, 'issue_757_view', $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    #[TestWith([[]])]
    #[TestWith([['exportData' => 'always']])]
    #[TestWith([['exportData' => 'oncreate']])]
    #[TestWith([['dry' => true]])]
    public function testGenerateOfAViewStops(array $options): void
    {
        $this->assertStops('issue_757_view', 'issue_757_view', $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertStops(string $tables, string $name, array $options = []): void
    {
        $dir = $this->getOutputDir('issue-757');
        try {
            $this->generate($dir, $tables, $options);
        } catch (DatabaseTableNotFound $e) {
            $this->assertStringContainsString("'{$name}'", $e->getMessage());
            // Also no hidden folder
            $this->assertSame(['.', '..'], scandir($dir));

            return;
        }

        $this->fail('generate did not stop: ' . $this->fileNames($dir));
    }

    private function fileNames(string $dir): string
    {
        return implode(' ', array_map(basename(...), glob($dir . '/1.0.0/*') ?: []));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function generate(string $dir, string $tables, array $options = []): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
