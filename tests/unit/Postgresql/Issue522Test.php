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

use Phalcon\Migrations\Db\Adapter\Postgresql;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_column;
use function array_values;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * A sequence column: a table that the run makes has a sequence on each such column, also when
 * the column is not the key, and a serial type of the size of the column.
 *
 * @see https://github.com/phalcon/migrations/issues/522
 * @see https://github.com/phalcon/migrations/issues/534
 */
final class Issue522Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_522';

    public function testAddColumnSqlHasTheSerialType(): void
    {
        $schema     = $this->getDefaultSchema();
        $connection = Connection::fromConfig(static::getMigrationsConfig());
        $connection->connect();
        $adapter = new Postgresql($connection);
        $adapter->execute(sprintf('CREATE TABLE %s (id SERIAL PRIMARY KEY)', self::TABLE));

        $logged = [];
        $connection->setLogger(function (string $sql) use (&$logged): void {
            $logged[] = $sql;
        });
        try {
            $adapter->addColumn(
                self::TABLE,
                $schema,
                new Column('n_null', [
                    'type'          => Column::TYPE_BIGINTEGER,
                    'notNull'       => false,
                    'autoIncrement' => true,
                ])
            );
        } finally {
            $connection->setLogger(null);
        }

        $this->assertSame(
            [
                sprintf('ALTER TABLE "%s"."issue_522" ADD COLUMN "n_null" BIGSERIAL', $schema),
                sprintf('ALTER TABLE "%s"."issue_522" ALTER COLUMN "n_null" DROP NOT NULL', $schema),
            ],
            $logged
        );
    }

    /**
     * A key that is only in the indexes and accepts NULL in the file: a key is never NULL, so it
     * gets no DROP NOT NULL
     */
    public function testCreateTableKeepsAKeyInTheIndexes(): void
    {
        $db = $this->getPhalconDb();
        $db->createTable(self::TABLE, $this->getDefaultSchema(), [
            'columns' => [
                new Column('id', [
                    'type'          => Column::TYPE_INTEGER,
                    'notNull'       => false,
                    'autoIncrement' => true,
                ]),
            ],
            'indexes' => [
                new Index('issue_522_pkey', ['id'], Index::TYPE_PRIMARY),
            ],
        ]);

        $db->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $this->assertSame(['id' => 1], $db->fetchOne(sprintf('SELECT id FROM %s', self::TABLE)));
    }

    /**
     * The serial type comes from the type that PostgreSQL gives to the column type
     */
    public function testCreateTableSqlHasTheSerialTypeOfEachIntegerType(): void
    {
        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_522_copy',
            $this->getDefaultSchema(),
            [
                'columns' => [
                    new Column('tiny', ['type' => Column::TYPE_TINYINTEGER, 'autoIncrement' => true]),
                    new Column('medium', ['type' => Column::TYPE_MEDIUMINTEGER, 'autoIncrement' => true]),
                ],
            ]
        )['tables'][0];

        $this->assertStringContainsString('"tiny" SMALLSERIAL', $sql);
        $this->assertStringContainsString('"medium" SERIAL', $sql);
    }

    public function testCreateTableSqlHasTheSerialTypes(): void
    {
        $this->createTable();
        $schema  = $this->getDefaultSchema();
        $columns = $this->getPhalconDb()->listColumns($schema, self::TABLE);

        $statements = $this->getPhalconDb()->getCreateTableSql(
            'issue_522_copy',
            $schema,
            ['columns' => array_values($columns)]
        )['tables'];

        $this->assertStringContainsString('"id" BIGSERIAL', $statements[0]);
        $this->assertStringContainsString('"n_serial" SERIAL', $statements[0]);
        $this->assertStringContainsString('"n_small" SMALLSERIAL', $statements[0]);
        $this->assertStringContainsString('"n_shared" BIGSERIAL', $statements[0]);
        $this->assertStringContainsString('"n_null" BIGSERIAL', $statements[0]);
        $this->assertStringContainsString('"n_plain" INTEGER DEFAULT \'5\'', $statements[0]);
        // A serial column is NOT NULL: the column that accepts NULL gets it back
        $this->assertCount(2, $statements);
        $this->assertSame(
            sprintf('ALTER TABLE "%s"."issue_522_copy" ALTER COLUMN "n_null" DROP NOT NULL', $schema),
            $statements[1]
        );
    }

    /**
     * An auto increment column of a type with no serial type keeps its SQL
     */
    public function testCreateTableSqlKeepsAnotherType(): void
    {
        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_522_copy',
            $this->getDefaultSchema(),
            [
                'columns' => [
                    new Column('amount', [
                        'type'          => Column::TYPE_DECIMAL,
                        'size'          => 10,
                        'notNull'       => true,
                        'autoIncrement' => true,
                    ]),
                ],
            ]
        )['tables'][0];

        $this->assertStringContainsString('"amount" NUMERIC(10) NOT NULL', $sql);
    }

    /**
     * An auto increment key of a type with no serial type stays SERIAL, as before
     */
    public function testCreateTableSqlKeepsSerialForAKeyOfAnotherType(): void
    {
        $sql = $this->getPhalconDb()->getCreateTableSql(
            'issue_522_copy',
            $this->getDefaultSchema(),
            [
                'columns' => [
                    new Column('id', [
                        'type'          => Column::TYPE_DECIMAL,
                        'size'          => 10,
                        'primary'       => true,
                        'autoIncrement' => true,
                    ]),
                ],
            ]
        )['tables'][0];

        $this->assertStringContainsString('"id" SERIAL', $sql);
    }

    public function testRunAddsTheSequenceColumns(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);
        $db = $this->getPhalconDb();
        $db->dropTable(self::TABLE, $this->getDefaultSchema());
        $db->execute(sprintf('CREATE TABLE %s (id BIGSERIAL PRIMARY KEY, n_plain INTEGER DEFAULT 5)', self::TABLE));
        $db->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));

        $this->runMigration(__FUNCTION__);

        $columns = array_column($this->describeTable(), null, 'name');
        $this->assertTrue($columns['n_serial']['owned']);
        $this->assertTrue($columns['n_small']['owned']);
        $this->assertTrue($columns['n_shared']['owned']);
        $this->assertTrue($columns['n_null']['owned']);
        $this->assertSame('NO', $columns['n_shared']['nullable']);
        $this->assertSame('YES', $columns['n_null']['nullable']);
        $db->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $this->assertSame(
            [['id' => 1, 'n_serial' => 1], ['id' => 2, 'n_serial' => 2]],
            $db->fetchAll(sprintf('SELECT id, n_serial FROM %s ORDER BY id', self::TABLE))
        );
    }

    public function testRunCreatesTableWithTheSequences(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame(
            [
                ['name' => 'id', 'type' => 'bigint', 'nullable' => 'NO', 'owned' => true],
                ['name' => 'n_serial', 'type' => 'integer', 'nullable' => 'NO', 'owned' => true],
                ['name' => 'n_small', 'type' => 'smallint', 'nullable' => 'NO', 'owned' => true],
                ['name' => 'n_shared', 'type' => 'bigint', 'nullable' => 'NO', 'owned' => true],
                ['name' => 'n_null', 'type' => 'bigint', 'nullable' => 'YES', 'owned' => true],
                ['name' => 'n_plain', 'type' => 'integer', 'nullable' => 'YES', 'owned' => false],
            ],
            $this->describeTable()
        );

        $db = $this->getPhalconDb();
        $db->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $this->assertSame(
            ['id' => 1, 'n_serial' => 1, 'n_small' => 1, 'n_shared' => 1, 'n_null' => 1, 'n_plain' => 5],
            $db->fetchOne(sprintf('SELECT id, n_serial, n_small, n_shared, n_null, n_plain FROM %s', self::TABLE))
        );

        // The key has the range of bigint (#534)
        $db->execute(sprintf("SELECT setval(pg_get_serial_sequence('%s', 'id'), 3000000000, false)", self::TABLE));
        $db->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $this->assertSame(['id' => 3000000000], $db->fetchOne(sprintf('SELECT MAX(id) AS id FROM %s', self::TABLE)));
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER COLUMN', $output);
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute('CREATE SEQUENCE issue_522_shared');
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id       BIGSERIAL PRIMARY KEY,
                    n_serial SERIAL,
                    n_small  SMALLSERIAL,
                    n_shared BIGINT NOT NULL DEFAULT nextval('issue_522_shared'),
                    n_null   BIGINT DEFAULT nextval('issue_522_shared'),
                    n_plain  INTEGER DEFAULT 5
                )
                SQL,
                self::TABLE
            )
        );
    }

    /**
     * The type, the null flag and the sequence of each column, from the server
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT column_name AS name, data_type AS type, is_nullable AS nullable,
                        pg_get_serial_sequence('%s.%s', column_name) IS NOT NULL AS owned
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s'
                 ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE,
                $this->getDefaultSchema(),
                self::TABLE
            )
        );
    }

    private function generate(string $name): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The output of the run, with the SQL that it sends
     */
    private function runMigration(string $name): string
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'migrationsDir'  => $this->getOutputPath($name),
                'migrationsInDb' => true,
                'verbose'        => true,
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        return $output;
    }
}
