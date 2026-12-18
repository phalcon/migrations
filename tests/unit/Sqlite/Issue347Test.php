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

use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue347Trait;

use function array_diff;
use function array_values;
use function file_get_contents;
use function glob;
use function strlen;
use function substr;

use const GLOB_ONLYDIR;

/**
 * @see https://github.com/phalcon/migrations/issues/347
 */
final class Issue347Test extends AbstractSqliteTestCase
{
    use Issue347Trait;

    /**
     * SQLite compares the names of the tables with the case of the letters not counted: a listed
     * name in another case than the file of the table gets only the drop file, not a file of a
     * table that does not exist
     */
    public function testGenerateWithAListedNameInAnotherCaseWritesOnlyTheDrop(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0', ['tableName' => 'ISSUE_347_B']);

        $this->assertNull($error, $output);
        $this->assertSame([$this->dir . '/1.1.0/issue_347_b.php'], glob($this->dir . '/1.1.0/*'));
        $this->assertDropFile('1.1.0', 'issue_347_b');
    }

    /**
     * The drop file has the namespace of the option, and it runs
     */
    public function testGenerateWithANamespaceWritesADropFileThatRuns(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0', ['namespace' => 'App\Migrations']);

        $this->assertNull($error, $output);
        $this->assertDropFile('1.1.0', 'issue_347_b');
        $this->assertStringContainsString(
            'namespace App\Migrations;',
            (string) file_get_contents($this->dir . '/1.1.0/issue_347_b.php')
        );

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * With data, a dropped table has no data file, and the version runs
     */
    public function testGenerateWithDataWritesNoDataFileForADrop(): void
    {
        $this->runAndDropTables(['issue_347_a', 'issue_347_b'], ['issue_347_b']);

        [$output, $error] = $this->generateVersion('1.1.0', ['exportData' => 'always']);

        $this->assertNull($error, $output);
        $this->assertDropFile('1.1.0', 'issue_347_b');
        $this->assertFileDoesNotExist($this->dir . '/1.1.0/issue_347_b.dat');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error, $output);
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }

    /**
     * The version of a timestamped generate comes from the clock: the new folder is the only other
     * folder
     */
    public function testTimestampedGenerateWritesTheDropAndThenNoChange(): void
    {
        $this->writeTable('1795874588275610', 'issue_347_a', ['id']);
        $this->writeTable('1795874588275610', 'issue_347_b', ['id']);
        $this->runVersions(['tsBased' => true]);
        Migration::getAdapter()->dropTable('issue_347_b');

        [$output, $error] = $this->generateVersion('', ['tsBased' => true]);

        $this->assertNull($error, $output);
        $folders = array_values(array_diff(
            (array) glob($this->dir . '/*', GLOB_ONLYDIR),
            [$this->dir . '/1795874588275610']
        ));
        $this->assertCount(1, $folders);
        $version = substr((string) $folders[0], strlen($this->dir) + 1);
        $this->assertDropFile($version, 'issue_347_b');

        [$output, $error] = $this->runVersions(['tsBased' => true]);

        $this->assertNull($error, $output);
        $this->assertSame(['1795874588275610', $version], $this->logged());

        [$output, $error] = $this->generateVersion('', ['tsBased' => true]);

        $this->assertNull($error, $output);
        $this->assertStringContainsString('Nothing to generate: no table changed since the last version', $output);
    }
}
