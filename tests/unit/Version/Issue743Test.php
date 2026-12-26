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

use PDO;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;
use function file_get_contents;
use function file_put_contents;
use function ob_end_clean;
use function ob_start;

/**
 * A byte order mark in the file log is not a part of a version
 *
 * @see https://github.com/phalcon/migrations/issues/743
 */
final class Issue743Test extends AbstractTestCase
{
    private const MARK = "\xEF\xBB\xBF";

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
     * The text of the log, and its versions
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function logProvider(): array
    {
        return [
            'only the mark'           => [self::MARK, []],
            'one version'             => [self::MARK . '1.0.0', ['1.0.0']],
            'line ends of Windows'    => [self::MARK . "1.0.0\r\n1.0.1\r\n", ['1.0.0', '1.0.1']],
            'the log of a wrong run'  => ["1.0.0\n1.0.1\n" . self::MARK . '1.0.0', ['1.0.0', '1.0.1']],
            'a line that is not UTF-8' => [self::MARK . "1.0.0\n\xE9\n1.0.1", ['1.0.0', "\xE9", '1.0.1']],
            'two files with no break' => [self::MARK . '1.0.0' . self::MARK . '1.0.1', ['1.0.0', '1.0.1']],
        ];
    }

    public function testImportLogTakesTheVersionWithNoMark(): void
    {
        $dir = $this->getOutputDir('issue-743');
        file_put_contents($dir . '/log', self::MARK . '1.0.0');
        $options = [
            'config'         => Config::fromArray(['database' => ['adapter' => 'sqlite', 'dbname' => $dir . '/db']]),
            'log-path'       => $dir . '/log',
            'migrationsInDb' => true,
        ];
        (new PDO('sqlite:' . $dir . '/db'))->exec('CREATE TABLE items (id INTEGER)');

        ob_start();
        try {
            Migrations::importLog($options);
        } finally {
            ob_end_clean();
        }

        $this->assertSame(['1.0.0'], array_keys(Migrations::getCompletedVersions($options)));
    }

    #[DataProvider('logProvider')]
    public function testTheMarkIsNotAPartOfAVersion(string $log, array $expected): void
    {
        $file = $this->getOutputDir('issue-743') . '/log';
        file_put_contents($file, $log);
        $options = ['log-path' => $file, 'migrationsInDb' => false];

        $this->assertSame($expected, array_keys(Migrations::getCompletedVersions($options)));

        Migrations::addCurrentVersion($options, '1.0.2');

        $this->assertStringNotContainsString(self::MARK, (string) file_get_contents($file));
    }
}
