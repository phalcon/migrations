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
use Phalcon\Migrations\Tests\Issue318IndexTrait;
use Phalcon\Migrations\Tests\VersionFilesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SQLite with --skip-transaction: a failed version puts back the indexes that it dropped. SQLite
 * does not change the foreign keys of a table that exists.
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
final class Issue318Test extends AbstractSqliteTestCase
{
    use Issue318IndexTrait;
    use VersionFilesTrait;

    /**
     * SQLite does not change the primary key of a table that exists: the version runs, and the
     * table keeps its primary key
     */
    #[DataProvider('modeProvider')]
    public function testVersionWithAnotherPrimaryKeyKeepsThePrimaryKey(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a', 'b']);
        $this->replaceInFile(
            '1.0.0',
            'issue_318_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id', 'a'], 'PRIMARY')"
        );
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a', 'b']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id', 'b'], 'PRIMARY')"
        );

        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        $before = $this->keysOf('issue_318_users');

        $this->assertSame(['index PRIMARY' => 'PRIMARY KEY (id,a)'], $before);

        [, $error] = $this->runVersions($options);

        $this->assertNull($error);
        $this->assertSame($before, $this->keysOf('issue_318_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
    }
}
