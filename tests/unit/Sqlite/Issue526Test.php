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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function array_values;
use function ob_get_clean;
use function ob_start;

/**
 * A text default that is the name of the time function: the read keeps the text in quotes with
 * the expression flag. With no flag, the default is the function.
 *
 * @see https://github.com/phalcon/migrations/issues/526
 */
final class Issue526Test extends AbstractSqliteTestCase
{
    private const TABLE = 'issue_526';

    protected function setUp(): void
    {
        parent::setUp();

        $this->getPhalconDb()->execute(
            <<<'SQL'
            CREATE TABLE issue_526 (
                id   INTEGER PRIMARY KEY,
                txt  TEXT DEFAULT 'CURRENT_TIMESTAMP',
                low  TEXT DEFAULT 'current_timestamp',
                fn   TEXT DEFAULT 'now()',
                prec TEXT DEFAULT 'CURRENT_TIMESTAMP(3)',
                dq   TEXT DEFAULT "CURRENT_TIMESTAMP",
                bq   TEXT DEFAULT `now()`,
                br   TEXT DEFAULT [CURRENT_TIMESTAMP],
                dtt  DATETIME DEFAULT 'now()',
                func TEXT DEFAULT CURRENT_TIMESTAMP,
                dt   DATETIME DEFAULT CURRENT_TIMESTAMP
            )
            SQL
        );
    }

    public function testCreateTableSqlKeepsTheText(): void
    {
        $columns = $this->getPhalconDb()->listColumns('', self::TABLE);

        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_526_copy',
            '',
            ['columns' => array_values($columns)]
        )['tables'][0];

        $this->assertStringContainsString('"txt" TEXT DEFAULT (\'CURRENT_TIMESTAMP\')', $sql);
        $this->assertStringContainsString('"func" TEXT DEFAULT CURRENT_TIMESTAMP', $sql);
    }

    public function testListColumnsKeepsTheText(): void
    {
        $columns = $this->getPhalconDb()->listColumns('', self::TABLE);

        $expected = [
            'txt'  => ["'CURRENT_TIMESTAMP'", true],
            'low'  => ["'current_timestamp'", true],
            'fn'   => ["'now()'", true],
            'prec' => ["'CURRENT_TIMESTAMP(3)'", true],
            'dq'   => ["'CURRENT_TIMESTAMP'", true],
            'bq'   => ["'now()'", true],
            'br'   => ["'CURRENT_TIMESTAMP'", true],
            'dtt'  => ["'now()'", true],
            'func' => ['CURRENT_TIMESTAMP', false],
            'dt'   => ['CURRENT_TIMESTAMP', false],
        ];
        foreach ($expected as $name => [$default, $isExpression]) {
            $this->assertSame($default, $columns[$name]->getDefault(), $name);
            $this->assertSame($isExpression, $columns[$name]->isDefaultExpression(), $name);
        }
    }

    public function testRunCreatesTableWithTheSameDefaults(): void
    {
        $expected = $this->rowOfDefaults();
        $this->generate();

        $this->getPhalconDb()->execute('DROP TABLE ' . self::TABLE);
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => [$this->getOutputPath('sqlite-test/issue-526')],
                'migrationsInDb' => true,
            ]);
        } finally {
            ob_get_clean();
        }

        $this->assertSame($expected, $this->rowOfDefaults());
    }

    private function generate(): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => [$this->getOutputPath('sqlite-test/issue-526')],
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * The values that the defaults give to a new row. A time gives a check of its form.
     */
    private function rowOfDefaults(): array
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        return $db->fetchOne(
            "SELECT quote(txt) AS txt,
                    quote(low) AS low,
                    quote(fn)  AS fn,
                    quote(prec) AS prec,
                    quote(dq)  AS dq,
                    quote(bq)  AS bq,
                    quote(br)  AS br,
                    quote(dtt) AS dtt,
                    func LIKE '____-__-__ __:__:__' AS func,
                    dt LIKE '____-__-__ __:__:__' AS dt
             FROM " . self::TABLE
        );
    }
}
