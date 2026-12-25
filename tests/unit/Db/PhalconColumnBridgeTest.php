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
use Phalcon\Migrations\Db\PhalconColumnBridge;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Tests\Fakes\Db\FakeColumn as PhalconColumn;

final class PhalconColumnBridgeTest extends AbstractTestCase
{
    /**
     * @see https://github.com/phalcon/migrations/issues/683
     */
    public function testFromPhalconCopiesABooleanDefaultAsANumber(): void
    {
        $phalconCol = new PhalconColumn('active', ['type' => PhalconColumn::TYPE_BOOLEAN, 'default' => false]);

        $col = PhalconColumnBridge::fromPhalcon($phalconCol);

        $this->assertTrue($col->hasDefault());
        $this->assertSame(0, $col->getDefault());
    }

    public function testFromPhalconCopiesFlagsAndPosition(): void
    {
        $phalconCol = new PhalconColumn('code', [
            'type'     => PhalconColumn::TYPE_INTEGER,
            'notNull'  => false,
            'unsigned' => true,
            'after'    => 'id',
            'size'     => 0,
            'scale'    => 0,
        ]);

        $col = PhalconColumnBridge::fromPhalcon($phalconCol);

        $this->assertFalse($col->isNotNull());
        $this->assertTrue($col->isUnsigned());
        $this->assertSame('id', $col->getAfterPosition());
        // A size or a scale of 0 is no size or scale
        $this->assertNull($col->getSize());
        $this->assertNull($col->getScale());
    }

    /**
     * Phalcon has TYPE_BINARY (27) and TYPE_VARBINARY (28): the read of MySQL gives these types
     * now, so a file with them keeps a live binary column
     *
     * @see https://github.com/phalcon/migrations/issues/582
     */
    public function testFromPhalconCopiesTheBinaryTypes(): void
    {
        $binary    = new PhalconColumn('b', ['type' => PhalconColumn::TYPE_BINARY, 'size' => 16]);
        $varbinary = new PhalconColumn('v', ['type' => PhalconColumn::TYPE_VARBINARY, 'size' => 16]);

        $this->assertSame(Column::TYPE_BINARY, PhalconColumnBridge::fromPhalcon($binary)->getType());
        $this->assertSame(Column::TYPE_VARBINARY, PhalconColumnBridge::fromPhalcon($varbinary)->getType());
    }

    /**
     * Phalcon has TYPE_BYTEA (30): a PostgreSQL BYTEA column
     *
     * @see https://github.com/phalcon/migrations/issues/619
     */
    public function testFromPhalconCopiesTheByteaType(): void
    {
        $bytea = new PhalconColumn('b', ['type' => PhalconColumn::TYPE_BYTEA]);

        $this->assertSame(Column::TYPE_BLOB, PhalconColumnBridge::fromPhalcon($bytea)->getType());
    }

    /**
     * Phalcon has TYPE_UUID (29): a PostgreSQL UUID column
     *
     * @see https://github.com/phalcon/migrations/issues/617
     */
    public function testFromPhalconCopiesTheUuidType(): void
    {
        $uuid = new PhalconColumn('u', ['type' => PhalconColumn::TYPE_UUID]);

        $this->assertSame(Column::TYPE_UUID, PhalconColumnBridge::fromPhalcon($uuid)->getType());
    }

    /**
     * An integer type that is not in the map stops: before, it gave TYPE_VARCHAR with no message
     *
     * @see https://github.com/phalcon/migrations/issues/619
     */
    public function testFromPhalconStopsOnAnUnknownIntegerType(): void
    {
        $this->expectException(UnknownColumnTypeException::class);
        $this->expectExceptionMessage('Unrecognized data type "999" for column "col".');

        PhalconColumnBridge::fromPhalcon(new PhalconColumn('col', ['type' => 999]));
    }

