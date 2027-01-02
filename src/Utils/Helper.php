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

namespace Phalcon\Migrations\Utils;

use Phalcon\Migrations\Console\Color;
use Phalcon\Migrations\Exception\CannotWriteDirectory;
use Phalcon\Migrations\Exception\MigrationsDirectoryNotDefined;
use Phalcon\Migrations\Exception\VersionAlreadyExists;
use Phalcon\Migrations\Version\ItemInterface;

use function count;
use function dirname;
use function fclose;
use function fgets;
use function file_exists;
use function fopen;
use function fwrite;
use function is_array;
use function is_writable;
use function levenshtein;
use function mkdir;
use function rtrim;
use function str_replace;
use function strtolower;

use const DIRECTORY_SEPARATOR;
use const PHP_EOL;
use const STDOUT;

class Helper
{
    /**
     * The known name 2 changes or fewer from the name, when the case of the letters, '-' and '_' do
     * not count. On a tie, the first known name.
     *
     * @param array<string, ?string> $known The name to compare, and the name to give for it: an old name
     *                                      gives its new name, or null
     */
    public static function nearest(string $name, array $known): ?string
    {
        $normal   = static fn (string $text): string => str_replace(['-', '_'], '', strtolower($text));
        $nearest  = null;
        $distance = 3;
        foreach ($known as $from => $to) {
            $changes = levenshtein($normal($name), $normal($from));
            if ($changes < $distance) {
                $nearest  = $to;
                $distance = $changes;
            }
        }

        return $nearest;
    }

    public function getMigrationsDir($migrationsDirs)
    {
        if (is_array($migrationsDirs)) {
            if (count($migrationsDirs) > 1) {
                $question = 'Which migrations path would you like to use?' . PHP_EOL;
                foreach ($migrationsDirs as $id => $dir) {
                    $question .= " [{$id}] $dir" . PHP_EOL;
                }

                fwrite(STDOUT, Color::info($question));
                $handle = fopen('php://stdin', 'r');
                $line   = (int) fgets($handle);
                if (!isset($migrationsDirs[$line])) {
                    echo "ABORTING!\n";
                    return false;
                }

                fclose($handle);
                $migrationsDir = $migrationsDirs[$line];
            } else {
                $migrationsDir = $migrationsDirs[0];
            }
        } else {
            $migrationsDir = $migrationsDirs;
        }

        if (!$migrationsDir) {
            throw new MigrationsDirectoryNotDefined();
        }

        if (!file_exists($migrationsDir)) {
            mkdir($migrationsDir, 0755, true);
        }

        return $migrationsDir;
    }

    public function getMigrationsPath(ItemInterface $versionItem, $migrationsDir, $verbose, $force): string
    {
        // Path to migration dir
        $migrationPath = rtrim($migrationsDir, '\\/') . DIRECTORY_SEPARATOR . $versionItem->getVersion();
        if (!file_exists($migrationPath)) {
            $dirIsWritable = is_writable(dirname($migrationPath));
            if (!$verbose && $dirIsWritable) {
                mkdir($migrationPath);
            } elseif (!$dirIsWritable) {
                throw new CannotWriteDirectory($migrationPath);
            }
        } elseif (!$force) {
            throw new VersionAlreadyExists($versionItem->getVersion());
        }

        return $migrationPath;
    }
}
