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

use Phalcon\Migrations\Exception\MissedVersionSharesTables;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * SQLite ignores the case of a table name: a missed version with issue_745_t.php takes back the table of
 * Issue_745_T.php of a higher logged version
 *
 * @see https://github.com/phalcon/migrations/issues/745
 */
final class Issue745Test extends AbstractSqliteTestCase
{
    use VersionFilesTrait;

    /**
     * SQLite ignores only the case of the letters a to z: these names are two tables
     */
    public function testMissedVersionWithAnotherCaseOfALetterThatIsNotAsciiRuns(): void
    {
        $this->writeTable('1.0.0', 'issue_745_É', ['id']);
        $this->writeTable('1.1.0', 'issue_745_É', ['id', 'x']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->writeTable('1.0.5', 'issue_745_é', ['id']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'x'], $this->columnNames('issue_745_É'));
        $this->assertSame(['id'], $this->columnNames('issue_745_é'));
    }

    #[TestWith([[]], 'run')]
    #[TestWith([['dry' => true]], 'dry run')]
    #[TestWith([['tableName' => 'ISSUE_745_T']], 'the option --table')]
    #[TestWith([['tableName' => 'ISSUE_745*']], 'a prefix')]
    #[TestWith([['migrationsInDb' => false]], 'the file log')]
    #[TestWith([['migrationsInDb' => false, 'dry' => true]], 'the file log and a dry run')]
    public function testMissedVersionWithTheNameInAnotherCaseStops(array $options): void
    {
        $options += ['log-path' => $this->dir . '/log'];
        $this->writeTable('1.0.0', 'Issue_745_T', ['id']);
        $this->writeTable('1.1.0', 'Issue_745_T', ['id', 'x']);
        [, $error] = $this->runVersions(['dry' => false] + $options);
        $this->assertNull($error);
        Migration::getAdapter()->execute('INSERT INTO Issue_745_T (id, x) VALUES (1, 5)');
        $this->writeTable('1.0.5', 'issue_745_t', ['id']);

        [, $error] = $this->runVersions($options);

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertStringContainsString('issue_745_t (1.1.0)', $error->getMessage());
        $this->assertEquals(
            [['id' => 1, 'x' => 5]],
            Migration::getAdapter()->fetchAll('SELECT * FROM Issue_745_T')
        );
    }

    /**
     * The message has each file of the table in the missed version: the user must remove all of them
     */
    public function testMissedVersionWithTwoFilesOfTheTableNamesTheTwo(): void
    {
        $this->writeTable('1.1.0', 'Issue_745_T', ['id', 'x']);
        [, $error] = $this->runVersions();
        $this->assertNull($error);
        $this->writeTable('1.0.5', 'Issue_745_T', ['id']);
        $this->writeTable('1.0.5', 'issue_745_t', ['id']);

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(MissedVersionSharesTables::class, $error);
        $this->assertStringContainsString('Issue_745_T (1.1.0), issue_745_t (1.1.0)', $error->getMessage());
    }
}
