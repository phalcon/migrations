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

use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue438ExportTrait;
use Phalcon\Migrations\Tests\VersionFilesTrait;

use function substr_count;

/**
 * SQLite does not change the foreign keys of a table that exists: a version has no foreign key
 * drops before its tables. It reads the definitions first (#347).
 *
 * @see https://github.com/phalcon/migrations/issues/438
 * @see https://github.com/phalcon/migrations/issues/347
 */
final class Issue438Test extends AbstractSqliteTestCase
{
    use Issue438ExportTrait;
    use VersionFilesTrait;

    /**
     * The first run of morph() reads the definitions: its error stops the version before a table
     * changes, also with no version transaction
     */
    public function testErrorInTheFirstReadOfMorphStopsTheVersionBeforeAChange(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->writeTable('1.0.0', 'issue_438_b_orders', ['id']);
        $this->writeTable('1.1.0', 'issue_438_a_users', ['id', 'code']);
        $this->writeTable('1.1.0', 'issue_438_b_orders', ['id']);
        $this->wrapMorphTable('1.1.0', 'issue_438_b_orders', '', " throw new \\RuntimeException('No morph');");

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        [, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertSame('No morph', $error?->getMessage());
        $this->assertNotContains('code', $this->columnNames('issue_438_a_users'));
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * SQLite reads the definitions before the tables of the version (#347): morph() runs two times
     */
    public function testMorphRunsTwoTimesInARun(): void
    {
        $this->writeTable('1.0.0', 'issue_438_a_users', ['id']);
        $this->wrapMorphTable('1.0.0', 'issue_438_a_users', "echo 'morph of issue_438_a_users;'; ", '');

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(2, substr_count($output, 'morph of issue_438_a_users;'));
    }
}
