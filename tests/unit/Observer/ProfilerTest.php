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

namespace Phalcon\Migrations\Tests\Unit\Observer;

use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Observer\Profiler;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;

use function microtime;
use function ob_get_clean;
use function ob_start;
use function preg_match;

use const PHP_EOL;

final class ProfilerTest extends AbstractTestCase
{
    /**
     * The connection gives each query to the profiler: the SQL, then the end time and the duration
     */
    public function testConnectionPrintsTheSqlAndTheTimeOfAQuery(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => $this->getOutputDir('profiler') . '/db.sqlite'],
        ]));
        $connection->setProfiler(new Profiler());

        ob_start();
        $connection->execute('SELECT 1');
        $output = ob_get_clean();

        $pattern = '/^[0-9.E+-]+: SELECT 1  => [0-9.E+-]+ \(([0-9.E+-]+)\)\R$/';
        $this->assertMatchesRegularExpression($pattern, $output);

        // The duration is not negative: the connection gives the start time first
        preg_match($pattern, $output, $matches);
        $this->assertGreaterThanOrEqual(0.0, (float) $matches[1]);
    }

    public function testEndOutputsDuration(): void
    {
        $profiler  = new Profiler();
        $startTime = 1000.0;
        $endTime   = 1000.5;

        ob_start();
        $profiler->end($startTime, $endTime);
        $output = ob_get_clean();

        $this->assertSame('  => 1000.5 (0.5)' . PHP_EOL, $output);
    }

    public function testStartNormalizesWhitespaceInSql(): void
    {
        $profiler = new Profiler();

        ob_start();
        $profiler->start("SELECT\n\t1", 1.0);
        $output = ob_get_clean();

        $this->assertStringContainsString('SELECT  1', $output);
    }
    public function testStartOutputsTimestampAndSql(): void
    {
        $profiler  = new Profiler();
        $sql       = 'SELECT 1';
        $startTime = microtime(true);

        ob_start();
        $profiler->start($sql, $startTime);
        $output = ob_get_clean();

        $this->assertStringContainsString($sql, $output);
        $this->assertStringContainsString((string) $startTime, $output);
    }
}
