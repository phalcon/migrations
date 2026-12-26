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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Issue747Trait;

/**
 * PostgreSQL gives its own text for the condition
 *
 * @see https://github.com/phalcon/migrations/issues/747
 */
final class Issue747Test extends AbstractPostgresqlTestCase
{
    use Issue747Trait;

    /**
     * The first text of a list on a VARCHAR column is not the text after a round trip
     *
     * @return array<string, array{string}>
     */
    public static function conditionProvider(): array
    {
        return [
            'a number'           => ['state = 1'],
            'a list'             => ["note IN ('a', 'it''s ]::text[]', '', NULL)"],
            'no list'            => ["note NOT IN ('a', 'b') OR state IN (1, 2)"],
            'the word WHERE'     => ["note <> ') WHERE (state = 2' AND state = 1"],
            'characters'         => ["note <> 'it''s 100% \$x \\ \"q\" \u{E9}'"],
            'a line end'         => ["note <> 'a\nb' AND note IS NOT NULL"],
            'the text of a list' => ["note <> 'ARRAY[''''::character varying]::text[]'"],
            'casts in a list'    => ["note IN ('a'::varchar(5), 'b'::text, 'c')"],
            'operators of JSONB' => ["note::jsonb ? 'a?' AND note::jsonb ?| ARRAY['b', ':c']"],
        ];
    }

    /**
     * PDO does not read the operator ? of JSONB as a placeholder, also in a part of the index
     */
    public function testAddIndexWithTheOperatorOfJsonb(): void
    {
        $this->createTable('state = 1');
        $adapter = Migration::getAdapter();
        $schema  = (string) Migration::getSchema();
        $index   = new Index('issue_747_ix', [new IndexExpression("(note::jsonb ? 'a'::text)")], where: 'state = 2');

        $adapter->addIndex('issue_747', $schema, $index);

        $this->assertTrue($index->hasSameParts($adapter->listIndexes($schema, 'issue_747')['issue_747_ix']));
    }

    /**
     * The first text of a list and the text after a round trip are one condition: no message, and the next version
     * changes no index
     */
    public function testRunKeepsTheFirstTextOfAList(): void
    {
        $index = "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: "
            . "\"note::text = ANY (ARRAY['a'::character varying, 'b'::character varying]::text[])\")";
        foreach (['1.0.0', '1.0.1'] as $version) {
            $this->writeIndex($version, $index);
            $this->replaceInFile(
                $version,
                'issue_747',
                "new Column('state'",
                "new Column('note', ['type' => Column::TYPE_VARCHAR, 'size' => 20]), new Column('state'"
            );
        }

        [$output, $error] = $this->runVersions(['verbose' => true]);

        $this->assertNull($error);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('makes the index again', $output);
        $this->assertStringNotContainsString('DROP INDEX', $output);
    }

    /**
     * The database gives another text than the file: the morph says it, and the next version makes the index again
     */
    public function testRunReportsAnotherTextOfTheDatabase(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: '(state=1)')");

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame('state = 1', $this->condition());
        $this->assertStringContainsString(
            "The index issue_747_ux of the table issue_747: the database gives the condition 'state = 1' for "
            . "'(state=1)'. Write the text of the database in the migration file, else each run makes the index again.",
            $output
        );
    }

    /**
     * The condition of the index issue_747_ux as the server gives it, else an empty text. A list on a VARCHAR
     * column has two texts for one condition.
     */
    private function condition(): string
    {
        $text = (string) Migration::getAdapter()->fetchOne(
            'SELECT pg_get_expr(x.indpred, x.indrelid, true) AS value FROM pg_index x'
            . " JOIN pg_class i ON i.oid = x.indexrelid WHERE i.relname = 'issue_747_ux'"
        )['value'];

        return Migration::getDatabase()->dialect->normalExpression($text);
    }
}
