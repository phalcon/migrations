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

namespace Phalcon\Migrations\Tests\Unit\Console;

use Phalcon\Migrations\Console\OptionStack;
use Phalcon\Migrations\Exception\VersionAlreadyExists;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Version\IncrementalItem;
use Phalcon\Migrations\Version\ItemCollection;
use Phalcon\Migrations\Version\TimestampedItem;
use PHPUnit\Framework\Attributes\DataProvider;

use function file_put_contents;
use function mkdir;
use function restore_error_handler;
use function set_error_handler;

final class OptionStackTest extends AbstractTestCase
{
    /**
     * @see testSetDefaultOptionIfOptionDidntExist
     */
    public static function setDefaultOptionIfOptionDidntExistDataProvider(): array
    {
        return [
            ['test', 'foo-bar', 'bar'],
            ['test2', 'bar-foo', 'bar-foo'],
        ];
    }

    /**
     * @see testSetOptionAndGetOption11
     */
    public static function setOptionAndGetOption11DataProvider(): array
    {
        return [
            ['foo-bar', 'bar-foo', 'foo-bar'],
            [null, 'bar-foo', 'bar-foo'],
            ['', 'bar-foo', 'bar-foo'],
            // Only null and an empty text are no value (#759)
            ['0', 'bar-foo', '0'],
            [0, 'bar-foo', 0],
            [false, 'bar-foo', false],
        ];
    }

    public function testGetAndSetOptions(): void
    {
        $data = [
            'test'  => 'foo',
            'test2' => 'bar',
        ];

        $options = new OptionStack($data);

        $this->assertSame($data, $options->getOptions());
    }

    public function testGetPrefixOptionWithoutStarSuffixReturnsEmpty(): void
    {
        $options = new OptionStack();

        $this->assertSame('', $options->getPrefixOption('foo'));
    }

