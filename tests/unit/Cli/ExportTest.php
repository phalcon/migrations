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

namespace Phalcon\Migrations\Tests\Unit\Cli;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Tests\AbstractCliTestCase;

/**
 * @see https://github.com/phalcon/migrations/issues/273
 */
final class ExportTest extends AbstractCliTestCase
{
    private string $configPath = 'tests/_data/cli/migrations.php';

    public function testErrorGoesToStderr(): void
    {
        [$stdout, $stderr] = $this->runCommandSplit(
            'php bin/phalcon-migrations list --directory=' . $this->getOutputDir()
        );

        $this->assertSame('', $stdout);
        $this->assertStringContainsString("Can't locate the configuration file.", $stderr);
        $this->assertExitCode(1);
    }

    public function testExportPrintsOnlyTheSql(): void
    {
        $this->getPhalconDb()->createTable('cli_export_test', '', [
            'columns' => [
                new Column('id', [
                    'type'    => Column::TYPE_INTEGER,
                    'notNull' => true,
                ]),
            ],
        ]);

        $this->runCommand(
            'php bin/phalcon-migrations generate --table=cli_export_test --config=' . $this->configPath
        );
        $this->assertExitCode(0);

        [$stdout, $stderr] = $this->runCommandSplit(
            'php bin/phalcon-migrations export --table=cli_export_test --config=' . $this->configPath
        );

        $this->assertStringStartsWith('CREATE TABLE `cli_export_test` (', $stdout);
        $this->assertStringNotContainsString('Phalcon Migrations', $stdout);
        $this->assertStringContainsString('Phalcon Migrations', $stderr);
        $this->assertExitCode(0);
    }
}
