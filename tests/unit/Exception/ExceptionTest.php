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

namespace Phalcon\Migrations\Tests\Unit\Exception;

use Phalcon\Migrations\Console\Commands\CommandsException;
use Phalcon\Migrations\Contracts\Exceptions\MigrationsThrowable;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\InvalidArgumentException;
use Phalcon\Migrations\Exception\LogicException;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function class_exists;
use function is_subclass_of;

final class ExceptionTest extends AbstractTestCase
{
    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function parentProvider(): array
    {
        return [
            'invalid argument' => [InvalidArgumentException::class, \InvalidArgumentException::class],
            'logic'            => [LogicException::class, \LogicException::class],
            'runtime'          => [RuntimeException::class, \RuntimeException::class],
        ];
    }

    public function testCommandsExceptionIsThrowable(): void
    {
        $this->expectException(CommandsException::class);
        $this->expectExceptionMessage('commands error');

        throw new CommandsException('commands error');
    }

    public function testInvalidArgumentExceptionIsThrowable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('invalid arg');

        throw new InvalidArgumentException('invalid arg');
    }

    #[DataProvider('parentProvider')]
    public function testParentExtendsThePhpClassAndIsMigrationsThrowable(string $class, string $php): void
    {
        $this->assertTrue(is_subclass_of($class, $php));
        $this->assertTrue(is_subclass_of($class, MigrationsThrowable::class));
    }

    public function testRuntimeExceptionIsThrowable(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('test message');

        throw new RuntimeException('test message');
    }

    public function testScriptExceptionIsRemoved(): void
    {
        $this->assertFalse(class_exists('Phalcon\\Migrations\\Script\\ScriptException'));
    }

    public function testUnknownColumnTypeExceptionContainsColumnInfo(): void
    {
        $column = new Column('my_column', ['type' => 9000]);

        try {
            throw new UnknownColumnTypeException($column);
        } catch (UnknownColumnTypeException $e) {
            $this->assertStringContainsString('my_column', $e->getMessage());
            $this->assertSame($column, $e->getColumn());
        }
    }

    public function testUnknownColumnTypeExceptionGetColumnReturnsColumn(): void
    {
        $column    = new Column('test_col', ['type' => Column::TYPE_INTEGER]);
        $exception = new UnknownColumnTypeException($column);

        $this->assertSame($column, $exception->getColumn());
        $this->assertSame('test_col', $exception->getColumn()->getName());
    }

    public function testUnsupportedDatabaseAdapterContainsAdapter(): void
    {
        $exception = InvalidArgumentException::unsupportedDatabaseAdapter('oci');

        $this->assertSame('Unsupported database adapter: oci', $exception->getMessage());
    }

    public function testUnsupportedDatabaseDriverContainsDriver(): void
    {
        $exception = InvalidArgumentException::unsupportedDatabaseDriver('oci');

        $this->assertSame('Unsupported database driver: oci', $exception->getMessage());
    }

    public function testVersionAlreadyExistsContainsVersion(): void
    {
        $exception = RuntimeException::versionAlreadyExists('1.0.0');

        $this->assertSame('Version 1.0.0 already exists', $exception->getMessage());
    }
}