    public function testGetVersionNameGeneratingMigrationAutoReturnsFirstVersion(): void
    {
        $options = new OptionStack([
            'migrationsDir' => [],
        ]);

        $version = $options->getVersionNameGeneratingMigration();

        $this->assertInstanceOf(IncrementalItem::class, $version);
        $this->assertSame('1.0.0', $version->getVersion());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/243
     */
    public function testGetVersionNameGeneratingMigrationReadsAllFolders(): void
    {
        $first  = $this->getOutputDir('option-stack-first');
        $second = $this->getOutputDir('option-stack-second');
        mkdir($first . '/2.0.0');
        mkdir($second . '/1.0.0');

        // The newest version is in the first folder
        $options = new OptionStack([
            'migrationsDir' => [$first, $second],
        ]);

        $this->assertSame('2.0.1', $options->getVersionNameGeneratingMigration()->getVersion());
    }

    public function testGetVersionNameGeneratingMigrationSetsTheIncrementalType(): void
    {
        // An earlier call set the timestamped type
        ItemCollection::setType(ItemCollection::TYPE_TIMESTAMPED);

        $version = (new OptionStack(['migrationsDir' => []]))->getVersionNameGeneratingMigration();

        $this->assertInstanceOf(IncrementalItem::class, $version);
        $this->assertSame('1.0.0', $version->getVersion());
    }

    /**
     * A folder of the list that does not exist has no versions
     *
     * @see https://github.com/phalcon/migrations/issues/364
     */
    public function testGetVersionNameGeneratingMigrationSkipsAMissingFolder(): void
    {
        $dir = $this->getOutputDir('option-stack-missing');
        mkdir($dir . '/1.0.0');

        $options = new OptionStack([
            'migrationsDir' => [$dir . '/missing', $dir],
        ]);

        $this->assertSame('1.0.1', $options->getVersionNameGeneratingMigration()->getVersion());
    }

    public function testGetVersionNameGeneratingMigrationWithDescr(): void
    {
        $options = new OptionStack([
            'descr'         => 'initial',
            'migrationsDir' => [],
        ]);

        $version = $options->getVersionNameGeneratingMigration();

        $this->assertInstanceOf(TimestampedItem::class, $version);
        $this->assertStringEndsWith('_initial', $version->getVersion());
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/277
     */
    public function testGetVersionNameGeneratingMigrationWithEqualVersionThrows(): void
    {
        $dir = $this->getOutputDir('option-stack-equal');
        mkdir($dir . '/1.0.0');

        $options = new OptionStack([
            'version'       => '1.0.0.0',
            'migrationsDir' => [$dir],
            'force'         => false,
        ]);

        $this->expectException(VersionAlreadyExists::class);
        $this->expectExceptionMessage('Version 1.0.0 already exists');

        $options->getVersionNameGeneratingMigration();
    }

    public function testGetVersionNameGeneratingMigrationWithExistingVersionAmongOthers(): void
    {
        $dir = $this->getOutputDir('option-stack-among');
        foreach (['1.0.0', '1.0.1', '1.0.2', '1.0.3', '1.0.4', '1.0.5'] as $version) {
            mkdir($dir . '/' . $version);
        }

        $options = new OptionStack(['version' => '1.0.3', 'migrationsDir' => [$dir], 'force' => false]);

        $this->expectException(VersionAlreadyExists::class);
        $this->expectExceptionMessage('Version 1.0.3 already exists');

        $options->getVersionNameGeneratingMigration();
    }

    public function testGetVersionNameGeneratingMigrationWithExplicitVersion(): void
    {
        $options = new OptionStack([
            'version'       => '2.0.0',
            'migrationsDir' => [],
            'force'         => false,
        ]);

        $version = $options->getVersionNameGeneratingMigration();

        $this->assertInstanceOf(IncrementalItem::class, $version);
        $this->assertSame('2.0.0', $version->getVersion());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/364
     */
    public function testGetVersionNameGeneratingMigrationWithExplicitVersionSkipsAMissingFolder(): void
    {
        $dir = $this->getOutputDir('option-stack-missing-version');
        mkdir($dir . '/1.0.0');

        $options = new OptionStack([
            'version'       => '1.0.1',
            'migrationsDir' => [$dir . '/missing', $dir],
            'force'         => false,
        ]);

        $this->assertSame('1.0.1', $options->getVersionNameGeneratingMigration()->getVersion());
    }

    /**
     * A folder as a text, and an existing version with no force key: no PHP warning
     *
     * @see https://github.com/phalcon/migrations/issues/334
     */
    public function testGetVersionNameGeneratingMigrationWithFolderAsText(): void
    {
        $dir = $this->getOutputDir('option-stack-text');
        mkdir($dir . '/1.0.0');

        $this->assertSame(
            '1.0.1',
            (new OptionStack(['migrationsDir' => $dir]))->getVersionNameGeneratingMigration()->getVersion()
        );

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            (new OptionStack(['migrationsDir' => $dir, 'version' => '1.0.0']))->getVersionNameGeneratingMigration();
            $this->fail('No exception for a version that exists');
        } catch (VersionAlreadyExists $exception) {
            $this->assertSame('Version 1.0.0 already exists', $exception->getMessage());
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/277
     */
    public function testGetVersionNameGeneratingMigrationWithForceGivesNoWarning(): void
    {
        $dir = $this->getOutputDir('option-stack-force');
        mkdir($dir . '/1.0.0');
        file_put_contents($dir . '/1.0.0/users.php', '<?php');

        $options = new OptionStack([
            'version'       => '1.0.0',
            'migrationsDir' => [$dir],
            'force'         => true,
        ]);

        $warnings = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
            $warnings[] = $errstr;

            return true;
        });
        try {
            $version = $options->getVersionNameGeneratingMigration();
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame('1.0.0', $version->getVersion());
        $this->assertFileExists($dir . '/1.0.0/users.php');
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/277
     */
    public function testGetVersionNameGeneratingMigrationWithForceUsesTheExistingVersion(): void
    {
        $dir = $this->getOutputDir('option-stack-force-equal');
        mkdir($dir . '/1.0.0');

        $options = new OptionStack([
            'version'       => '1.0.0.0',
            'migrationsDir' => [$dir],
            'force'         => true,
        ]);

        $this->assertSame('1.0.0', $options->getVersionNameGeneratingMigration()->getVersion());
    }

    public function testGetVersionNameGeneratingMigrationWithTsBasedAndEmptyDescr(): void
    {
        $options = new OptionStack([
            'tsBased'       => true,
            'descr'         => '',
            'migrationsDir' => [],
        ]);

        $version = $options->getVersionNameGeneratingMigration();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->assertMatchesRegularExpression('/^\d+$/', $version->getVersion());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/144
     */
    public function testGetVersionNameGeneratingMigrationWithTsBasedWithoutDescr(): void
    {
        $options = new OptionStack([
            'tsBased'       => true,
            'migrationsDir' => [],
        ]);

        $version = $options->getVersionNameGeneratingMigration();
        ItemCollection::setType(ItemCollection::TYPE_INCREMENTAL);

        $this->assertInstanceOf(TimestampedItem::class, $version);
        $this->assertMatchesRegularExpression('/^\d+$/', $version->getVersion());
    }

    public function testOffsetExistsReturnsTrueForSetKey(): void
    {
        $options = new OptionStack(['key' => 'value']);

        $this->assertTrue($options->offsetExists('key'));
        $this->assertFalse($options->offsetExists('missing'));
    }

    public function testOffsetUnsetIgnoresMissingKey(): void
    {
        $options = new OptionStack(['key' => 'value']);
        $options->offsetUnset('missing');

        $this->assertSame(['key' => 'value'], $options->getOptions());
    }

    public function testOffsetUnsetRemovesKey(): void
    {
        $options = new OptionStack(['key' => 'value', 'other' => 'val']);
        $options->offsetUnset('key');

        $this->assertFalse($options->offsetExists('key'));
        $this->assertTrue($options->offsetExists('other'));
    }

    public function testReturnPrefixFromOptionWithoutSetPrefix(): void
    {
        $options = new OptionStack(['test' => 'foo', 'test2' => 'bar']);

        $this->assertSame('foo', $options->getPrefixOption('foo*'));
        $this->assertSame('bar', $options->getPrefixOption('bar*'));
    }

    public function testReturnPrefixFromOptionWithSetPrefix(): void
    {
        $options = new OptionStack(['test' => 'foo', 'test2' => 'bar']);

        $this->assertSame('foo', $options->getPrefixOption('foo^', '^'));
        $this->assertSame('bar', $options->getPrefixOption('bar?', '?'));
    }

    #[DataProvider('setDefaultOptionIfOptionDidntExistDataProvider')]
    public function testSetDefaultOptionIfOptionDidntExist($key, $defaultValue, $expected): void
    {
        $options = new OptionStack();

        $options->offsetSet('test', 'bar');
        $options->offsetSetDefault($key, $defaultValue);

        $this->assertSame($expected, $options->offsetGet($key));
    }

    #[DataProvider('setOptionAndGetOption11DataProvider')]
    public function testSetOptionAndGetOption11($option, $defaultValue, $expected): void
    {
        $key = 'set-test';
        $options = new OptionStack();
        $options->offsetSetOrDefault($key, $option, $defaultValue);

        $this->assertSame($expected, $options->offsetGet($key));
    }
}
