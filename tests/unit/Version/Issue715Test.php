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

namespace Phalcon\Migrations\Tests\Unit\Version;

use Phalcon\Migrations\Exception\CannotReadFile;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use Phalcon\Migrations\Version\ItemCollection;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;
use function chmod;
use function file_get_contents;
use function file_put_contents;
use function function_exists;
use function mkdir;
use function ob_get_clean;
use function ob_start;
use function posix_geteuid;
use function unlink;

/**
 * The file log after an edit by hand: the spaces of a line and an empty line do not count
 *
 * @see https://github.com/phalcon/migrations/issues/715
 */
final class Issue715Test extends AbstractTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
    }

    protected function tearDown(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
        Migrations::resetStorage();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function logProvider(): array
    {
        return [
            'spaces'                 => [" 1.0.0 \n1.0.1\t", ['1.0.0', '1.0.1']],
            'line ends of Windows'   => ["1.0.0\r\n1.0.1\r\n", ['1.0.0', '1.0.1']],
            'line ends with only \r' => ["1.0.0\r1.0.1\r", ['1.0.0', '1.0.1']],
            'empty lines'            => ["\n1.0.0\n\n1.0.1\n  \n", ['1.0.0', '1.0.1']],
            'only an empty line'     => ["\n", []],
            'empty file'             => ['', []],
        ];
    }

    public function testADeviceIsAnEmptyLog(): void
    {
        $options = ['log-path' => '/dev/null', 'migrationsInDb' => false];
        Migrations::addCurrentVersion($options, '1.0.0');

        $this->assertSame([], Migrations::getCompletedVersions($options));
    }

    public function testAFileThatGoesAwayStopsTheAction(): void
    {
        $options = ['log-path' => $this->getOutputDir('issue-715') . '/log', 'migrationsInDb' => false];
        Migrations::addCurrentVersion($options, '1.0.0');
        unlink($options['log-path']);

        $this->expectException(CannotReadFile::class);
        $this->expectExceptionMessage("Unable to read '{$options['log-path']}' file. No such file or directory");

        Migrations::addCurrentVersion($options, '1.0.1');
    }

    /**
     * The log is not empty, so a run must not start from the first version
     */
    public function testAFileThatPhpCannotReadStopsTheAction(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('The root user can read each file');
        }

        $file = $this->getOutputDir('issue-715') . '/log';
        file_put_contents($file, '1.0.0');
        chmod($file, 0200);

        $this->expectException(CannotReadFile::class);
        $this->expectExceptionMessage("Unable to read '$file' file. Permission denied");

        try {
            Migrations::addCurrentVersion(['log-path' => $file, 'migrationsInDb' => false], '1.0.1');
        } finally {
            chmod($file, 0644);
            $this->assertSame('1.0.0', file_get_contents($file));
        }
    }

    #[DataProvider('logProvider')]
    public function testGetCompletedVersions(string $log, array $expected): void
    {
        $file = $this->getOutputDir('issue-715') . '/log';
        file_put_contents($file, $log);

        $versions = Migrations::getCompletedVersions(['log-path' => $file, 'migrationsInDb' => false]);

        $this->assertSame($expected, array_keys($versions));
    }

    public function testGetCurrentVersionWithTimestamps(): void
    {
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);
        $file = $this->getOutputDir('issue-715') . '/log';
        file_put_contents($file, "1700000000000001_b \n1700000000000000");

        $version = Migrations::getCurrentVersion(['log-path' => $file, 'migrationsInDb' => false]);

        $this->assertSame('1700000000000001_b', $version->getVersion());
    }

    public function testRollbackRunsOnlyTheDownOfTheNewestVersion(): void
    {
        $dir = $this->getOutputDir('issue-715');
        foreach (['1.0.0', '1.0.1'] as $version) {
            mkdir($dir . '/migrations/' . $version, 0755, true);
            file_put_contents($dir . '/migrations/' . $version . '/table.php', <<<PHP
<?php

use Phalcon\Migrations\Mvc\Model\Migration;

return new class extends Migration {
    public function up(): void
    {
        echo 'up $version;';
    }

    public function down(): void
    {
        echo 'down $version;';
    }
};
PHP);
        }
        file_put_contents($dir . '/log', "1.0.0 \n1.0.1 \n\n");

        ob_start();
        try {
            Migrations::run([
                'config'         => Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => ':memory:']]),
                'log-path'       => $dir . '/log',
                'migrationsDir'  => $dir . '/migrations',
                'migrationsInDb' => false,
                'version'        => '1.0.0',
            ]);
        } finally {
            $output = (string) ob_get_clean();
        }

        $this->assertStringContainsString('down 1.0.1;', $output);
        $this->assertStringNotContainsString('up ', $output);
        $this->assertStringNotContainsString('Warning', $output);
        $this->assertSame('1.0.0', file_get_contents($dir . '/log'));
    }

    /**
     * The second call has another log-path and no reset: the write goes to the first file
     */
    public function testTheReadUsesTheFileOfTheWrite(): void
    {
        $dir = $this->getOutputDir('issue-715');
        file_put_contents($dir . '/second', '');
        Migrations::addCurrentVersion(['log-path' => $dir . '/first', 'migrationsInDb' => false], '1.0.0');
        Migrations::addCurrentVersion(['log-path' => $dir . '/second', 'migrationsInDb' => false], '1.0.1');

        $this->assertSame("1.0.0\n1.0.1", file_get_contents($dir . '/first'));
    }
}
