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
use function function_exists;
use function mkdir;
use function sprintf;
use function var_export;

final class BasicTest extends AbstractCliTestCase
{
    /**
     * The name and the content of a config file that is not valid, and the error of the CLI
     *
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function configFileErrorProvider(): array
    {
        $extensions = "  Error: The config file '%s' must have one of these extensions: php, ini, json, yaml, yml.";

        return [
            'no extension'      => ['config', '', $extensions],
            'another extension' => ['config.txt', '', $extensions],
            'PHP'               => [
                'config.php',
                '<?php return 1;',
                "Runtime Error: The config file '%s' is not valid PHP.",
            ],
            'INI'               => [
                'config.ini',
                '[database',
                "Runtime Error: The config file '%s' is not valid INI.",
            ],
            'JSON'              => [
                'config.json',
                '{"database":',
                "Runtime Error: The config file '%s' is not valid JSON.",
            ],
        ];
    }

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

    #[DataProvider('configFileErrorProvider')]
    public function testErrorOfAConfigFileNamesTheFile(string $name, string $content, string $message): void
    {
        $file = $this->getOutputDir('cli-config-file') . '/' . $name;
        file_put_contents($file, $content);

        $this->runCommand('php bin/phalcon-migrations run --config=' . $file);

        $this->assertInOutput(sprintf($message, $file));
        // parse_ini_file() gives a PHP warning for the INI file: the run does not show it
        $this->assertNotInOutput('Warning');
        $this->assertExitCode(1);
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

    public function testErrorOfAYamlConfigFileNamesTheFile(): void
    {
        if (!function_exists('yaml_parse_file')) {
            $this->markTestSkipped('The yaml extension is not loaded');
        }

        $file = $this->getOutputDir('cli-config-file') . '/config.yaml';
        file_put_contents($file, "database: [db\n");

        $this->runCommand('php bin/phalcon-migrations run --config=' . $file);

        $this->assertInOutput("Runtime Error: The config file '{$file}' is not valid YAML.");
        // yaml_parse_file() gives a PHP warning for this file: the run does not show it
        $this->assertNotInOutput('Warning');
        $this->assertExitCode(1);
    }

    /**
     * PHP with yaml_parse_file() disabled acts as PHP with no yaml extension
     */
    public function testErrorOfAYamlConfigFileWithNoYamlExtension(): void
    {
        $file = $this->getOutputDir('cli-config-file') . '/config.yaml';
        file_put_contents($file, "database:\n  adapter: sqlite\n");

        $this->runCommand(
            'php -d disable_functions=yaml_parse_file bin/phalcon-migrations run --config=' . $file
        );

        $this->assertInOutput(
            "Runtime Error: The config file '{$file}' is YAML. To read it, PHP needs the yaml extension."
        );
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
