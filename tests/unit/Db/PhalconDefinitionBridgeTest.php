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

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\PhalconDefinitionBridge;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\ColumnNotValid;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\IndexNotValid;
use Phalcon\Migrations\Exception\ReferenceNotValid;
use Phalcon\Migrations\Exception\TableHasNoColumns;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Db\FakeColumn;
use Phalcon\Migrations\Tests\Fakes\Db\FakeIndex;
use Phalcon\Migrations\Tests\Fakes\Db\FakeReference;
use PHPUnit\Framework\Attributes\DataProvider;

use function array_keys;

/**
 * The change of the old Phalcon objects of a table definition, and the check of each item (#420).
 * No database.
 */
final class PhalconDefinitionBridgeTest extends AbstractTestCase
{
    /**
     * @return array<string, array{string, class-string, string}>
     */
    public static function notValidProvider(): array
    {
        return [
            'indexes'    => [
                'indexes',
                IndexNotValid::class,
                "The item 'k' of the indexes of the table 'users' is not an Index object.",
            ],
            'references' => [
                'references',
                ReferenceNotValid::class,
                "The item 'k' of the references of the table 'users' is not a Reference object.",
            ],
            'columns'    => [
                'columns',
                ColumnNotValid::class,
                "The item 'k' of the columns of the table 'users' is not a Column object.",
            ],
        ];
    }

    public function testFromPhalconChangesAnOldColumn(): void
    {
        $definition = PhalconDefinitionBridge::fromPhalcon('users', [
            'columns' => [new FakeColumn('name', ['type' => FakeColumn::TYPE_VARCHAR, 'size' => 10])],
        ]);

        $this->assertInstanceOf(Column::class, $definition['columns'][0]);
        $this->assertSame('name', $definition['columns'][0]->getName());
        $this->assertSame(Column::TYPE_VARCHAR, $definition['columns'][0]->getType());
    }

    public function testFromPhalconChangesAnOldIndex(): void
    {
        $definition = PhalconDefinitionBridge::fromPhalcon('users', [
            'indexes' => ['idx' => new FakeIndex('users_code', ['code', 'name'], 'UNIQUE')],
        ]);

        $index = $definition['indexes']['idx'];
        $this->assertInstanceOf(Index::class, $index);
        $this->assertSame('users_code', $index->getName());
        $this->assertSame(['code', 'name'], $index->getColumns());
        $this->assertSame('UNIQUE', $index->getType());
    }

    public function testFromPhalconChangesAnOldReference(): void
    {
        $definition = PhalconDefinitionBridge::fromPhalcon('users', [
            'references' => [
                new FakeReference('users_role', [
                    'referencedTable'   => 'roles',
                    'referencedSchema'  => 'app',
                    'columns'           => ['role_id'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'CASCADE',
                    'onDelete'          => 'SET NULL',
                ]),
            ],
        ]);

        $reference = $definition['references'][0];
        $this->assertInstanceOf(Reference::class, $reference);
        $this->assertSame('users_role', $reference->getName());
        $this->assertSame('roles', $reference->getReferencedTable());
        $this->assertSame('app', $reference->getReferencedSchema());
        $this->assertSame(['role_id'], $reference->getColumns());
        $this->assertSame(['id'], $reference->getReferencedColumns());
        $this->assertSame('CASCADE', $reference->getOnUpdate());
        $this->assertSame('SET NULL', $reference->getOnDelete());
    }

    public function testFromPhalconKeepsTheObjectsOfThePackageAndTheOtherKeys(): void
    {
        $column     = new Column('id', ['type' => Column::TYPE_INTEGER]);
        $index      = new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY);
        $reference  = new Reference('users_role', [
            'referencedTable'   => 'roles',
            'columns'           => ['id'],
            'referencedColumns' => ['id'],
        ]);
        $definition = [
            'columns'    => [$column],
            'indexes'    => [$index],
            'references' => [$reference],
            'options'    => ['engine' => 'InnoDB'],
        ];

        $this->assertSame($definition, PhalconDefinitionBridge::fromPhalcon('users', $definition));
    }

    public function testFromPhalconThrowsForAnEmptyColumnList(): void
    {
        $this->expectException(TableHasNoColumns::class);
        $this->expectExceptionMessage("The definition of the table 'users' has no columns.");

        PhalconDefinitionBridge::fromPhalcon('users', ['columns' => []]);
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('notValidProvider')]
    public function testFromPhalconThrowsForAnItemThatIsNotValid(string $kind, string $exception, string $message): void
    {
        $this->expectException($exception);
        $this->expectExceptionMessage($message);

        PhalconDefinitionBridge::fromPhalcon('users', [$kind => ['k' => 'not-an-object']]);
    }

    /**
     * An old column with a type that the package does not have stops: the message has the table
     *
     * @see https://github.com/phalcon/migrations/issues/619
     */
    public function testFromPhalconThrowsForAnUnknownColumnType(): void
    {
        $this->expectException(UnknownColumnTypeException::class);
        $this->expectExceptionMessage('Unrecognized data type "31" for column "c" of the table "users".');

        PhalconDefinitionBridge::fromPhalcon('users', [
            'columns' => [new FakeColumn('c', ['type' => FakeColumn::TYPE_INET])],
        ]);
    }

    /**
     * With no columns key, the indexes are changed and no check of the columns runs (#438)
     */
    public function testFromPhalconWithNoColumnsKeyChangesTheKeys(): void
    {
        $definition = PhalconDefinitionBridge::fromPhalcon('users', [
            'indexes' => [new FakeIndex('users_code', ['code'])],
        ]);

        $this->assertSame(['indexes'], array_keys($definition));
        $this->assertInstanceOf(Index::class, $definition['indexes'][0]);
    }
}
