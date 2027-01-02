<?php

/**
 * This file is part of the Phalcon Developer Tools.
 *
 * (c) Phalcon Team <team@phalcon.io>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phalcon\Migrations\Console\Commands;

use Exception;
use Phalcon\Cop\Parser;
use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Exception\CleanNeedsForce;
use Phalcon\Migrations\Exception\ConfigFileNotValid;
use Phalcon\Migrations\Exception\ConfigFormatNotSupported;
use Phalcon\Migrations\Exception\ConfigNotFound;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\RemovedCliOption;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Exception\UnknownAction;
use Phalcon\Migrations\Exception\YamlExtensionNotLoaded;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Utils\Config;

use function array_map;
use function explode;
use function file_exists;
use function file_get_contents;
use function function_exists;
use function in_array;
use function is_array;
use function is_file;
use function json_decode;
use function parse_ini_file;
use function pathinfo;
use function preg_match;
use function realpath;
use function str_repeat;
use function strlen;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;
use function yaml_parse_file;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use const PHP_OS;

/**
 * Migration Command
 *
 * Generates/Run a migration
 */
class Migration implements CommandsInterface
{
    use BooleanOptionTrait;
    use ValueOptionTrait;

    final public function __construct(protected Parser $parser)
    {
    }

    /**
     * Print Help information
     */
    public function getHelp(): void
    {
        print Color::head('Help:') . PHP_EOL;
        print Color::colorize('  Generates/Run a Migration') . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Generate a Migration') . PHP_EOL;
        print Color::colorize('  migration generate', Color::FG_GREEN) . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Run a Migration') . PHP_EOL;
        print Color::colorize('  migration run', Color::FG_GREEN) . PHP_EOL . PHP_EOL;

        print Color::head('Usage: List all available migrations') . PHP_EOL;
        print Color::colorize('  migration list', Color::FG_GREEN) . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Print the SQL of the schema of the migration files at a version') . PHP_EOL;
        print Color::colorize('  migration export [--version=<version>] [--table=<names>]', Color::FG_GREEN)
            . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Drop the tables, or delete their data (not the log table)') . PHP_EOL;
        print Color::colorize('  migration clean --force [--table=<names>] [--data-only]', Color::FG_GREEN)
            . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Copy the file log into the empty log table of the database') . PHP_EOL;
        print Color::colorize('  migration import-log [--log-path=<file>] [--log-table=<name>]', Color::FG_GREEN)
            . PHP_EOL . PHP_EOL;

        print Color::head('Usage: Update migration files to Phalcon\Migrations\Db namespace') . PHP_EOL;
        print Color::colorize('  migration migrate-files --migrations=<path>', Color::FG_GREEN) . PHP_EOL . PHP_EOL;

        print Color::head('Arguments:') . PHP_EOL;
        print Color::colorize('  help', Color::FG_GREEN);
        print Color::colorize("\tShows this help text") . PHP_EOL . PHP_EOL;

        $this->printParameters($this->getPossibleParams());

        print PHP_EOL . Color::colorize(
            '  A boolean option takes =false to turn off a value of the config file, '
            . 'for example --log-in-db=false.'
        ) . PHP_EOL;
    }

