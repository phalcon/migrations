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

use Phalcon\Migrations\Exception\DatabaseTableNotVisible;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\TestWith;

use function array_merge;
use function is_file;
use function ob_end_clean;
use function ob_start;
use function scandir;

/**
 * The database does not show a table on which the user has no right: generate wrote a drop file for it, and a run
 * of the file dropped the table with its rows
 *
 * @see https://github.com/phalcon/migrations/issues/767
 */
trait Issue767Trait
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->dropUser();
        $this->getPhalconDb()->execute('CREATE TABLE issue_767_a (id INTEGER NOT NULL PRIMARY KEY)');
        $this->getPhalconDb()->execute('CREATE TABLE issue_767_b (id INTEGER NOT NULL PRIMARY KEY)');
        $this->createUser();
    }

    protected function tearDown(): void
    {
        // Close the connection of the user before the drop of the user
        Migration::setup(static::getMigrationsConfig());
        $this->dropUser();

        parent::tearDown();
    }

    #[TestWith(['@'])]
    #[TestWith(['issue_767_a,issue_767_b'])]
    #[TestWith(['issue_767_b'])]
    #[TestWith(['issue_767*'])]
    public function testGenerateStopsForATableThatTheUserDoesNotSee(string $tables): void
    {
        $this->grant('issue_767_a');

        $this->assertStops($tables);
    }

    /**
     * @param string ...$sql The statements of the owner after version 1.0.0
     */
    private function assertStops(string $tables, string ...$sql): void
    {
        $dir = $this->filesOfTheOwner();
        foreach ($sql as $statement) {
            $this->getPhalconDb()->execute($statement);
        }

        try {
            $this->generate($dir, '1.0.1', $tables, 'issue_767');
        } catch (DatabaseTableNotVisible $exception) {
            $this->assertStringContainsString("'issue_767_b'", $exception->getMessage());
            // Also no hidden folder
            $this->assertSame(['.', '..', '1.0.0'], scandir($dir));

            return;
        }

        $this->fail('generate did not stop');
    }

    /**
     * @param string|null $sql A statement after the drop of the table
     */
    private function assertWritesTheDropFile(?string $sql = null): void
    {
        $dir = $this->filesOfTheOwner();
        $this->getPhalconDb()->execute('DROP TABLE issue_767_b');
        if ($sql !== null) {
            $this->getPhalconDb()->execute($sql);
        }

        $this->generate($dir, '1.0.1', '@', 'issue_767');

        $this->assertTrue(is_file($dir . '/1.0.1/issue_767_b.php'));
    }

    /**
     * The folder of the migrations, with the two tables in version 1.0.0
     */
    private function filesOfTheOwner(): string
    {
        $dir = $this->getOutputDir('issue-767');
        $this->generate($dir, '1.0.0', 'issue_767_a,issue_767_b');

        return $dir;
    }

    private function generate(string $dir, string $version, string $tables, ?string $user = null): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => Config::fromArray(['database' => array_merge(
                    static::getMigrationsConfig()->toArray(),
                    $user === null ? [] : ['username' => $user, 'password' => $user]
                )]),
                'migrationsDir' => $dir,
                'tableName'     => $tables,
                'version'       => $version,
            ]);
        } finally {
            ob_end_clean();
        }
    }
}
