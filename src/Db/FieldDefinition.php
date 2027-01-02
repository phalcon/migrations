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

namespace Phalcon\Migrations\Db;

use function in_array;
use function is_float;
use function is_int;
use function is_numeric;
use function ltrim;
use function preg_match;
use function rtrim;
use function strlen;

class FieldDefinition
{
    private string $name;

    private ?FieldDefinition $nextField;

    private ?FieldDefinition $previousField;

    /**
     * @param Column|null $compareColumn The column for the compare (the normal form of #342); the
     *                                   current column is the column of the DDL
     */
    public function __construct(
        private Column $currentColumn,
        ?FieldDefinition $previousField = null,
        ?FieldDefinition $nextField = null,
        private ?Column $compareColumn = null
    ) {
        $this->name          = $currentColumn->getName();
        $this->previousField = $previousField;
        $this->nextField     = $nextField;
    }

    /**
     * The normal form of the column accepts NULL
     */
    public function acceptsNull(): bool
    {
        return !$this->compared()->isNotNull();
    }

    public function getColumn(): Column
    {
        return $this->currentColumn;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getNext(): ?FieldDefinition
    {
        return $this->nextField ?? null;
    }

    /**
     * The pair by name, else the field at the same place with the same type.
     * The other attributes can change with a rename (#340).
     *
     * @param FieldDefinition[] $externalFieldset
     * @param FieldDefinition[] $ownFieldset      The fields of the side of this field. A field at the place
     *                                            with a name of this side is not a pair: it pairs by name.
     */
    public function getPairedDefinition(array $externalFieldset, array $ownFieldset = []): ?FieldDefinition
    {
        if (isset($externalFieldset[$this->getName()])) {
            return $externalFieldset[$this->getName()];
        }

        $possiblePairedField = null;
        if ($this->previousField !== null) {
            $prevField           = $externalFieldset[$this->previousField->getName()] ?? null;
            $possiblePairedField = $prevField?->getNext();
        }

        if ($possiblePairedField === null && $this->nextField !== null) {
            $nextField           = $externalFieldset[$this->nextField->getName()] ?? null;
            $possiblePairedField = $nextField?->getPrevious();
        }

        if (
            $possiblePairedField === null
            || isset($ownFieldset[$possiblePairedField->getName()])
            || $this->withTimeZoneOf($possiblePairedField)->compared()->getType()
                !== $possiblePairedField->compared()->getType()
        ) {
            return null;
        }

        return $possiblePairedField;
    }

    public function getPrevious(): ?FieldDefinition
    {
        return $this->previousField ?? null;
    }

    public function isChanged(FieldDefinition $other): bool
    {
        return $this->isChangedName($other) || $this->isChangedData($other);
    }

    public function isChangedData(FieldDefinition $other): bool
    {
        $a = $this->compareColumn ?? $this->currentColumn;
        $b = $other->compareColumn ?? $other->getColumn();

        // For an integer, the size and the scale do not change the storage.
        // The primary key is not compared: the index sync changes it.
        $isInteger = in_array($a->getType(), Column::INTEGER_TYPES, true);

        return $a->getType()          !== $b->getType()
            || (!$isInteger && $a->getSize()  !== $b->getSize())
            || (!$isInteger && $a->getScale() !== $b->getScale())
            || $a->isNotNull()        !== $b->isNotNull()
            || $a->isUnsigned()       !== $b->isUnsigned()
            || $a->isAutoIncrement()  !== $b->isAutoIncrement()
            || $a->hasDefault()       !== $b->hasDefault()
            || !$this->isSameDefault($a, $b)
            || $a->getComment()       !== $b->getComment()
            || $a->getOnUpdate()      !== $b->getOnUpdate()
            || $a->getOptions()       !== $b->getOptions()
            || $a->getGenerated()     !== $b->getGenerated()
            || $a->isStored()         !== $b->isStored();
    }

    public function isChangedName(FieldDefinition $other): bool
    {
        return $this->currentColumn->getName() !== $other->getColumn()->getName();
    }

    public function setNext(?FieldDefinition $field = null): void
    {
        $this->nextField = $field;
    }

    public function setPrevious(?FieldDefinition $field = null): void
    {
        $this->previousField = $field;
    }

    /**
     * This column with NOT NULL, for the compare and for the DDL (#792)
     */
    public function withNotNull(): self
    {
        return new self(
            $this->currentColumn->withNotNull(),
            $this->previousField,
            $this->nextField,
            $this->compareColumn?->withNotNull()
        );
    }

    /**
     * This column of the file, for the compare with its column of the table. The database can store the
     * default in another form than the file (#719).
     *
     * @param callable(Column): mixed $storedDefault The default of a column as the database stores it
     */
    public function withStoredDefault(FieldDefinition $live, callable $storedDefault): self
    {
        $column = $this->compared();
        if (!$column->hasDefault() || $this->isSameDefault($column, $live->compared())) {
            return $this;
        }

        return new self(
            $this->currentColumn,
            $this->previousField,
            $this->nextField,
            $column->withDefault($storedDefault($this->currentColumn))
        );
    }

    /**
     * This column of the file, for its column of the table. generate of an earlier version wrote
     * TYPE_TIMESTAMP for a TIMESTAMPTZ column: a file with this type keeps the time zone (#667).
     */
    public function withTimeZoneOf(FieldDefinition $live): self
    {
        if (
            $this->compared()->getType() !== Column::TYPE_TIMESTAMP
            || $live->compared()->getType() !== Column::TYPE_TIMESTAMPTZ
        ) {
            return $this;
        }

        return new self(
            $this->currentColumn->withType(Column::TYPE_TIMESTAMPTZ),
            $this->previousField,
            $this->nextField,
            $this->compareColumn?->withType(Column::TYPE_TIMESTAMPTZ)
        );
    }

    /**
     * The column of the compare: the normal form, else the column
     */
    private function compared(): Column
    {
        return $this->compareColumn ?? $this->currentColumn;
    }

    /**
     * The exact value of a number text: the sign, the digits with no zero at the start and at
     * the end, and the exponent of the last digit. Thus "1.50", "1.5" and "15e-1" give the same
     * text. A text that is not in this form (INF) is the value.
     */
    private function exactNumber(string $number): string
    {
        if (preg_match('/^\s*([+-]?)(\d*)(?:\.(\d*))?(?:e([+-]?\d+))?\s*$/i', $number, $matches) !== 1) {
            return $number;
        }

        $fraction = $matches[3] ?? '';
        $digits   = $matches[2] . $fraction;
        $trimmed  = rtrim($digits, '0');
        $exponent = (int) ($matches[4] ?? 0) - strlen($fraction) + strlen($digits) - strlen($trimmed);
        $trimmed  = ltrim($trimmed, '0');
        if ($trimmed === '') {
            return '0';
        }

        return $matches[1] === '-' ? '-' . $trimmed . 'e' . $exponent : $trimmed . 'e' . $exponent;
    }

    /**
     * A migration file has a default as a text. The read of an integer column
     * gives a number. A number and a text with the same value are the same.
     * The read of a DECIMAL column gives the text of the database: its value
     * is exact, so the compare is exact (#528). The read of a FLOAT or DOUBLE
     * column gives the text of the database too (#529): two texts with the same
     * float value are the same, for example "1e20" and "1.0E+20".
     */
    private function isSameDefault(Column $firstColumn, Column $secondColumn): bool
    {
        $first  = $firstColumn->getDefault();
        $second = $secondColumn->getDefault();
        if ($firstColumn->getType() === Column::TYPE_DECIMAL && is_numeric($first) && is_numeric($second)) {
            return $this->exactNumber((string) $first) === $this->exactNumber((string) $second);
        }

        $isNumber = is_int($first) || is_float($first) || is_int($second) || is_float($second)
            || in_array($firstColumn->getType(), [Column::TYPE_DOUBLE, Column::TYPE_FLOAT], true);
        if ($isNumber && is_numeric($first) && is_numeric($second)) {
            return (float) $first === (float) $second;
        }

        return $first === $second;
    }
}
