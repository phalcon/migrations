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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Tests\AbstractTestCase;

/**
 * @see https://github.com/phalcon/migrations/issues/391
 * @see https://github.com/phalcon/migrations/issues/410
 */
final class IndexTest extends AbstractTestCase
{
    public function testHasExpressionForAnExpressionPart(): void
    {
        $this->assertTrue((new Index('ix_lower', [new IndexExpression('lower(email)')]))->hasExpression());
        $this->assertTrue((new Index('ix_mixed', ['id', new IndexExpression('lower(email)')]))->hasExpression());
    }

    public function testHasNoExpressionForColumnNames(): void
    {
        $this->assertFalse((new Index('ix_id', ['id']))->hasExpression());
        $this->assertFalse((new Index('ix_none', []))->hasExpression());
    }

    public function testHasSamePartsComparesTheTexts(): void
    {
        $index = new Index('ix', ['id', new IndexExpression('lower(email)')]);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['id', new IndexExpression('lower(email)')])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['id', new IndexExpression('upper(email)')])));
        $this->assertFalse($index->hasSameParts(new Index('ix', [new IndexExpression('lower(email)'), 'id'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['id'])));
        $this->assertFalse((new Index('ix', ['email']))->hasSameParts(new Index('ix', [new IndexExpression('email')])));
    }

    /**
     * A column is never the same part as an expression, also when the
     * name and the text have the words "column" or "expression" (#410)
     *
     * @see https://github.com/phalcon/migrations/issues/410
     */
    public function testHasSamePartsTellsAColumnFromAnyExpression(): void
    {
        $pairs = [
            ['a', 'column a'],
            ['expression a', 'a'],
            ['a expression ', 'column a '],
            ['expression a ', 'a column '],
        ];
        foreach ($pairs as [$column, $text]) {
            $this->assertFalse(
                (new Index('ix', [$column]))->hasSameParts(new Index('ix', [new IndexExpression($text)])),
                $column . ' / ' . $text
            );
        }
    }

    /**
     * The type or the name of a primary key, with the exact case
     */
    public function testIsPrimary(): void
    {
        $this->assertTrue((new Index('pk', ['id'], Index::TYPE_PRIMARY))->isPrimary());
        $this->assertTrue((new Index('pk', ['id'], Index::TYPE_PRIMARY_ALT))->isPrimary());
        $this->assertTrue((new Index('PRIMARY', ['id']))->isPrimary());
        $this->assertTrue((new Index('PRIMARY', ['id'], Index::TYPE_UNIQUE))->isPrimary());

        $this->assertFalse((new Index('ix', ['id']))->isPrimary());
        $this->assertFalse((new Index('ix', ['id'], Index::TYPE_UNIQUE))->isPrimary());
        $this->assertFalse((new Index('primary', ['id']))->isPrimary());
        $this->assertFalse((new Index('pk', ['id'], 'primary key'))->isPrimary());
        $this->assertFalse((new Index('pk', ['id'], 'primary'))->isPrimary());
    }

    /**
     * The type UNIQUE; the case of the letters does not count
     */
    public function testIsUnique(): void
    {
        $this->assertTrue((new Index('ux', ['id'], Index::TYPE_UNIQUE))->isUnique());
        $this->assertTrue((new Index('ux', ['id'], 'unique'))->isUnique());
        $this->assertTrue((new Index('ux', ['id'], 'Unique'))->isUnique());

        $this->assertFalse((new Index('ix', ['id']))->isUnique());
        $this->assertFalse((new Index('pk', ['id'], Index::TYPE_PRIMARY))->isUnique());
        $this->assertFalse((new Index('ux', ['id'], 'UNIQUE KEY'))->isUnique());
        $this->assertFalse((new Index('UNIQUE', ['id'], ''))->isUnique());
    }
}
