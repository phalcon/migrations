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

use Phalcon\Migrations\Exception\FailedToDropColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\Issue747Trait;

use function explode;
use function str_repeat;
use function trim;

/**
 * SQLite keeps the text of the condition as the CREATE INDEX has it
 *
 * @see https://github.com/phalcon/migrations/issues/747
 */
final class Issue747Test extends AbstractSqliteTestCase
{
    use Issue747Trait;

    /**
     * @return array<string, array{string}>
     */
    public static function conditionProvider(): array
    {
        return [
            'a number'       => ['state = 1'],
            'parentheses'    => ['(state = 1)'],
            'a list'         => ["note IN ('a', 'b')"],
            'the word WHERE' => ["note <> ') WHERE (state = 2' AND \"state\" = 1"],
            'characters'     => ["note <> 'it''s 100% \$x \\ \"q\" \u{E9}'"],
            'a line end'     => ["state = 1\n  AND note IS NOT NULL"],
            'a comment'      => ['state = 1 /* WHERE ( */ AND id > 0 -- the end'],
        ];
    }

    /**
     * The file keeps the index, and does not have the column of its condition: SQLite refuses the drop
     */
    public function testIndexInTheFileStopsTheDropOfTheColumnOfItsCondition(): void
    {
        $index = "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 1')";
        $this->writeIndex('1.0.0', $index);
        $this->writeIndex('1.0.1', $index);
        $this->replaceInFile('1.0.1', 'issue_747', ", new Column('state', ['type' => Column::TYPE_INTEGER])", '');

        [, $error] = $this->runVersions();

        $this->assertInstanceOf(FailedToDropColumn::class, $error);
        $this->assertSame('state = 1', $this->condition());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * A comment, a name with quotes and no space around the list, as a user can write them
     */
    public function testReadOfTheConditionFromTheSql(): void
    {
        $adapter = Migration::getAdapter();
        $adapter->execute('CREATE TABLE issue_747 (id INTEGER NOT NULL PRIMARY KEY, state INTEGER, note TEXT)');
        $adapter->execute('CREATE INDEX "a) where (b" ON issue_747(lower(note),state)/* ) where x */where(state = 1)');
        $adapter->execute("CREATE INDEX [c] ON issue_747 (id) -- WHERE no\n  WhErE  state > 2 ;");
        $adapter->execute('CREATE INDEX d ON issue_747 (id)' . str_repeat(' ', 50000) . 'WHERE state > 3');
        $adapter->execute('CREATE INDEX e ON issue_747 (id)' . str_repeat("-- no\n", 20000) . 'WHERE state > 4');
        $adapter->execute('CREATE INDEX f ON issue_747 (id)' . str_repeat('/* no */', 20000) . 'WHERE state > 5');

        $indexes = $adapter->listIndexes('', 'issue_747');

        $this->assertSame('(state = 1)', $indexes['a) where (b']->getWhere());
        $this->assertSame('state > 2', $indexes['c']->getWhere());
        $this->assertSame('state > 3', $indexes['d']->getWhere());
        $this->assertSame('state > 4', $indexes['e']->getWhere());
        $this->assertSame('state > 5', $indexes['f']->getWhere());
    }

    /**
     * The condition in the sqlite_master of the index issue_747_ux, else an empty text
     */
    private function condition(): string
    {
        $sql = (string) Migration::getAdapter()->fetchOne(
            "SELECT sql FROM sqlite_master WHERE name = 'issue_747_ux'"
        )['sql'];

        return trim(explode(') WHERE ', $sql, 2)[1] ?? '');
    }
}
