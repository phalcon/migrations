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
use Phalcon\Migrations\Version\ItemCollection;

use function array_merge;
use function ob_end_clean;
use function ob_start;
use function restore_error_handler;
use function set_error_handler;

use const E_USER_DEPRECATED;

/**
 * The file log is the default in 4.x, and 5.0 uses the database log: a
 * deprecation notice when no setting chose the log.
 *
 * @see https://github.com/phalcon/migrations/issues/59
 */
final class Issue59Test extends AbstractTestCase
{
    private const NOTICE = 'The file log is the default in 4.x. 5.0 uses the database log. '
        . 'Set log-in-db (migrationsInDb in PHP) to true, then run import-log, '
        . 'or set it to false to keep the file log.';

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        Migrations::resetStorage();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->dir = $this->getOutputDir('issue-59');
    }

    protected function tearDown(): void
    {
        Migrations::resetStorage();
        parent::tearDown();
    }

    public function testChosenLogGivesNoNotice(): void
    {
        $migrations = $this->writeVersions('issue_59_chosen');

        $file = $this->deprecations(fn () => Migrations::run($this->options($migrations, ['migrationsInDb' => false])));
        Migrations::resetStorage();
        $db = $this->deprecations(fn () => Migrations::run($this->options($migrations, ['migrationsInDb' => true])));

        $this->assertSame([], $file);
        $this->assertSame([], $db);
    }

    public function testFileLogWithNoSettingGivesOneNotice(): void
    {
        $migrations = $this->writeVersions('issue_59_notice');

        $messages = $this->deprecations(fn () => Migrations::run($this->options($migrations)));

        $this->assertSame([self::NOTICE], $messages);
    }

    public function testListAndCleanGiveNotice(): void
    {
        $migrations = $this->writeVersions('issue_59_list');

        $list = $this->deprecations(
            fn () => Migrations::listAll($this->options($migrations, ['tsBased' => false]))
        );
        Migrations::resetStorage();
        $clean = $this->deprecations(fn () => Migrations::clean($this->options($migrations)));

        $this->assertSame([self::NOTICE], $list);
        $this->assertSame([self::NOTICE], $clean);
    }

    private function config(): Config
    {
        return Config::fromArray([
            'database' => [
                'adapter' => 'sqlite',
                'dbname'  => $this->dir . '/db.sqlite',
            ],
        ]);
    }

    /**
     * The E_USER_DEPRECATED messages of the call
     */
    private function deprecations(callable $run): array
    {
        $messages = [];
        set_error_handler(
            static function (int $level, string $message) use (&$messages): bool {
                if ($level !== E_USER_DEPRECATED) {
                    return false;
                }

                $messages[] = $message;

                return true;
            }
        );
        ob_start();
        try {
            $run();
        } finally {
            ob_end_clean();
            restore_error_handler();
        }

        return $messages;
    }

    /**
     * The options of a call, with the file log in the output folder
     */
    private function options(string $migrations, array $options = []): array
    {
        return array_merge([
            'config'        => $this->config(),
            'log-path'      => $this->dir . '/migration-version',
            'migrationsDir' => [$migrations],
        ], $options);
    }

    /**
     * Three versions of the table, and the folder of the versions
     */
    private function writeVersions(string $table): string
    {
        $migrations = $this->dir . '/migrations';
        $this->writeMigrationFile($migrations, '1.0.0', $table, ['id']);
        $this->writeMigrationFile($migrations, '1.0.1', $table, ['id', 'b']);
        $this->writeMigrationFile($migrations, '1.0.2', $table, ['id', 'b', 'c']);

        return $migrations;
    }
}
