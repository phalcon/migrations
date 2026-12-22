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

use function count;
use function file_put_contents;
use function implode;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function var_export;

/**
 * A time-function default in another form: a run of the same file changes no column
 *
 * @see https://github.com/phalcon/migrations/issues/594
 */
final class Issue594Test extends AbstractPostgresqlTestCase
{
    private const DIR   = 'pg-594';
    private const TABLE = 'issue_594';

    public function testRunOfTheSameFileChangesNoColumn(): void
    {
        $forms = [
            'NOW()',
            'now()',
            'NoW()',
            'CURRENT_TIMESTAMP',
            'current_timestamp',
            'Current_Timestamp',
            'CURRENT_TIMESTAMP()',
            'current_timestamp()',
            'CURRENT_TIMESTAMP(0)',
            'current_timestamp(3)',
            'Current_Timestamp(3)',
        ];
        $types = [
            'ts' => 'Column::TYPE_TIMESTAMP',
            'd'  => 'Column::TYPE_DATE',
            'tm' => 'Column::TYPE_TIME',
            'tx' => 'Column::TYPE_TEXT',
            'vc' => 'Column::TYPE_VARCHAR',
        ];

        $columns = [];
        foreach ($types as $prefix => $type) {
            foreach ($forms as $index => $form) {
                $columns[] = sprintf(
                    "                new Column(\n"
                    . "                    '%s_%d',\n"
                    . "                    [\n"
                    . "                        'type' => %s,\n"
                    . "                        'default' => %s,\n"
                    . "                    ]\n"
                    . '                ),',
                    $prefix,
                    $index,
                    $type,
                    var_export($form, true)
                );
            }
        }

        $code = sprintf(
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

        $dir = $this->getOutputDir(self::DIR);
        mkdir($dir . '/1.0.0', 0755, true);
        mkdir($dir . '/1.0.1', 0755, true);
        file_put_contents($dir . '/1.0.0/' . self::TABLE . '.php', $code);
        file_put_contents($dir . '/1.0.1/' . self::TABLE . '.php', $code);

        $output = $this->runMigration(self::DIR);

        $this->assertStringContainsString('1.0.0 was successfully migrated', $output);
        $this->assertStringContainsString('1.0.1 was successfully migrated', $output);
        $this->assertStringNotContainsString('ALTER COLUMN', $output);
        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), self::TABLE);
        $this->assertCount(count($types) * count($forms), $columns);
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
