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
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_starts_with;

use const E_WARNING;

/**
 * With a Normalizer class, the file has an escape for each byte from 0x80 of a name that is not
 * in NFC (the printer before nette/php-generator 4.2.5 composed such a name), so it has the same
 * name as the database.
 * The tests load the class in a new process: ext-intl, or the Symfony polyfill.
 *
 * @see https://github.com/phalcon/migrations/issues/539
 */
final class Issue539Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_539';

    /**
     * In a new process, STDOUT is a php://temp stream of PHPUnit: on PHP 8.2, posix_isatty()
     * (Color::isSupportedShell()) gives a warning for it, and no colors
     */
    protected function setUp(): void
    {
        parent::setUp();
        set_error_handler(
            static fn (int $level, string $message): bool => str_starts_with($message, 'posix_isatty()'),
            E_WARNING
        );
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        parent::tearDown();
    }

    /**
     * The run makes the table with the same names (also of the reference) and loads the data
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRunCreatesTableWithTheSameNames(): void
    {
        $this->createTable();
        $names = $this->names();
        $rows  = $this->rows();
        $this->generate(__FUNCTION__, true);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($names, $this->names());
        $this->assertSame($rows, $this->rows());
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
     * A table with columns, an index and a reference that have a name that is not in NFC: "e"
     * and the combining mark U+0301. The reference uses a column of the same table.
     */
    private function createTable(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $db = $this->getPhalconDb();
        $db->execute(
            sprintf(
                "CREATE TABLE %s (\"ide\u{0301}\" SERIAL PRIMARY KEY, \"cafe\u{0301}\" TEXT, \"pe\u{0301}\" INTEGER,"
                . " CONSTRAINT \"fk_e\u{0301}\" FOREIGN KEY (\"pe\u{0301}\") REFERENCES %s (\"ide\u{0301}\"))",
                self::TABLE,
                self::TABLE
            )
        );
        $db->execute(sprintf("CREATE INDEX \"issue_539_e\u{0301}\" ON %s (\"cafe\u{0301}\")", self::TABLE));
        $db->execute(
            sprintf("INSERT INTO %s (\"cafe\u{0301}\", \"pe\u{0301}\") VALUES ('data', NULL), ('more', 1)", self::TABLE)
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
