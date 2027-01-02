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
use Phalcon\Migrations\Exception\IndexCollationNotValid;
use Phalcon\Migrations\Exception\IndexPrefixNotValid;
use Phalcon\Migrations\Exception\IndexWhereNotValid;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * @see https://github.com/phalcon/migrations/issues/391
 * @see https://github.com/phalcon/migrations/issues/410
 * @see https://github.com/phalcon/migrations/issues/624
 * @see https://github.com/phalcon/migrations/issues/747
 * @see https://github.com/phalcon/migrations/issues/786
 */
final class IndexTest extends AbstractTestCase
{
    /**
     * PHP makes the key '7' an int: the check still finds the column
     */
    public function testCollationOfANameOfDigits(): void
    {
        $this->assertSame([7 => '"C"'], (new Index('ix', ['7'], collations: ['7' => '"C"']))->getCollations());
    }

    /**
     * A collation for a name that is not a column of the index, no text, or a primary key: the file has an error
     */
    public function testCollationStops(): void
    {
        $cases = [
            'x'        => [['v'], '', ['x' => '"C"']],
            'lower(v)' => [[new IndexExpression('lower(v)')], '', ['lower(v)' => '"C"']],
            'v'        => [['v'], '', ['v' => ' ']],
            'n'        => [['n'], '', ['n' => 1]],
            'id'       => [['id'], Index::TYPE_PRIMARY, ['id' => '"C"']],
        ];
        foreach ($cases as $column => [$parts, $type, $collations]) {
            try {
                new Index('ix', $parts, $type, collations: $collations);
                $this->fail('no stop for ' . $column);
            } catch (IndexCollationNotValid $exception) {
                $this->assertStringStartsWith(
                    "The index 'ix' has a collation for '{$column}' that is not valid.",
                    $exception->getMessage()
                );
            }
        }
    }

    public function testGetInclude(): void
    {
        $this->assertSame(['w', 'x'], (new Index('ix', ['v'], include: ['w', 'x']))->getInclude());
        $this->assertSame(['v'], (new Index('ix', ['v'], include: ['w', 'x']))->getColumns());
        $this->assertSame([], (new Index('ix', ['v']))->getInclude());
    }

    public function testGetPrefixLengths(): void
    {
        $this->assertSame(['v' => 4], (new Index('ix', ['v', 'w'], '', ['v' => 4]))->getPrefixLengths());
        $this->assertSame(['v' => 1], (new Index('ix', ['v'], '', ['v' => 1]))->getPrefixLengths());
        $this->assertSame([], (new Index('ix', ['v']))->getPrefixLengths());
    }

    public function testGetWhere(): void
    {
        $this->assertSame('state = 1', (new Index('ix', ['v'], where: 'state = 1'))->getWhere());
        $this->assertSame('', (new Index('ix', ['v']))->getWhere());
    }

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

