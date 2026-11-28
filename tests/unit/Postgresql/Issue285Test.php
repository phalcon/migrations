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
use Phalcon\Migrations\Version\ItemCollection;

use function array_keys;
use function file_put_contents;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function sprintf;

/**
 * A renamed column with a default: the rename comes before the other changes
 * of the column, which use the new name.
 *
 * @see https://github.com/phalcon/migrations/issues/285
 */
final class Issue285Test extends AbstractPostgresqlTestCase
{
    public function testRunRenamesAColumnWithADefault(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        $migrations = $this->getOutputDir('issue-285-pg');
        $this->writeFile($migrations, '1.0.0', 'b');
        $this->writeFile($migrations, '1.0.1', 'c');

        $this->runMigrations('1.0.0', $migrations);
        $this->insertRow('issue_285', [1, 'kept'], ['id', 'b']);
        $this->runMigrations(null, $migrations);

        $columns = $this->getPhalconDb()->listColumns($this->getDefaultSchema(), 'issue_285');
        $this->assertSame(['id', 'c'], array_keys($columns));
        $this->assertSame('x', $columns['c']->getDefault());
        $row = $this->getPhalconDb()->fetchOne(
            sprintf('SELECT c FROM "%s"."issue_285"', $this->getDefaultSchema())
        );
        $this->assertSame('kept', $row['c'] ?? null);
    }

    private function runMigrations(?string $version, string $migrations): void
    {
        ob_start();
        try {
            Migrations::run([
                'config'         => static::getMigrationsConfig(),
                'log-table'      => 'issue_285_log',
                'migrationsDir'  => [$migrations],
                'migrationsInDb' => true,
                'version'        => $version,
            ]);
        } finally {
            ob_end_clean();
            Migrations::resetStorage();
        }
    }

    /**
     * A version with the columns id and $column (a text with a default)
     */
    private function writeFile(string $migrations, string $version, string $column): void
    {
        mkdir($migrations . '/' . $version, 0755, true);
        file_put_contents(
            $migrations . '/' . $version . '/issue_285.php',
            <<<PHP
<?php

use Phalcon\\Migrations\\Db\\Column;
use Phalcon\\Migrations\\Mvc\\Model\\Migration;

return new class extends Migration {
    public function morph(): void
    {
        \$this->morphTable('issue_285', [
            'columns' => [
                new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
                new Column('$column', [
                    'type'    => Column::TYPE_VARCHAR,
                    'size'    => 10,
                    'default' => 'x',
                    'after'   => 'id',
                ]),
            ],
        ]);
    }
};
PHP
        );
    }
}