    public function getPossibleParams(): array
    {
        return [
            'config=s'                  => 'Configuration file',
            'migrations=s'              => 'Migrations directory. Use comma ' .
                'separated string to specify multiple directories',
            'directory=s'               => 'Directory where the project was created',
            'table=s'                   => 'Table to migrate. Table name or table ' .
                'prefix with asterisk. Default: all',
            'version=s'                 => 'Version to migrate',
            'descr=s'                   => 'Migration description (used for ' .
                'timestamp based migration)',
            'data=s'                    => 'Export data [always|oncreate] (Import ' .
                'data when run migration)',
            'truncate'                  => 'Empty each table before its data is ' .
                'imported (Running only)',
            'export-data-from-tables=s' => 'Export data from specific tables, use ' .
                'comma separated string.',
            'force'                     => 'Forces to overwrite existing migrations, ' .
                'or confirms the clean action',
            'data-only'                 => 'Delete the data and keep the tables (clean only)',
            'ts-based'                  => 'Timestamp based migration version',
            'log-in-db'                 => 'Keep migrations log in the database ' .
                'table (the default). --log-in-db=false keeps it in a file',
            'log-path=s'                => 'Path of the migrations log file. With the ' .
                'database log, run reads it when the log table is empty. ' .
                'Default: .phalcon/migration-version',
            'log-table=s'               => 'Name of the migrations log table ' .
                '(database log only). Default: phalcon_migrations',
            'dry'                       => 'Attempt requested operation without ' .
                'making changes to system (Generating and running only)',
            'verbose'                   => 'Output of debugging information ' .
                'during operation (Generating and running only)',
            'no-auto-increment'         => 'Disable auto increment (Generating only)',
            'skip-ref-schema'           => 'Leave out the schema of the referenced ' .
                'table in the foreign keys (Generating only)',
            'skip-foreign-checks'       => 'Turn off the foreign key checks during ' .
                'the migration, MySQL and PostgreSQL (Running only)',
            'skip-transaction'          => 'Run each version with no transaction, ' .
                'PostgreSQL and SQLite (Running only)',
            'skip-lock'                 => 'Take no run lock: a second run on the database ' .
                'does not stop (Running only)',
            'lock-wait=s'               => 'Seconds to wait for the run lock of another run. ' .
                'Default: 0, stop at once (Running only)',
            'namespace=s'               => 'Namespace of the generated migration classes (Generating only)',
            'dry-run'                   => 'Preview changes without writing (migrate-files only)',
            'help'                      => 'Shows this help [optional]',
        ];
    }

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     * @throws Exception
     */
    public function run(): void
    {
        $action = $this->parser->get(0);

        if ($action === 'migrate-files') {
            (new MigrateFiles($this->parser))->run();

            return;
        }

        if (in_array($action, [null, 'help', 'h', '?'], true) || $this->needsHelp()) {
            $this->getHelp();

            return;
        }

        // The old name of #82, removed in 6.0
        if ($this->parser->has('exportDataFromTables')) {
            throw new RemovedCliOption('exportDataFromTables', 'export-data-from-tables');
        }

        // Only generate and run have --dry: for clean, this suggestion is a loss of data
        $this->checkNames(['dry-run' => in_array($action, ['generate', 'run'], true) ? 'dry' : null]);
        $this->checkValues();

        $resolved = realpath($this->parser->get('directory', ''));
        $path     = ($resolved !== false ? $resolved : '') . DIRECTORY_SEPARATOR;
        if ($this->parser->has('config')) {
            $configFile = (string) $this->parser->get('config');
            $config     = $this->loadConfig($this->isAbsolutePath($configFile) ? $configFile : $path . $configFile);
        } else {
            $config = $this->getConfig($path);
        }
        // Multiple dir
        $migrationsDir = [];
        if ($this->parser->has('migrations')) {
            $migrationsDir = explode(',', $this->parser->get('migrations'));
        } elseif ($config->migrationsDir !== null) {
            $migrationsDir = explode(',', $config->migrationsDir);
        }

        if (!empty($migrationsDir)) {
            foreach ($migrationsDir as $id => $dir) {
                if (!$this->isAbsolutePath($dir)) {
                    $migrationsDir[$id] = $path . $dir;
                }
            }
        } elseif (file_exists($path . 'app')) {
            $migrationsDir[] = $path . 'app/migrations';
        } elseif (file_exists($path . 'apps')) {
            $migrationsDir[] = $path . 'apps/migrations';
        } else {
            $migrationsDir[] = $path . 'migrations';
        }

        /**
         * Keep the migrations log in the database: the "log-in-db" option or
         * config key of the "application" block. The CLI wins over the config.
         */
        $migrationsInDb = $this->flag('log-in-db', $config->logInDb);

        /**
         * Timestamp versions in place of dotted versions: the "ts-based"
         * option or config key of the "application" block. The CLI wins over
         * the config.
         */
        $migrationsTsBased = $this->flag('ts-based', $config->migrationsTsBased);

        $noAutoIncrement   = $this->flag('no-auto-increment', $config->noAutoIncrement);
        $skipRefSchema     = $this->flag('skip-ref-schema', $config->skipRefSchema);
        $skipForeignChecks = $this->flag('skip-foreign-checks', $config->skipForeignChecks);
        $skipTransaction   = $this->flag('skip-transaction', $config->skipTransaction);
        $truncate          = $this->flag('truncate', $config->truncate);

        $descr      = $this->parser->get('descr') ?? $config->descr;
        $tableName  = $this->parser->get('table', '@');
        $logOptions = $this->logOptions($config, $path);

        switch ($action) {
            case 'generate':
                Migrations::generate([
                    'tableName'            => $tableName,
                    'exportData'           => $this->parser->get('data'),
                    'exportDataFromTables' => $this->exportFromTables($config),
                    'migrationsDir'        => $migrationsDir,
                    'version'              => $this->parser->get('version'),
                    'force'                => $this->flag('force'),
                    'tsBased'              => $migrationsTsBased,
                    'noAutoIncrement'      => $noAutoIncrement,
                    'config'               => $config,
                    'descr'                => $descr,
                    'dry'                  => $this->flag('dry'),
                    'verbose'              => $this->flag('verbose'),
                    'skip-ref-schema'      => $skipRefSchema,
                    'namespace'            => $this->parser->get('namespace') ?? $config->namespace,
                    ...$logOptions,
                ]);
                break;
            case 'run':
                Migrations::run([
                    'directory'           => $path,
                    'dry'                 => $this->flag('dry'),
                    'tableName'           => $tableName,
                    'migrationsDir'       => $migrationsDir,
                    'force'               => $this->flag('force'),
                    'tsBased'             => $migrationsTsBased,
                    'config'              => $config,
                    'version'             => $this->parser->get('version'),
                    'verbose'             => $this->flag('verbose'),
                    'skip-foreign-checks' => $skipForeignChecks,
                    'skip-transaction'    => $skipTransaction,
                    'skip-lock'           => $this->flag('skip-lock', $config->skipLock),
                    'lock-wait'           => $this->parser->get('lock-wait') ?? $config->lockWait,
                    'truncate'            => $truncate,
                    'migrationsInDb'      => $migrationsInDb,
                    ...$logOptions,
                ]);
                break;
            case 'clean':
                if (!$this->flag('force')) {
                    throw new CleanNeedsForce();
                }

                Migrations::clean([
                    'config'         => $config,
                    'data-only'      => $this->flag('data-only'),
                    'directory'      => $path,
                    'tableName'      => $tableName,
                    'migrationsInDb' => $migrationsInDb,
                    ...$logOptions,
                ]);
                break;
            case 'export':
                Migrations::export([
                    'config'        => $config,
                    'migrationsDir' => $migrationsDir,
                    'tableName'     => $tableName,
                    'tsBased'       => $migrationsTsBased,
                    'version'       => $this->parser->get('version'),
                ]);
                break;
            case 'import-log':
                Migrations::importLog([
                    'config'    => $config,
                    'directory' => $path,
                    ...$logOptions,
                ]);
                break;
            case 'list':
                Migrations::listAll([
                    'directory'      => $path,
                    'tableName'      => $tableName,
                    'migrationsDir'  => $migrationsDir,
                    'force'          => $this->flag('force'),
                    'tsBased'        => $migrationsTsBased,
                    'config'         => $config,
                    'version'        => $this->parser->get('version'),
                    'migrationsInDb' => $migrationsInDb,
                    ...$logOptions,
                ]);
                break;

            default:
                throw new UnknownAction();
        }
    }

