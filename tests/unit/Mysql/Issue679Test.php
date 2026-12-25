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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\FailedToModifyColumn;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractMysqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The type of a column in a file can be a text with values, for example ENUM('A','b'). The SQL had
 * these values in upper case.
 *
 * @see https://github.com/phalcon/migrations/issues/679
 */
final class Issue679Test extends AbstractMysqlTestCase
{
    private const TABLE = 'issue_679';

    /**
     * The type in the file, and the type and the comment of the column in the table
     *
     * @return array<string, array{string, string, string}>
     */
    public static function typeProvider(): array
    {
        return [
            'a comment'     => ["varchar(5) COMMENT 'Two Words'", 'varchar(5)', 'Two Words'],
            'double quotes' => ['ENUM("A","b")', "enum('A','b')", ''],
            'ENUM'          => ["ENUM('A','b')", "enum('A','b')", ''],
            'no quotes'     => ['varchar(5)', 'varchar(5)', ''],
            'SET'           => ["set('x','Y')", "set('x','Y')", ''],
        ];
    }

    /**
     * With a collation that has a letter case, B is not b: in the strict SQL mode, MySQL stops, and the
     * row keeps its value
     */
    public function testACollationWithALetterCaseStopsTheMorph(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL, c ENUM('A','B') NULL) COLLATE utf8mb4_bin"
        );
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, c) VALUES (1, 'B')");

        try {
            $this->morph("ENUM('A','b')");
            $this->fail('The morph did not stop');
        } catch (FailedToModifyColumn $error) {
            $this->assertStringContainsString('1265', $error->getMessage());
        }

        $this->assertSame(['type' => "enum('A','B')", 'comment' => ''], $this->liveColumn());
        $this->assertSame(['c' => 'B'], $this->getPhalconDb()->fetchOne('SELECT c FROM ' . self::TABLE));
    }

    /**
     * An earlier version made the table with the values in upper case. The next morph corrects the
     * type, and MySQL gives the row the value of the new type.
     */
    public function testTheNextMorphCorrectsTheValues(): void
    {
        $this->getPhalconDb()->execute(
            'CREATE TABLE ' . self::TABLE . " (id INT NOT NULL, c ENUM('A','B') NULL)"
        );
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, c) VALUES (1, 'B')");

        $this->morph("ENUM('A','b')");

        $this->assertSame(['type' => "enum('A','b')", 'comment' => ''], $this->liveColumn());
        $this->assertSame(['c' => 'b'], $this->getPhalconDb()->fetchOne('SELECT c FROM ' . self::TABLE));
    }

    #[DataProvider('typeProvider')]
    public function testTheTypeHasTheValuesOfTheFile(string $type, string $liveType, string $comment): void
    {
        $this->morph($type);

        $this->assertSame(['type' => $liveType, 'comment' => $comment], $this->liveColumn());
    }

    /**
     * @return array{type: string, comment: string}
     */
    private function liveColumn(): array
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT column_type AS type, column_comment AS comment FROM information_schema.columns'
            . " WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'c'",
            ['table' => self::TABLE]
        );
    }

    private function morph(string $type): void
    {
        Migration::setup(static::getMigrationsConfig());
        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', ['type' => $type, 'notNull' => false]),
        ]]);
    }
}