    /**
     * The package has no type for the Phalcon types 31 to 47: the message has the table
     *
     * @see https://github.com/phalcon/migrations/issues/619
     */
    public function testFromPhalconStopsOnTheInetType(): void
    {
        $this->expectException(UnknownColumnTypeException::class);
        $this->expectExceptionMessage('Unrecognized data type "31" for column "c" of the table "users".');

        PhalconColumnBridge::fromPhalcon(new PhalconColumn('c', ['type' => PhalconColumn::TYPE_INET]), 'users');
    }

    public function testFromPhalconWithAutoIncrementPrimary(): void
    {
        $phalconCol = new PhalconColumn('id', [
            'type'          => PhalconColumn::TYPE_INTEGER,
            'autoIncrement' => true,
            'primary'       => true,
            'first'         => true,
        ]);

        $col = PhalconColumnBridge::fromPhalcon($phalconCol);

        $this->assertTrue($col->isAutoIncrement());
        $this->assertTrue($col->isPrimary());
        $this->assertTrue($col->isFirst());
    }

    public function testFromPhalconWithGetComment(): void
    {
        $stub = new class ('col') {
            public function __construct(private string $name)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getType(): int
            {
                return 0;
            }

            public function isNotNull(): bool
            {
                return false;
            }

            public function isUnsigned(): bool
            {
                return false;
            }

            public function isAutoIncrement(): bool
            {
                return false;
            }

            public function isPrimary(): bool
            {
                return false;
            }

            public function isFirst(): bool
            {
                return false;
            }

            public function getAfterPosition(): ?string
            {
                return null;
            }

            public function getSize(): mixed
            {
                return null;
            }

            public function getScale(): mixed
            {
                return null;
            }

            public function hasDefault(): bool
            {
                return false;
            }

            public function getDefault(): mixed
            {
                return null;
            }

            public function getComment(): string
            {
                return 'a comment';
            }
        };

        $col = PhalconColumnBridge::fromPhalcon($stub);

        $this->assertSame('a comment', $col->getComment());
    }
    public function testFromPhalconWithIntegerTypeConstant(): void
    {
        $phalconCol = new PhalconColumn('id', [
            'type'    => PhalconColumn::TYPE_INTEGER,
            'size'    => 11,
            'notNull' => true,
        ]);

        $col = PhalconColumnBridge::fromPhalcon($phalconCol);

        $this->assertInstanceOf(Column::class, $col);
        $this->assertSame('id', $col->getName());
        $this->assertSame(Column::TYPE_INTEGER, $col->getType());
        $this->assertTrue($col->isNotNull());
        $this->assertSame(11, $col->getSize());
    }

    public function testFromPhalconWithScaleAndDefault(): void
    {
        $phalconCol = new PhalconColumn('amount', [
            'type'    => PhalconColumn::TYPE_DECIMAL,
            'size'    => 10,
            'scale'   => 2,
            'default' => '0.00',
        ]);

        $col = PhalconColumnBridge::fromPhalcon($phalconCol);

        $this->assertSame(Column::TYPE_DECIMAL, $col->getType());
        $this->assertSame(10, $col->getSize());
        $this->assertSame(2, $col->getScale());
        $this->assertTrue($col->hasDefault());
        $this->assertSame('0.00', $col->getDefault());
    }

    public function testFromPhalconWithStringType(): void
    {
        $stub = new class ('my_col') {
            public function __construct(private string $name)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getType(): string
            {
                return 'varchar';
            }

            public function isNotNull(): bool
            {
                return false;
            }

            public function isUnsigned(): bool
            {
                return false;
            }

            public function isAutoIncrement(): bool
            {
                return false;
            }

            public function isPrimary(): bool
            {
                return false;
            }

            public function isFirst(): bool
            {
                return false;
            }

            public function getAfterPosition(): ?string
            {
                return null;
            }

            public function getSize(): mixed
            {
                return null;
            }

            public function getScale(): mixed
            {
                return null;
            }

            public function hasDefault(): bool
            {
                return false;
            }

            public function getDefault(): mixed
            {
                return null;
            }
        };

        $col = PhalconColumnBridge::fromPhalcon($stub);

        $this->assertSame('varchar', $col->getType());
        $this->assertSame('my_col', $col->getName());
    }
}
