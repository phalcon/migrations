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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_column;
use function ob_end_clean;
use function ob_start;

/**
 * The load of a data file sent the number of a BIT column as a text: the server took the codes of the
 * characters, 48 for 0, or stopped with the error 1406
 *
 * @see https://github.com/phalcon/migrations/issues/765
 */
final class Issue765Test extends AbstractMysqlTestCase
{
    /**
     * @param list<string|null> $values
     */
    #[TestWith(['BIT(1)', ['0', '1', null]])]
    #[TestWith(['BIT(8) NOT NULL', ['0', '7']])]
    #[TestWith(['BIT(8)', ['0', '7', '48', '255', null]])]
    #[TestWith(['BIT(16)', ['5', '12', '65535']])]
    #[TestWith(['BIT(64)', ['0', '9223372036854775807', '18446744073709551615']])]
    public function testRunLoadsTheValuesOfTheTable(string $type, array $values): void
    {
        $db = $this->getPhalconDb();
        $db->execute("CREATE TABLE issue_765 (id INTEGER NOT NULL PRIMARY KEY, v {$type})");
        foreach ($values as $id => $value) {
            $db->execute("INSERT INTO issue_765 VALUES ({$id}, " . ($value ?? 'NULL') . ')');
        }

        $options = [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->getOutputDir('issue-765'),
            'tableName'      => 'issue_765',
        ];
        ob_start();
        try {
            Migrations::generate($options + ['exportData' => 'always', 'version' => '1.0.0']);
            $db->execute('DROP TABLE issue_765');
            Migrations::run($options + ['migrationsInDb' => true]);
        } finally {
            ob_end_clean();
        }

        $rows = $db->fetchAll('SELECT CAST(CAST(v AS UNSIGNED) AS CHAR) AS v FROM issue_765 ORDER BY id');
        $this->assertSame($values, array_column($rows, 'v'));
    }
}
