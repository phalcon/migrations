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

use Phalcon\Migrations\Exception\FileExtensionNotValid;
use Phalcon\Migrations\Migrations;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use PHPUnit\Framework\Attributes\TestWith;

use function copy;
use function mkdir;
use function ob_end_clean;
use function ob_start;
use function rename;

/**
 * A migration file with the extension PHP never ran, but run wrote its version in the log
 *
 * @see https://github.com/phalcon/migrations/issues/761
 */
final class Issue761Test extends AbstractSqliteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = $this->getOutputDir('issue-761');
        $this->writeMigrationFile($this->dir, '1.0.0', 'users', ['id'], false);
    }

    public function testAFolderWithTheExtensionIsNotAMigrationFile(): void
    {
        mkdir($this->dir . '/1.0.0/old.PHP');

        $this->assertNull($this->stop(fn () => Migrations::run($this->options())));
        $this->assertTrue($this->getPhalconDb()->tableExists('users'));
    }

    public function testExportStops(): void
    {
        $file = $this->writeFileWithExtension('PHP');

        $this->assertSame(
            (new FileExtensionNotValid($file))->getMessage(),
            $this->stop(fn () => Migrations::export($this->options()))
        );
    }

    /**
     * Before the first version: the run makes no table and logs no version
     *
     * @param array<string, mixed> $options
     */
    #[TestWith(['PHP', []])]
    #[TestWith(['Php', []])]
    #[TestWith(['PHP', ['dry' => true]])]
    #[TestWith(['PHP', ['tableName' => 'users']])]
    #[TestWith(['PHP', ['tableName' => 'u*']])]
    #[TestWith(['PHP', ['version' => '1.0.0']])]
    public function testRunStopsBeforeAChange(string $extension, array $options): void
    {
        $file = $this->writeFileWithExtension($extension);

        $this->assertSame(
            (new FileExtensionNotValid($file))->getMessage(),
            $this->stop(fn () => Migrations::run($options + $this->options()))
        );
        $this->assertFalse($this->getPhalconDb()->tableExists('users'));
        $this->assertSame([], Migrations::getCompletedVersions($this->options()));
    }

    /**
     * The file did not run, so the user must know it. Also when the table has a second file.
     */
    public function testRunStopsForAVersionInTheLog(): void
    {
        $this->assertNull($this->stop(fn () => Migrations::run($this->options())));

        $file = $this->dir . '/1.0.0/users.PHP';
        copy($this->dir . '/1.0.0/users.php', $file);

        $this->assertSame(
            (new FileExtensionNotValid($file))->getMessage(),
            $this->stop(fn () => Migrations::run($this->options()))
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'config'         => static::getMigrationsConfig(),
            'migrationsDir'  => $this->dir,
            'migrationsInDb' => true,
        ];
    }

    /**
     * The message of the stop, or null
     */
    private function stop(callable $action): ?string
    {
        ob_start();
        try {
            $action();
        } catch (FileExtensionNotValid $exception) {
            return $exception->getMessage();
        } finally {
            ob_end_clean();
        }

        return null;
    }

    /**
     * In the second version, next to the file of the first one
     */
    private function writeFileWithExtension(string $extension): string
    {
        $file = $this->dir . '/1.0.1/users.' . $extension;
        rename($this->writeMigrationFile($this->dir, '1.0.1', 'users', ['id', 'name'], false), $file);

        return $file;
    }
}
