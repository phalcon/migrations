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

namespace Phalcon\Migrations\Tests;

use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Exception\FailedToAddIndex;
use Phalcon\Migrations\Mvc\Model\Migration;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

use function array_map;
use function implode;
use function ksort;

/**
 * The tests of the put-back of a dropped index, for MySQL, PostgreSQL and SQLite: a version
 * changes a unique index, and the add of the new index fails after the drop of the old index. The
 * class also uses VersionFilesTrait.
 *
 * @see https://github.com/phalcon/migrations/issues/318
 */
trait Issue318IndexTrait
{
    public static function modeProvider(): array
    {
        return [
            'version transaction' => [[]],
            'skip-transaction'    => [['skip-transaction' => true]],
        ];
    }

    /**
     * The rollback to 1.0.0 changes the unique index back to the column b, which has two equal
     * values: the index on the column a comes back
     */
    #[DataProvider('modeProvider')]
    public function testFailedRollbackOfAnIndexChangeKeepsTheIndex(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);
        $this->replaceInFile(
            '1.0.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', ['b'], 'UNIQUE')"
        );
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);

        [, $error] = $this->runVersions();

        $this->assertNull($error);

        Migration::getAdapter()->execute('INSERT INTO issue_318_users (id, a, b) VALUES (1, 1, 7), (2, 2, 7)');
        $before = $this->keysOf('issue_318_users');

        [$output, $error] = $this->runVersions(['version' => '1.0.0'] + $options);

        $this->assertInstanceOf(FailedToAddIndex::class, $error);
        $this->assertSame($before, $this->keysOf('issue_318_users'));
        $this->assertSame(['1.0.0', '1.1.0'], $this->logged());
        $this->assertStringNotContainsString('did not come back', $output);
    }

    /**
     * The new unique index is on the column b, which has two equal values
     */
    #[DataProvider('modeProvider')]
    public function testFailedUniqueIndexChangeKeepsTheOldIndex(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a', 'b'], [], [], ['a']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', ['b'], 'UNIQUE')"
        );

        $this->assertFailedVersionKeepsTheKeys(
            $options,
            'issue_318_users',
            'INSERT INTO issue_318_users (id, a, b) VALUES (1, 1, 7), (2, 2, 7)',
            FailedToAddIndex::class
        );
    }

    /**
     * The morph() of 1.1.0 changes the unique index two times: to the column b, then to the column
     * c, which has two equal values. The list has the two dropped forms: the first form comes back,
     * and the second form finds the index name and does not come back.
     */
    #[DataProvider('modeProvider')]
    public function testIndexDroppedTwoTimesComesBackWithItsFirstForm(array $options): void
    {
        $this->writeTable('1.0.0', 'issue_318_users', ['id', 'a', 'b', 'c'], [], [], ['a']);
        $this->writeTable('1.1.0', 'issue_318_users', ['id', 'a', 'b', 'c'], [], [], ['a']);
        $this->replaceInFile(
            '1.1.0',
            'issue_318_users',
            "new Index('issue_318_users_a', ['a'], 'UNIQUE')",
            "new Index('issue_318_users_a', \$columns, 'UNIQUE')"
        );
        $this->wrapMorphTable('1.1.0', 'issue_318_users', "foreach ([['b'], ['c']] as \$columns) { ", ' }');

        $this->assertFailedVersionKeepsTheKeys(
            $options,
            'issue_318_users',
            'INSERT INTO issue_318_users (id, a, b, c) VALUES (1, 1, 1, 7), (2, 2, 2, 7)',
            FailedToAddIndex::class
        );
    }

    /**
     * Runs 1.0.0, then the insert, then the next version with the options: the version fails with
     * the error class, and the table has the keys of before the version. The output has each
     * info line of $cameBack.
     *
     * @param class-string<Throwable> $errorClass
     */
    private function assertFailedVersionKeepsTheKeys(
        array $options,
        string $table,
        string $insert,
        string $errorClass,
        string ...$cameBack
    ): void {
        [, $error] = $this->runVersions(['version' => '1.0.0']);

        $this->assertNull($error);

        if ($insert !== '') {
            Migration::getAdapter()->execute($insert);
        }

        $before = $this->keysOf($table);

        [$output, $error] = $this->runVersions($options);

        $this->assertInstanceOf($errorClass, $error);
        $this->assertSame($before, $this->keysOf($table));
        $this->assertSame(['1.0.0'], $this->logged());
        $this->assertStringNotContainsString('did not come back', $output);
        foreach ($cameBack as $line) {
            $this->assertStringContainsString($line, $output);
        }
    }

    /**
     * The indexes and the foreign keys of the table, as text
     *
     * @return array<string, string>
     */
    private function keysOf(string $table): array
    {
        $schema = (string) Migration::getSchema();
        $keys   = [];
        foreach (Migration::getAdapter()->listIndexes($schema, $table) as $index) {
            $parts = array_map(
                static fn (string|IndexExpression $part): string => $part instanceof IndexExpression
                    ? '(' . $part->getText() . ')'
                    : $part,
                $index->getColumns()
            );
            $keys['index ' . $index->getName()] = $index->getType() . ' (' . implode(',', $parts) . ')';
        }

        foreach (Migration::getAdapter()->listReferences($schema, $table) as $reference) {
            $keys['foreign key ' . $reference->getName()] = '(' . implode(',', $reference->getColumns()) . ') -> '
                . $reference->getReferencedTable() . ' (' . implode(',', $reference->getReferencedColumns()) . ')';
        }

        ksort($keys);

        return $keys;
    }
}
