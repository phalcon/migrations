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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Version\ItemCollection;

use function ob_get_clean;
use function ob_start;
use function rename;

/**
 * The tests of a rollback with a version folder that is not in the log (for example a folder from
 * another branch that came in after the run): a rollback takes the files of a table only from the
 * folders of the logged versions
 *
 * @see https://github.com/phalcon/migrations/issues/315
 */
trait Issue315Trait
{
    use VersionFilesTrait;

    /**
     * A direct call of Migration::migrate() after run() in the same process takes all the folders:
     * setup() empties the list of run()
     */
    public function testDirectMigrateAfterARunTakesAllTheFolders(): void
    {
        $this->runItemVersions();

        Migration::setup(static::getMigrationsConfig());
        Migration::setMigrationPath($this->dir);
        Migration::migrate(
            'issue_315_items',
            ItemCollection::createItem('1.0.2'),
            ItemCollection::createItem('1.0.0')
        );

        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
    }

    /**
     * The list of the logged versions of run() stays out of export, also in the same process
     */
    public function testExportAfterARollbackTakesTheFolderThatIsNotInTheLog(): void
    {
        $this->runItemVersions();
        $this->writeTable('1.0.1', 'issue_315_items', ['id', 'b']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        ob_start();
        try {
            Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->dir],
                'version'       => '1.0.1',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertMatchesRegularExpression('/[`"]b[`"]/', $output);
    }

    /**
     * The key of the list is the version, not its folder (#330)
     */
    public function testLoggedVersionInAnotherFolderGivesItsFiles(): void
    {
        $second = $this->getOutputDir('issue-315-second');
        $dirs   = ['migrationsDir' => [$this->dir, $second]];

        try {
            $this->writeTable('1.0.0', 'issue_315_items', ['id']);
            rename($this->dir . '/1.0.0', $second . '/1.0.0');
            $this->writeTable('1.0.2', 'issue_315_items', ['id', 'b', 'c']);

            [, $error] = $this->runVersions($dirs);

            $this->assertNull($error);

            $this->writeTable('1.0.1', 'issue_315_items', ['id', 'b']);

            [, $error] = $this->runVersions(['version' => '1.0.0'] + $dirs);

            $this->assertNull($error);
            $this->assertSame(['id'], $this->columnNames('issue_315_items'));
            $this->assertSame(['1.0.0'], $this->logged());
        } finally {
            // The folder goes also after a failed assertion
            $this->removeDir($second);
        }
    }

    public function testRollbackOverAVersionThatIsNotInTheLogGivesTheFilesOfTheTarget(): void
    {
        $this->runItemVersions();
        $this->writeTable('1.0.1', 'issue_315_items', ['id', 'b']);

        [$output, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertStringContainsString('Version 1.0.2 was successfully rolled back', $output);
        $this->assertStringContainsString('Version 1.0.1 was already rolled back', $output);
    }

    public function testRollbackWithNoFolderBetweenGivesTheFilesOfTheTarget(): void
    {
        $this->runItemVersions();

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The step from 1.0.3 to 1.0.2 is between two logged versions; the newest logged file of
     * issue_315_t at 1.0.2 is the file of 1.0.0
     */
    public function testStepBetweenTwoLoggedVersionsSkipsTheFolderThatIsNotInTheLog(): void
    {
        $this->writeTable('1.0.0', 'issue_315_t', ['id']);
        $this->writeTable('1.0.2', 'issue_315_items', ['id']);
        $this->writeTable('1.0.3', 'issue_315_t', ['id', 'y']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'y'], $this->columnNames('issue_315_t'));

        $this->writeTable('1.0.1', 'issue_315_t', ['id', 'x']);

        [, $error] = $this->runVersions(['version' => '1.0.2']);

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_315_t'));
        $this->assertSame(['1.0.0', '1.0.2'], $this->logged());
    }

    /**
     * The only earlier file of issue_315_notes is in the folder that is not in the log: as for a
     * table with no earlier file, the rollback drops the table that 1.0.2 created (#347)
     */
    public function testTableWithEarlierFilesOnlyInAFolderThatIsNotInTheLogIsDropped(): void
    {
        $this->writeTable('1.0.0', 'issue_315_items', ['id']);
        $this->writeTable('1.0.2', 'issue_315_items', ['id', 'b']);
        $this->writeTable('1.0.2', 'issue_315_notes', ['id', 'n']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        $this->writeTable('1.0.1', 'issue_315_notes', ['id']);

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);
        $this->assertNotContains('issue_315_notes', $this->tables());
        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * The rollback to 1.0.1 (not in the log) gives the files of 1.0.0; the next run applies 1.0.1
     * and 1.0.2
     */
    public function testTargetThatIsNotInTheLogGivesTheFilesOfTheLoggedVersionBelowIt(): void
    {
        $this->runItemVersions();
        $this->writeTable('1.0.1', 'issue_315_items', ['id', 'b']);

        [$output, $error] = $this->runVersions(['version' => '1.0.1']);

        $this->assertNull($error);
        $this->assertSame(['id'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertStringContainsString('Version 1.0.2 was successfully rolled back', $output);
        $this->assertStringNotContainsString('already rolled back', $output);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'b', 'c'], $this->columnNames('issue_315_items'));
        $this->assertSame(['1.0.0', '1.0.1', '1.0.2'], $this->logged());
    }

    /**
     * Runs 1.0.0 (id) and 1.0.2 (id, b, c) of issue_315_items, with the options
     */
    private function runItemVersions(array $options = []): void
    {
        $this->writeTable('1.0.0', 'issue_315_items', ['id']);
        $this->writeTable('1.0.2', 'issue_315_items', ['id', 'b', 'c']);

        [$output, $error] = $this->runVersions($options);

        $this->assertNull($error, $output);
        $this->assertSame(['id', 'b', 'c'], $this->columnNames('issue_315_items'));
    }
}
