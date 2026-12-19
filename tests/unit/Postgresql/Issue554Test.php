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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;

use function array_column;
use function array_map;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * The printer of the file removes the tag of a name (nette Helpers::tagName()) and the
 * backslashes after it, also in a string. The file has an escape for the first "*" of such a tag,
 * so it has the same names and comments as the database, and no part of a name or a comment is
 * code.
 *
 * @see https://github.com/phalcon/migrations/issues/554
 */
final class Issue554Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_554';

    /**
     * The run makes the table with the same names (also of the reference) and comments, and loads
     * the data
     */
    public function testRunCreatesTableWithTheSameNames(): void
    {
        $this->createTable();
        $names    = $this->names();
        $comments = $this->comments();
        $rows     = $this->rows();
        $this->generate(__FUNCTION__, true);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($names, $this->names());
        $this->assertSame($comments, $this->comments());
        $this->assertSame($rows, $this->rows());
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $names    = $this->names();
        $comments = $this->comments();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame($names, $this->names());
        $this->assertSame($comments, $this->comments());
    }

    /**
     * The comments of the columns, from the server
     *
     * @return list<string|null>
     */
    private function comments(): array
    {
        $comments = $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT col_description('%s.%s'::regclass, ordinal_position) AS comment
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s' ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE,
                $this->getDefaultSchema(),
                self::TABLE
            )
        );

        return array_column($comments, 'comment');
    }

    /**
     * A table with columns, an index and a reference that have the tag in the name, and two
     * comments with the tag. A tag, the backslash and the quote of the literal made code: the
     * column name has a single quote (the quote of a name), the comment a double quote (the quote
     * of a comment). The reference uses a column of the same table.
     */
    private function createTable(): void
    {
        $db = $this->getPhalconDb();
        $db->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s ("id" SERIAL PRIMARY KEY, "c/*(n*/Foo" TEXT, "p/*(n*/Foo" INTEGER,
                "x/*(n*/\'.PHP_EOL./*(n*/\'y" TEXT, "note" TEXT,
                CONSTRAINT "fk_/*(n*/Foo" FOREIGN KEY ("p/*(n*/Foo") REFERENCES %s ("id"))
                SQL,
                self::TABLE,
                self::TABLE
            )
        );
        $db->execute(sprintf('CREATE INDEX "issue_554_/*(n*/Foo" ON %s ("c/*(n*/Foo")', self::TABLE));
        $db->execute(sprintf('COMMENT ON COLUMN %s."c/*(n*/Foo" IS \'see /*(n*/Foo\'', self::TABLE));
        $db->execute(
            sprintf(
                <<<'SQL'
                COMMENT ON COLUMN %s."note" IS 'a/*(n*/\".PHP_EOL./*(n*/\"b'
                SQL,
                self::TABLE
            )
        );
        $db->execute(
            sprintf(
                <<<'SQL'
                INSERT INTO %s ("c/*(n*/Foo", "p/*(n*/Foo", "x/*(n*/\'.PHP_EOL./*(n*/\'y", "note")
                VALUES ('data', NULL, 'x', 'n'), ('more', 1, 'y', 'm')
                SQL,
                self::TABLE
            )
        );
    }

    private function generate(string $name, bool $data = false): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'        => static::getMigrationsConfig(),
                'migrationsDir' => $this->getOutputDir($name),
                'tableName'     => self::TABLE,
                'version'       => '1.0.0',
                'exportData'    => $data ? 'always' : null,
            ]);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The names of the columns, of the indexes and of the constraints of the table, from the
     * server, in hex
     *
     * @return array<string, list<string>>
     */
    private function names(): array
    {
        $db          = $this->getPhalconDb();
        $columns     = $db->fetchAll(
            sprintf(
                "SELECT column_name AS name FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s' ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );
        $indexes     = $db->fetchAll(
            sprintf(
                "SELECT indexname AS name FROM pg_indexes
                 WHERE schemaname = '%s' AND tablename = '%s' ORDER BY indexname",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );
        $constraints = $db->fetchAll(
            sprintf(
                "SELECT conname AS name FROM pg_catalog.pg_constraint
                 WHERE conrelid = '%s.%s'::regclass ORDER BY conname",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );

        return [
            'columns'     => array_map('bin2hex', array_column($columns, 'name')),
            'constraints' => array_map('bin2hex', array_column($constraints, 'name')),
            'indexes'     => array_map('bin2hex', array_column($indexes, 'name')),
        ];
    }

    /**
     * The rows of the table, with the names of the columns as the keys
     *
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->getPhalconDb()->fetchAll(sprintf('SELECT * FROM %s ORDER BY 1', self::TABLE));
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
