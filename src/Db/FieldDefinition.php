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
            || $this->compared()->getType() !== $possiblePairedField->compared()->getType()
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
            || !$this->isSameDefault($a->getDefault(), $b->getDefault())
            || $a->getComment()       !== $b->getComment()
            || $a->getOnUpdate()      !== $b->getOnUpdate()
            || $a->getOptions()       !== $b->getOptions();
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
     * The column of the compare: the normal form, else the column
     */
    private function compared(): Column
    {
        return $this->compareColumn ?? $this->currentColumn;
    }

    /**
     * A migration file has a default as a text. The read of a numeric column
     * gives a number. A number and a text with the same value are the same.
     */
    private function isSameDefault(mixed $first, mixed $second): bool
    {
        $isNumber = is_int($first) || is_float($first) || is_int($second) || is_float($second);
        if ($isNumber && is_numeric($first) && is_numeric($second)) {
            return (float) $first === (float) $second;
        }

        return $first === $second;
    }
}
