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

use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;
use function file_get_contents;
use function file_put_contents;
use function mkdir;
use function ob_get_clean;
use function ob_start;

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
    }

    protected function tearDown(): void
    {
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

    #[DataProvider('logProvider')]
    public function testGetCompletedVersions(string $log, array $expected): void
    {
        $file = $this->getOutputDir('issue-715') . '/log';
        file_put_contents($file, $log);

        $versions = Migrations::getCompletedVersions(['log-path' => $file, 'migrationsInDb' => false]);

        $this->assertSame($expected, array_keys($versions));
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
}
