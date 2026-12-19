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

use Normalizer;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

use function array_column;
use function array_map;
use function class_exists;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;

/**
 * With a Normalizer class, the printer of the file composes a name that is not in NFC. The file
 * has an escape for each byte from 0x80 of such a name, so it has the same name as the database.
 * The tests load the class in a new process: ext-intl, or the Symfony polyfill.
 *
 * @see https://github.com/phalcon/migrations/issues/539
 */
final class Issue539Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_539';

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRunCreatesTableWithTheSameNames(): void
    {
        $this->createTable();
        $names = $this->names();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($names, $this->names());
    }

    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $names = $this->names();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertSame($names, $this->names());
    }

    /**
     * A table with a column and an index that have a name that is not in NFC: "e" and the
     * combining mark U+0301
     */
    private function createTable(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $db = $this->getPhalconDb();
        $db->execute(sprintf("CREATE TABLE %s (id SERIAL PRIMARY KEY, \"cafe\u{0301}\" TEXT)", self::TABLE));
        $db->execute(sprintf("CREATE INDEX \"issue_539_e\u{0301}\" ON %s (\"cafe\u{0301}\")", self::TABLE));
        $db->execute(sprintf("INSERT INTO %s (\"cafe\u{0301}\") VALUES ('data')", self::TABLE));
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
     * The names of the columns and of the indexes of the table, from the server, in hex
     *
     * @return array<string, list<string>>
     */
    private function names(): array
    {
        $db      = $this->getPhalconDb();
        $columns = $db->fetchAll(
            sprintf(
                "SELECT column_name AS name FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s' ORDER BY ordinal_position",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );
        $indexes = $db->fetchAll(
            sprintf(
                "SELECT indexname AS name FROM pg_indexes
                 WHERE schemaname = '%s' AND tablename = '%s' ORDER BY indexname",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );

        return [
            'columns' => array_map('bin2hex', array_column($columns, 'name')),
            'indexes' => array_map('bin2hex', array_column($indexes, 'name')),
        ];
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