    public function testHasSamePartsComparesTheCollations(): void
    {
        $index = new Index('ix', ['v', 'w'], collations: ['v' => '"C"', 'w' => 'ci']);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['v', 'w'], collations: ['w' => ' ci ', 'v' => '"C"'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v', 'w'], collations: ['v' => '"C"', 'w' => 'cs'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v', 'w'], collations: ['v' => '"C"'])));
        $this->assertFalse((new Index('ix', ['v', 'w']))->hasSameParts($index));
    }

    public function testHasSamePartsComparesTheCondition(): void
    {
        $index = new Index('ix', ['v'], where: 'state = 1');

        $this->assertTrue($index->hasSameParts(new Index('ix', ['v'], where: 'state = 1')));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v'], where: 'state = 2')));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v'])));
        $this->assertFalse((new Index('ix', ['v']))->hasSameParts($index));
    }

    public function testHasSamePartsComparesTheIncludedColumns(): void
    {
        $index = new Index('ix', ['v'], include: ['w']);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['v'], include: ['w'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v'], include: ['x'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v', 'w'])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v'])));
        $this->assertFalse((new Index('ix', ['v']))->hasSameParts($index));
    }

    public function testHasSamePartsComparesTheNulls(): void
    {
        $index = new Index('ix', ['v'], 'UNIQUE', nullsNotDistinct: true);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['v'], 'UNIQUE', nullsNotDistinct: true)));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v'], 'UNIQUE')));
        $this->assertFalse((new Index('ix', ['v'], 'UNIQUE'))->hasSameParts($index));
    }

    public function testHasSamePartsComparesThePrefixLengths(): void
    {
        $index = new Index('ix', ['v', 'w'], '', ['v' => 4]);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['v', 'w'], '', ['v' => 4])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v', 'w'], '', ['v' => 6])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['v', 'w'])));
        $this->assertFalse((new Index('ix', ['v', 'w']))->hasSameParts($index));
        $this->assertTrue(
            (new Index('ix', ['v', 'w'], '', ['v' => 4, 'w' => 2]))
                ->hasSameParts(new Index('ix', ['v', 'w'], '', ['w' => 2, 'v' => 4]))
        );
        $this->assertFalse(
            (new Index('ix', ['v', 'w'], '', ['v' => 4, 'w' => 2]))
                ->hasSameParts(new Index('ix', ['v', 'w'], '', ['w' => 3, 'v' => 4]))
        );
        // The names 10 and 1e1 are the same number: the sort compares them as texts
        $this->assertTrue(
            (new Index('ix', ['10', '1e1'], '', ['10' => 1, '1e1' => 2]))
                ->hasSameParts(new Index('ix', ['10', '1e1'], '', ['1e1' => 2, '10' => 1]))
        );

        // A column with the name v(4) is not the column v with the prefix length 4
        $this->assertFalse((new Index('ix', ['v(4)']))->hasSameParts($index));
        $this->assertFalse((new Index('ix', ['v(4)', 'w']))->hasSameParts($index));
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

    public function testIsNullsNotDistinct(): void
    {
        $this->assertTrue((new Index('ix', ['v'], 'UNIQUE', nullsNotDistinct: true))->isNullsNotDistinct());
        $this->assertFalse((new Index('ix', ['v'], 'UNIQUE'))->isNullsNotDistinct());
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

    /**
     * PHP makes the key '7' an int: the check and the compare still find the column
     */
    public function testPrefixLengthOfANameOfDigits(): void
    {
        $index = new Index('ix', ['7'], '', ['7' => 4]);

        $this->assertTrue($index->hasSameParts(new Index('ix', ['7'], '', ['7' => 4])));
        $this->assertFalse($index->hasSameParts(new Index('ix', ['7'])));
    }

    /**
     * A prefix length for a name that is not a column of the index, a length below 1: the file
     * has an error
     */
    public function testPrefixLengthStops(): void
    {
        $cases = [
            'x'        => [['v'], ['x' => 4]],
            'v'        => [['v'], ['v' => 0]],
            'w'        => [['w'], ['w' => -2]],
            'lower(v)' => [[new IndexExpression('lower(v)')], ['lower(v)' => 4]],
            // A text or a float makes an index that differs at each run; true makes a length of 1
            't'        => [['t'], ['t' => '4']],
            'f'        => [['f'], ['f' => 4.0]],
            'b'        => [['b'], ['b' => true]],
        ];
        foreach ($cases as $column => [$parts, $lengths]) {
            try {
                new Index('ix', $parts, '', $lengths);
                $this->fail('no stop for ' . $column);
            } catch (IndexPrefixNotValid $exception) {
                $this->assertSame(
                    "The index 'ix' has a prefix length for '{$column}' that is not valid. A prefix "
                    . 'length is an integer above 0, for a column of the index.',
                    $exception->getMessage()
                );
            }
        }
    }

    /**
     * The database gives the condition with no spaces at its ends (#747)
     */
    public function testWhereHasNoSpacesAtItsEnds(): void
    {
        $this->assertSame('state = 1', (new Index('ix', ['id'], where: "\n    state = 1\n"))->getWhere());
        $this->assertSame('', (new Index('ix', ['id'], where: ' '))->getWhere());
        $this->assertSame('', (new Index('t_pkey', ['id'], Index::TYPE_PRIMARY, where: ' '))->getWhere());
    }

    /**
     * A primary key is for all the rows (#747)
     */
    #[TestWith(['t_pkey', Index::TYPE_PRIMARY])]
    #[TestWith(['t_pkey', Index::TYPE_PRIMARY_ALT])]
    #[TestWith(['PRIMARY', ''])]
    public function testWhereOfAPrimaryKeyStops(string $name, string $type): void
    {
        $this->expectException(IndexWhereNotValid::class);

        new Index($name, ['id'], $type, where: 'state = 1');
    }
}
