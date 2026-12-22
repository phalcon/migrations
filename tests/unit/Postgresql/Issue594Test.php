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
use function array_keys;
use function file_put_contents;
use function implode;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function substr_count;
use function var_export;

/**
 * The time function in a default on PostgreSQL: another form of the same function changes no
 * column, and a change of the function or of the precision changes the column
 *
 * @see https://github.com/phalcon/migrations/issues/594
 */
final class Issue594Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-594';
    private const TABLE = 'issue_594';

    /**
     * A real change of the form (NOW() to CURRENT_TIMESTAMP(3) or to CURRENT_TIMESTAMP) still sends
     * one statement for each column
     */
    public function testRunOfAChangedFormChangesTheColumn(): void
    {
        $output = $this->runVersions(
            $this->fileCode([
                $this->column('ts', 'Column::TYPE_TIMESTAMP', 'NOW()'),
                $this->column('ts2', 'Column::TYPE_TIMESTAMP', 'NOW()'),
            ]),
            $this->fileCode([
                $this->column('ts', 'Column::TYPE_TIMESTAMP', 'CURRENT_TIMESTAMP(3)'),
                $this->column('ts2', 'Column::TYPE_TIMESTAMP', 'CURRENT_TIMESTAMP'),
            ])
        );

        $this->assertSame(2, substr_count($output, 'ALTER COLUMN'));
        $this->assertSame(['ts' => 'CURRENT_TIMESTAMP(3)', 'ts2' => 'CURRENT_TIMESTAMP'], $this->defaults());
    }

    public function testRunOfTheSameFileChangesNoColumn(): void
    {
        // Each form in the file, and the form that PostgreSQL shows
        $forms = [
            'NOW()'                => 'now()',
            'now()'                => 'now()',
            'NoW()'                => 'now()',
            'CURRENT_TIMESTAMP'    => 'CURRENT_TIMESTAMP',
            'current_timestamp'    => 'CURRENT_TIMESTAMP',
            'Current_Timestamp'    => 'CURRENT_TIMESTAMP',
            'CURRENT_TIMESTAMP()'  => 'CURRENT_TIMESTAMP',
            'current_timestamp()'  => 'CURRENT_TIMESTAMP',
            'CURRENT_TIMESTAMP(0)' => 'CURRENT_TIMESTAMP(0)',
            'current_timestamp(3)' => 'CURRENT_TIMESTAMP(3)',
            'Current_Timestamp(3)' => 'CURRENT_TIMESTAMP(3)',
        ];
        $types = [
            'ts' => 'Column::TYPE_TIMESTAMP',
            'd'  => 'Column::TYPE_DATE',
            'tm' => 'Column::TYPE_TIME',
            'tx' => 'Column::TYPE_TEXT',
            'vc' => 'Column::TYPE_VARCHAR',
        ];

        $columns  = [];
        $expected = [];
        foreach ($types as $prefix => $type) {
            foreach (array_keys($forms) as $index => $form) {
                $name            = $prefix . '_' . $index;
                $columns[]       = $this->column($name, $type, $form);
                $expected[$name] = $forms[$form];
            }
        }

        $code   = $this->fileCode($columns);
        $output = $this->runVersions($code, $code);

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER COLUMN', $output);
        // Each column has the function, not a text, as its default
        $this->assertSame($expected, $this->defaults());
    }

    /**
     * The PHP code of one column of the file, with the default
     */
    private function column(string $name, string $type, string $default): string
    {
        return sprintf(
            "                new Column(\n"
            . "                    '%s',\n"
            . "                    [\n"
            . "                        'type' => %s,\n"
            . "                        'default' => %s,\n"
            . "                    ]\n"
            . '                ),',
            $name,
            $type,
            var_export($default, true)
        );
    }

    /**
     * The default of each column of the table, as PostgreSQL shows it, in the order of the columns
     *
     * @return array<string, string|null>
     */
    private function defaults(): array
    {
        $rows = $this->getPhalconDb()->fetchAll(
            'SELECT column_name, column_default FROM information_schema.columns'
            . ' WHERE table_schema = current_schema() AND table_name = \'' . self::TABLE . '\''
            . ' ORDER BY ordinal_position'
        );

        return array_column($rows, 'column_default', 'column_name');
    }

    /**
     * The code of the migration file of the table with the columns
     *
     * @param string[] $columns
     */
    private function fileCode(array $columns): string
    {
        return sprintf(
            <<<'PHP'
<?php

declare(strict_types=1);

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public const TABLE_NAME = '%s';

    public function morph(): void
    {
        $this->morphTable(self::TABLE_NAME, [
            'columns' => [
%s
            ],
            'indexes' => [],
            'references' => [],
        ]);
    }

    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
PHP,
            self::TABLE,
            implode("\n", $columns)
        );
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

    /**
     * Runs the file of the version 1.0.0, then the file of the version 1.0.1. Gives the output.
     */
    private function runVersions(string $first, string $second): string
    {
        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0', 0755, true);
        mkdir($dir . '/1.0.1', 0755, true);
        file_put_contents($dir . '/1.0.0/' . self::TABLE . '.php', $first);
        file_put_contents($dir . '/1.0.1/' . self::TABLE . '.php', $second);

        return $this->runMigration(self::DIR);
    }
}
