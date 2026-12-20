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

namespace Phalcon\Migrations\Tests\Unit\Mvc\Model;

use Phalcon\Migrations\Exception\TableNameNotAFileName;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The check of the table names before generate writes a file
 *
 * @see https://github.com/phalcon/migrations/issues/558
 */
final class MigrationFileNamesTest extends AbstractTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function pathNameProvider(): array
    {
        return [
            'a NUL byte'  => ["a\0b"],
            'a slash'     => ['a/b'],
            'a backslash' => ['a\b'],
            'a dot'       => ['.'],
            'two dots'    => ['..'],
        ];
    }

    public function testCheckFileNamesAcceptsANameWithADot(): void
    {
        Migration::checkFileNames(['a.b', '..a', 'a..', '...']);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('pathNameProvider')]
    public function testCheckFileNamesStopsOnANameThatIsNotAFileName(string $table): void
    {
        $this->expectException(TableNameNotAFileName::class);

        Migration::checkFileNames(['a', $table, 'b']);
    }
}
