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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;

use function ob_get_clean;
use function ob_start;

/**
 * An expression default: dflt_value is the text of the expression with no
 * parentheses, so a default that is not one literal is an expression
 *
 * @see https://github.com/phalcon/migrations/issues/511
 */
final class Issue511Test extends AbstractSqliteTestCase
{
    private const TABLE = 'issue_511';

    protected function setUp(): void
    {
        parent::setUp();

        $this->getPhalconDb()->execute(
            <<<'SQL'
            CREATE TABLE issue_511 (
                id    INTEGER PRIMARY KEY,
                num   INTEGER DEFAULT (abs(random()) % 10),
                cat   TEXT DEFAULT ('a' || 'b'),
                day   TEXT DEFAULT CURRENT_DATE,
                yes   INTEGER DEFAULT TRUE,
                hex   INTEGER DEFAULT 0x1F,
                txt   TEXT DEFAULT 'it''s',
                name  TEXT DEFAULT abc,
                neg   INTEGER DEFAULT -5,
                stamp TEXT DEFAULT CURRENT_TIMESTAMP,
                dq    TEXT DEFAULT "a""b",
                bq    TEXT DEFAULT `abc`,
                br    TEXT DEFAULT [abc],
                utf   TEXT DEFAULT café,
                dol   TEXT DEFAULT a$b,
                cmt   INTEGER DEFAULT (1 + 2 -- end
                )
            )
            SQL
        );
    }

    /**
     * A line comment at the end of an expression must not hide the parenthesis
     */
    public function testCreateTableSqlHasTheExpressionInParentheses(): void
    {
        $columns = [
            new Column('num', ['type' => Column::TYPE_INTEGER, 'default' => 'abs(1)', 'defaultExpression' => true]),
            new Column('cmt', ['type' => Column::TYPE_INTEGER, 'default' => '1 -- one', 'defaultExpression' => true]),
        ];

        $sql = $this->getPhalconDb()->getCreateTableSql('issue_511_sql', '', ['columns' => $columns]);

        $this->assertStringContainsString('"num" INTEGER NOT NULL DEFAULT (abs(1)),', $sql['tables'][0]);
        $this->assertStringContainsString("\"cmt\" INTEGER NOT NULL DEFAULT (1 -- one\n)", $sql['tables'][0]);
    }

    public function testListColumnsKeepsATextWithANewLine(): void
    {
        $this->getPhalconDb()->execute("CREATE TABLE issue_511_nl (id INTEGER, nl TEXT DEFAULT 'a\nb')");

        $column = $this->getPhalconDb()->listColumns('', 'issue_511_nl')['nl'];

        $this->assertSame("a\nb", $column->getDefault());
        $this->assertFalse($column->isDefaultExpression());
    }

    public function testListColumnsKeepsTheExpressionDefaults(): void
    {
        $columns = $this->getPhalconDb()->listColumns('', self::TABLE);

        $expected = [
            'num'   => ['abs(random()) % 10', true],
            'cat'   => ["'a' || 'b'", true],
            'day'   => ['CURRENT_DATE', true],
            'yes'   => ['TRUE', true],
            'hex'   => ['0x1F', true],
            'txt'   => ["it's", false],
            'name'  => ['abc', false],
            'neg'   => ['-5', false],
            'stamp' => ['CURRENT_TIMESTAMP', false],
            'dq'    => ['a"b', false],
            'bq'    => ['abc', false],
            'br'    => ['abc', false],
            'utf'   => ['café', false],
            'dol'   => ['a$b', false],
            'cmt'   => ['1 + 2 -- end', true],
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
                'migrationsDir'  => [$this->getOutputPath('sqlite-test/issue-511')],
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
                'migrationsDir' => [$this->getOutputPath('sqlite-test/issue-511')],
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_get_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * The values that the defaults give to a new row. A value that changes
     * (random, date, time) gives a check of its form.
     */
    private function rowOfDefaults(): array
    {
        $db = $this->getPhalconDb();
        $db->execute('INSERT INTO ' . self::TABLE . ' (id) VALUES (1)');

        return $db->fetchOne(
            "SELECT typeof(num) = 'integer' AND num BETWEEN 0 AND 9 AS num,
                    quote(cat)  AS cat,
                    day = date('now') AS day,
                    quote(yes)  AS yes,
                    quote(hex)  AS hex,
                    quote(txt)  AS txt,
                    quote(name) AS name,
                    quote(neg)  AS neg,
                    stamp LIKE '____-__-__ __:__:__' AS stamp,
                    quote(dq)   AS dq,
                    quote(bq)   AS bq,
                    quote(br)   AS br,
                    quote(utf)  AS utf,
                    quote(dol)  AS dol,
                    quote(cmt)  AS cmt
             FROM " . self::TABLE
        );
    }
}
