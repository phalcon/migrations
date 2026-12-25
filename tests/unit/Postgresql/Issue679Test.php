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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\Fakes\Mvc\Model\MigrationFake;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The type of a column in a file can have a name in quotes, for example "Status". The SQL had this
 * name in upper case, and the run stopped.
 *
 * @see https://github.com/phalcon/migrations/issues/679
 */
final class Issue679Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_679';

    /**
     * The type in the file, the type of the column in the table, and a value
     *
     * @return array<string, array{string, string, string}>
     */
    public static function nameProvider(): array
    {
        return [
            'a name'               => ['"Status"', '"Status"', 'B'],
            'a name with a schema' => ['"' . $_ENV['POSTGRES_TEST_DB_SCHEMA'] . '"."Status"', '"Status"', 'B'],
            'an array of the type' => ['"Status"[]', '"Status"[]', '{a,B}'],
        ];
    }

    public function testACollationInQuotesIsTheNameOfTheFile(): void
    {
        $this->morph('varchar(5) COLLATE "ucs_basic"');

        $this->assertSame(['type' => 'character varying(5)', 'collation' => 'ucs_basic'], $this->liveColumn());
    }

    #[DataProvider('nameProvider')]
    public function testANameInQuotesIsTheNameOfTheFile(string $type, string $liveType, string $value): void
    {
        $this->getPhalconDb()->execute("CREATE TYPE \"Status\" AS ENUM ('a', 'B')");

        $this->morph($type);
        $this->getPhalconDb()->execute('INSERT INTO ' . self::TABLE . " (id, c) VALUES (1, '" . $value . "')");
        // The read does not know the type, so a second morph changes the column again
        $this->morph($type);

        $this->assertSame(['type' => $liveType, 'collation' => null], $this->liveColumn());
        $this->assertSame(['c' => $value], $this->getPhalconDb()->fetchOne('SELECT c FROM ' . self::TABLE));
    }

    /**
     * The serial type and the compare use the name of the type in upper case
     */
    public function testATypeWithNoQuotesStaysASerial(): void
    {
        $this->morph('bigint', ['autoIncrement' => true]);

        $this->assertSame('bigint', $this->liveColumn()['type']);
        $this->assertNotNull($this->getPhalconDb()->fetchOne(
            "SELECT pg_get_serial_sequence('" . self::TABLE . "', 'c') AS name"
        )['name']);
    }

    /**
     * @return array{type: string, collation: string|null}
     */
    private function liveColumn(): array
    {
        return $this->getPhalconDb()->fetchOne(
            'SELECT format_type(a.atttypid, a.atttypmod) AS type, NULLIF(l.collname, \'default\') AS collation'
            . ' FROM pg_attribute a LEFT JOIN pg_collation l ON l.oid = a.attcollation'
            . " WHERE a.attrelid = CAST(:table AS regclass) AND a.attname = 'c'",
            ['table' => self::TABLE]
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function morph(string $type, array $options = []): void
    {
        Migration::setup(static::getMigrationsConfig());
        (new MigrationFake())->morphTable(self::TABLE, ['columns' => [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column('c', ['type' => $type, 'notNull' => false] + $options),
        ]]);
    }
}