    protected function exportFromTables(Config $config): array
    {
        if ($this->parser->has('export-data-from-tables')) {
            return array_map('trim', explode(',', $this->parser->get('export-data-from-tables')));
        }

        return $config->exportDataFromTables;
    }

    /**
     * @param string $path Config path
     *
     * @return Config
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    protected function getConfig(string $path): Config
    {
        foreach (['app/config/', 'config/'] as $configPath) {
            foreach (['ini', 'php', 'json', 'yaml', 'yml'] as $extension) {
                $configFilePath = $path . $configPath . 'config.' . $extension;
                if (file_exists($configFilePath)) {
                    return $this->loadConfig($configFilePath);
                }
            }
        }

        throw new ConfigNotFound();
    }

    /**
     * Check if a path is absolute
     */
    protected function isAbsolutePath(string $path): bool
    {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            if (preg_match('/^[A-Z]:\\\\/', $path)) {
                return true;
            }
        } else {
            if (substr($path, 0, 1) == DIRECTORY_SEPARATOR) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determines correct adapter by file name
     * and load config
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    protected function loadConfig(string $fileName): Config
    {
        if (!is_file($fileName)) {
            throw new ConfigNotFound();
        }

        $pathInfo = pathinfo($fileName);

        if (!isset($pathInfo['extension'])) {
            throw new ConfigFormatNotSupported($fileName);
        }

        $extension = strtolower(trim($pathInfo['extension']));

        switch ($extension) {
            case 'php':
                $format = 'PHP';
                $data   = include $fileName;
                break;

            case 'ini':
                $format = 'INI';
                // A file that is not valid gives a PHP warning: the error below tells the same
                $data = @parse_ini_file($fileName, true);
                break;

            case 'json':
                $format = 'JSON';
                $data   = json_decode((string) file_get_contents($fileName), true);
                break;

            case 'yaml':
            case 'yml':
                if (!function_exists('yaml_parse_file')) {
                    throw new YamlExtensionNotLoaded($fileName);
                }

                $format = 'YAML';
                // A file that is not valid gives a PHP warning: the error below tells the same
                $data = @yaml_parse_file($fileName);
                break;

            default:
                throw new ConfigFormatNotSupported($fileName);
        }

        if (!is_array($data)) {
            throw new ConfigFileNotValid($fileName, $format);
        }

        return Config::fromArray($data);
    }

    /**
     * The options of the migrations log. The CLI options win over the config.
     * A relative log path starts in the project directory.
     */
    protected function logOptions(Config $config, string $path): array
    {
        $logPath = (string) ($this->parser->get('log-path') ?? $config->logPath ?? '');
        if ($logPath !== '' && !$this->isAbsolutePath($logPath)) {
            $logPath = $path . $logPath;
        }

        return [
            'log-path'  => $logPath !== '' ? $logPath : null,
            'log-table' => $this->parser->get('log-table') ?? $config->logTable,
        ];
    }

    /**
     * Prints the available options in the script
     */
    protected function printParameters(array $parameters): void
    {
        $length = 0;
        foreach ($parameters as $parameter => $_) {
            if ($length == 0) {
                $length = strlen($parameter);
            }

            if (strlen($parameter) > $length) {
                $length = strlen($parameter);
            }
        }

        print Color::head('Options:') . PHP_EOL;
        foreach ($parameters as $parameter => $description) {
            print Color::colorize(
                ' --'
                . $parameter
                . str_repeat(' ', $length - strlen($parameter)),
                Color::FG_GREEN
            );
            print Color::colorize('    ' . $description) . PHP_EOL;
        }
    }
}
