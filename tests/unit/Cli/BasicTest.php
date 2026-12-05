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

use Phalcon\Migrations\Tests\AbstractCliTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_put_contents;
use function mkdir;
use function var_export;

final class BasicTest extends AbstractCliTestCase
{
    public static function helpArgumentsDataProvider(): array
    {
        return [
            ['help'],
            ['--help'],
            ['h'],
            ['?'],
            [null],
        ];
    }

    public function testErrorOfAMissingConfigHasTheRuntimePrefix(): void
    {
        $dir = $this->getOutputDir('cli-missing-config');

        $this->runCommand('php bin/phalcon-migrations run --config=' . $dir . '/missing.php');

        $this->assertInOutput("Runtime Error: Can't locate the configuration file.");
        $this->assertExitCode(1);
    }

    public function testErrorOfAnInvalidArgumentHasTheErrorPrefix(): void
    {
        // The action is checked after the config is read
        $this->runCommand('php bin/phalcon-migrations nope --config=tests/_data/cli/migrations.php');

        // Two spaces come before the prefix: "Exception Error: " does not match
        $this->assertOutputMatches('/  Error: Unknown action\. Use help, h or \? to see all available commands/');
        $this->assertExitCode(1);
    }

    public function testErrorOfTheDatabaseHasTheDbPrefix(): void
    {
        $dir = $this->getOutputDir('cli-db-error');
        mkdir($dir . '/migrations');
        $config = [
            'database'    => ['adapter' => 'sqlite', 'dbname' => $dir . '/missing/db.sqlite'],
            'application' => ['log-in-db' => true, 'migrations' => $dir . '/migrations'],
        ];
        file_put_contents($dir . '/config.php', '<?php return ' . var_export($config, true) . ';');

        $this->runCommand('php bin/phalcon-migrations run --config=' . $dir . '/config.php');

        $this->assertInOutput('DB Error: ');
        $this->assertExitCode(1);
    }

    public function testRunCommand(): void
    {
        $this->runCommand('php bin/phalcon-migrations');

        $this->assertInOutput('Phalcon Migrations');
        $this->assertInOutput('Help');
        $this->assertExitCode(0);
    }

    #[DataProvider('helpArgumentsDataProvider')]
    public function testRunHelp(string|null $argument): void
    {
        $command = 'php bin/phalcon-migrations' . ($argument !== null ? ' ' . $argument : '');

        $this->runCommand($command);

        $this->assertInOutput('Phalcon Migrations');
        $this->assertInOutput('Help');
        $this->assertExitCode(0);
    }
}
