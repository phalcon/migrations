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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Mvc\Model\Migration;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

use function copy;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

/**
 * The WHERE of a partial index, on PostgreSQL and SQLite: generate writes it, a run makes the same index, and the
 * morph compares it
 *
 * @see https://github.com/phalcon/migrations/issues/747
 */
trait Issue747Trait
{
    use VersionFilesTrait;

    public function testExportPrintsTheCondition(): void
    {
        $this->createTable('state = 1');
        $this->generate();

        $this->assertStringContainsString(' WHERE state = 1;', $this->export());
    }

    /**
     * A comment at the end of the condition does not take the semicolon of the statement
     */
    public function testExportPrintsTheSemicolonAfterAComment(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], where: 'state = 1 -- the end')");

        $this->assertStringContainsString(" WHERE state = 1 -- the end\n;", $this->export());
    }

    /**
     * The file has the condition, a run on a new database makes the same index, and the next version with the
     * same file changes no index
     */
    #[DataProvider('conditionProvider')]
    public function testGenerateAndRunKeepTheCondition(string $condition): void
    {
        $this->createTable($condition);
        $expected = $this->condition();
        $this->generate();
        mkdir($this->dir . '/1.0.1');
        copy($this->dir . '/1.0.0/issue_747.php', $this->dir . '/1.0.1/issue_747.php');
        Migration::getAdapter()->execute('DROP TABLE issue_747');

        [$first, $error] = $this->runVersions(['version' => '1.0.0', 'verbose' => true]);
        $this->assertNull($error);
        // A new connection prints no statements
        Migration::setup(static::getMigrationsConfig());
        $made = $this->condition();
        [$second, $error] = $this->runVersions(['verbose' => true]);
        Migration::setup(static::getMigrationsConfig());

        $this->assertNull($error);
        $this->assertNotSame('', $expected);
        $this->assertSame($expected, $made);
        $this->assertStringContainsString('CREATE UNIQUE INDEX', $first);
        $this->assertStringNotContainsString('makes the index again', $first);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $second);
        $this->assertStringNotContainsString('DROP INDEX', $second);
        $this->assertStringNotContainsString('CREATE UNIQUE INDEX', $second);
        $this->assertSame($expected, $this->condition());
    }

    /**
     * With no transaction, the old index comes back with its condition when the new index fails
     */
    public function testIndexThatComesBackHasItsCondition(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 1')");
        $this->writeIndex('1.0.1', "new Index('issue_747_ux', ['user_id'], 'UNIQUE')");
        [, $error] = $this->runVersions(['version' => '1.0.0']);
        $this->assertNull($error);
        Migration::getAdapter()->execute('INSERT INTO issue_747 (id, user_id, state) VALUES (1, 7, 0), (2, 7, 0)');

        [$output, $error] = $this->runVersions(['skip-transaction' => true]);

        $this->assertInstanceOf(Throwable::class, $error);
        $this->assertStringContainsString('came back', $output);
        $this->assertSame('state = 1', $this->condition());
        $this->assertSame(['1.0.0'], $this->logged());
    }

    /**
     * Each change of the condition makes the index again, also in a rollback. A file of an earlier version has no
     * condition: the index is for all the rows, as with the prefix lengths (#624).
     */
    public function testRunChangesTheCondition(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], 'UNIQUE')");
        $this->writeIndex('1.0.1', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 1')");
        $this->writeIndex('1.0.2', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 2')");
        $conditions = [];
        foreach (['1.0.0', '1.0.1', '1.0.2', '1.0.1', '1.0.0'] as $version) {
            [, $error] = $this->runVersions(['version' => $version]);
            $this->assertNull($error);
            $conditions[] = $this->condition();
        }

        $this->assertSame(['', 'state = 1', 'state = 2', 'state = 1', ''], $conditions);
    }

    /**
     * A file of an earlier version has no condition: the rule of the index is then for all the rows, so the morph
     * says it
     */
    public function testRunReportsAConditionThatTheFileDoesNotHave(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 1')");
        $this->writeIndex('1.0.1', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 2')");
        $this->writeIndex('1.0.2', "new Index('issue_747_ux', ['user_id'], 'UNIQUE')");

        [$other] = $this->runVersions(['version' => '1.0.1']);
        [$none]  = $this->runVersions();

        $this->assertStringNotContainsString('all the rows', $other);
        $this->assertStringContainsString(
            "The index issue_747_ux of the table issue_747 has the condition 'state = 2' and the migration file has "
            . 'no condition: the morph makes the index for all the rows',
            $none
        );
    }

    /**
     * The file does not have the index: the morph drops it before the column of its condition
     */
    public function testRunDropsTheIndexBeforeTheColumnOfItsCondition(): void
    {
        $this->writeIndex('1.0.0', "new Index('issue_747_ux', ['user_id'], 'UNIQUE', where: 'state = 1')");
        $this->writeTable('1.0.1', 'issue_747', ['id', 'user_id']);

        [$output, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame(['id', 'user_id'], $this->columnNames('issue_747'));
        $this->assertNotContains('issue_747_ux', $this->indexNames('issue_747'));
        $this->assertStringContainsString(
            'The index issue_747_ux of the table issue_747 has a WHERE condition and is not in the migration file: '
            . 'the morph drops it',
            $output
        );
    }

    /**
     * The rule of the index is only for the rows of its condition
     */
    public function testRunOfTheGeneratedFileLoadsTheRows(): void
    {
        $this->createTable('state = 1');
        Migration::getAdapter()->execute(
            'INSERT INTO issue_747 (id, user_id, state) VALUES (1, 7, 0), (2, 7, 0), (3, 7, 1)'
        );
        $this->generate(['exportData' => 'always']);
        Migration::getAdapter()->execute('DROP TABLE issue_747');

        [, $error] = $this->runVersions();

        $this->assertNull($error);
        $this->assertSame([1, 2, 3], $this->ids('issue_747'));
    }

    /**
     * The table with a unique partial index on user_id
     */
    private function createTable(string $condition): void
    {
        Migration::getAdapter()->execute(
            'CREATE TABLE issue_747 (id INTEGER NOT NULL PRIMARY KEY, user_id INTEGER NOT NULL,'
            . ' state INTEGER NOT NULL, note VARCHAR(20))'
        );
        Migration::getAdapter()->getConnection()->executeDdl(
            'CREATE UNIQUE INDEX issue_747_ux ON issue_747 (user_id) WHERE ' . $condition
        );
    }

    private function export(): string
    {
        ob_start();
        try {
            Migrations::export([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    private function generate(array $options = []): void
    {
        ob_start();
        try {
            Migrations::generate($options + [
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->dir,
                'tableName'     => 'issue_747',
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The table with the columns id, user_id and state, and one more index
     */
    private function writeIndex(string $version, string $index): void
    {
        $this->writeTable($version, 'issue_747', ['id', 'user_id', 'state']);
        $this->replaceInFile(
            $version,
            'issue_747',
            "new Index('PRIMARY', ['id'], 'PRIMARY')",
            "new Index('PRIMARY', ['id'], 'PRIMARY'), " . $index
        );
    }
}
