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
 * The printer of the file changes a new line and a tab, also in a string (the printer before
 * nette/php-generator 4.2.5 also changed a control character). The file has an escape for each
 * such byte of a default and a comment, so it has the same text as the database.
 *
 * @see https://github.com/phalcon/migrations/issues/523
 */
final class Issue523Test extends AbstractPostgresqlTestCase
{
    private const TABLE = 'issue_523';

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

    public function testRunCreatesTableWithTheSameTexts(): void
    {
        $this->createTable();
        $defaults = $this->describeTable();
        $comment  = $this->comment();
        $this->generate(__FUNCTION__);

        $this->getPhalconDb()->dropTable(self::TABLE, $this->getDefaultSchema());
        $this->runMigration(__FUNCTION__);

        $this->assertSame($defaults, $this->describeTable());
        $this->assertSame($comment, $this->comment());
        $this->getPhalconDb()->execute(sprintf('INSERT INTO %s DEFAULT VALUES', self::TABLE));
        $row = $this->getPhalconDb()->fetchOne(sprintf('SELECT t, s FROM %s', self::TABLE));
        $this->assertSame(['t' => "a\nb\tc\x1Ad", 's' => "x  \ny"], $row);
    }

    /**
     * With a Normalizer class, the file has an escape for each byte from 0x80 of a text that is
     * not in NFC (the printer before nette/php-generator 4.2.5 composed it). The test loads the
     * class in a new process: ext-intl, or the Symfony polyfill (#539).
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testRunKeepsATextThatIsNotNfc(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $this->getPhalconDb()->execute(
            sprintf("CREATE TABLE %s (id SERIAL PRIMARY KEY, t TEXT DEFAULT E'e\\u0301')", self::TABLE)
        );
        $this->getPhalconDb()->execute(sprintf("COMMENT ON COLUMN %s.t IS E'A\\u030A'", self::TABLE));
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertStringNotContainsString('COMMENT ON', $output);
    }

    public function testRunOfTheGeneratedFileChangesNoColumn(): void
    {
        $this->createTable();
        $this->generate(__FUNCTION__);

        $output = $this->runMigration(__FUNCTION__);

        $this->assertStringNotContainsString('ALTER TABLE', $output);
        $this->assertStringNotContainsString('COMMENT ON', $output);
    }

    /**
     * The comment of the column "t", from the server
     */
    private function comment(): ?string
    {
        $row = $this->getPhalconDb()->fetchOne(
            sprintf(
                "SELECT col_description(a.attrelid, a.attnum) AS comment
                 FROM pg_catalog.pg_attribute a
                 WHERE a.attrelid = '%s.%s'::regclass AND a.attname = 't'",
                $this->getDefaultSchema(),
                self::TABLE
            )
        );

        return $row['comment'];
    }

    private function createTable(): void
    {
        $this->getPhalconDb()->execute(
            sprintf(
                <<<'SQL'
                CREATE TABLE %s (
                    id SERIAL PRIMARY KEY,
                    t  TEXT DEFAULT E'a\nb\tc\x1Ad',
                    s  TEXT DEFAULT E'x  \ny',
                    k  INTEGER DEFAULT CASE WHEN true THEN 1 ELSE 2 END,
                    p  TEXT DEFAULT 'plain'
                )
                SQL,
                self::TABLE
            )
        );
        $this->getPhalconDb()->execute(
            sprintf("COMMENT ON COLUMN %s.t IS E'line 1\\nline 2\\tend'", self::TABLE)
        );
    }

    /**
     * The default of each column, from the server. PostgreSQL shows the CASE default with new
     * lines.
     */
    private function describeTable(): array
    {
        return $this->getPhalconDb()->fetchAll(
            sprintf(
                "SELECT column_name AS name, column_default AS def
                 FROM information_schema.columns
                 WHERE table_schema = '%s' AND table_name = '%s'
                 ORDER BY ordinal_position",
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
