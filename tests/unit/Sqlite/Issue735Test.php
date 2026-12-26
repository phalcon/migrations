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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function array_map;
use function basename;
use function glob;
use function ob_get_clean;
use function ob_start;

/**
 * The spaces around a name in an export-data-from-tables array are not a part of the name
 *
 * @see https://github.com/phalcon/migrations/issues/735
 */
final class Issue735Test extends AbstractSqliteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['123', 'a,b', 'roles', 'users'] as $table) {
            $this->getPhalconDb()->execute('CREATE TABLE "' . $table . '" ("id" INTEGER)');
            $this->getPhalconDb()->execute('INSERT INTO "' . $table . '" VALUES (1)');
        }
    }

    /**
     * The list has a name, but no table: no data, and always a new version
     */
    public function testGenerateKeepsANameOfSpacesInTheList(): void
    {
        $dir = $this->getOutputDir('issue-735');

        $this->generate($dir, ['  '], '@');
        $this->generate($dir, ['  '], '@');

        $this->assertSame(['1.0.0', '1.0.1'], array_map(basename(...), (array) glob($dir . '/*')));
        $this->assertSame([], glob($dir . '/*/*.dat'));
    }

    /**
     * An empty item of a YAML list is null, and a name of digits is an integer
     *
     * @param list<int|string|null> $exportTables
     * @param list<string>          $dataFiles
     */
    #[TestWith([['users ', "\troles\n"], ['roles.dat', 'users.dat']])]
    #[TestWith([['users ', "\troles\n"], ['roles.dat', 'users.dat'], '123,roles,users'])]
    #[TestWith([['users ', "\troles\n"], ['users.dat'], 'us*'])]
    #[TestWith([[null, 123, ' '], ['123.dat']])]
    #[TestWith([[' 123'], ['123.dat']])]
    #[TestWith([[' a,b '], ['a,b.dat']])]
    #[TestWith([['users, roles'], []])]
    public function testGenerateTrimsTheNames(array $exportTables, array $dataFiles, string $tableName = '@'): void
    {
        $dir = $this->getOutputDir('issue-735');

        $this->generate($dir, $exportTables, $tableName);

        $this->assertSame($dataFiles, array_map(basename(...), (array) glob($dir . '/1.0.0/*.dat')));
    }

    /**
     * @param list<int|string|null> $exportTables
     */
    private function generate(string $dir, array $exportTables, string $tableName): void
    {
        ob_start();
        try {
            Migrations::generate([
                'config'               => static::getMigrationsConfig(),
                'exportDataFromTables' => $exportTables,
                'migrationsDir'        => $dir,
                'tableName'            => $tableName,
            ]);
        } finally {
            ob_get_clean();
        }
    }
}
