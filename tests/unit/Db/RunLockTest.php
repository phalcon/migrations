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

namespace Phalcon\Migrations\Tests\Unit\Db;

use Phalcon\Migrations\Db\RunLock;
use Phalcon\Migrations\Exception\LockWaitNotValid;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

use function var_export;

/**
 * The value of the option lock-wait: the PHP API, the config (INI, YAML, an
 * environment variable) and the CLI
 *
 * @see https://github.com/phalcon/migrations/issues/348
 */
final class RunLockTest extends AbstractTestCase
{
    /**
     * The values that are not a whole number of seconds, 0 or more
     */
    public static function secondsNotValidProvider(): array
    {
        return [
            'an empty text'    => [''],
            'a negative text'  => ['-1'],
            'a decimal text'   => ['1.5'],
            'a word'           => ['abc'],
            'a negative int'   => [-1],
            'a float'          => [1.5],
            'a boolean'        => [true],
            'null'             => [null],
        ];
    }

    /**
     * A value and its seconds
     */
    public static function secondsProvider(): array
    {
        return [
            'zero'               => [0, 0],
            'an int'             => [5, 5],
            'a text'             => ['5', 5],
            'a text with spaces' => [' 5 ', 5],
            'a text of zero'     => ['0', 0],
        ];
    }

    #[DataProvider('secondsProvider')]
    public function testSecondsOfValue(mixed $value, int $expected): void
    {
        $this->assertSame($expected, RunLock::seconds($value));
    }

    #[DataProvider('secondsNotValidProvider')]
    public function testSecondsOfValueThatIsNotValidThrows(mixed $value): void
    {
        $this->expectException(LockWaitNotValid::class);
        $this->expectExceptionMessage('not ' . var_export($value, true));

        RunLock::seconds($value);
    }
}
