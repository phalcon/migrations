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

use function array_key_exists;
use function defined;
use function in_array;
use function is_bool;
use function is_string;
use function preg_match;
use function strtolower;
use function strtoupper;
use function trim;

final class Column
{
    /**
     * The integer types. BOOLEAN is TINYINT(1) in MySQL. For these types, the
     * size is a display width or the numeric precision, and the scale is 0.
     * They do not change the storage.
     */
    public const INTEGER_TYPES = [
        self::TYPE_BIGINTEGER,
        self::TYPE_BOOLEAN,
        self::TYPE_INTEGER,
        self::TYPE_MEDIUMINTEGER,
        self::TYPE_SMALLINTEGER,
        self::TYPE_TINYINTEGER,
    ];
    public const TYPE_BIGINTEGER   = 'biginteger';
    public const TYPE_BINARY       = 'binary';
    public const TYPE_BIT          = 'bit';
    public const TYPE_BLOB         = 'blob';
    public const TYPE_BOOLEAN      = 'boolean';
    public const TYPE_CHAR         = 'char';
    public const TYPE_DATE         = 'date';
    public const TYPE_DATETIME     = 'datetime';
    public const TYPE_DECIMAL      = 'decimal';
    public const TYPE_DOUBLE       = 'double';
    public const TYPE_ENUM         = 'enum';
    public const TYPE_FLOAT        = 'float';
    public const TYPE_INTEGER      = 'integer';
    public const TYPE_JSON         = 'json';
    public const TYPE_JSONB        = 'jsonb';
    public const TYPE_LONGBLOB     = 'longblob';
    public const TYPE_LONGTEXT     = 'longtext';
    public const TYPE_MEDIUMBLOB   = 'mediumblob';
    public const TYPE_MEDIUMINTEGER = 'mediuminteger';
    public const TYPE_MEDIUMTEXT   = 'mediumtext';
    public const TYPE_SET          = 'set';
    public const TYPE_SMALLINTEGER = 'smallinteger';
    public const TYPE_TEXT         = 'text';
    public const TYPE_TIME         = 'time';
    public const TYPE_TIMESTAMP    = 'timestamp';
    public const TYPE_TIMESTAMPTZ  = 'timestamptz';
    public const TYPE_TINYBLOB     = 'tinyblob';
    public const TYPE_TINYINTEGER  = 'tinyinteger';
    public const TYPE_TINYTEXT     = 'tinytext';
    public const TYPE_UUID         = 'uuid';
    public const TYPE_VARBINARY    = 'varbinary';
    public const TYPE_VARCHAR      = 'varchar';
    public const TYPE_YEAR         = 'year';
    private ?string $after;
    private bool $autoIncrement;
    private string $comment;
    private mixed $default;

    /**
     * The default is an expression, for example gen_random_uuid(): the DDL
     * writes it with no quotes (PostgreSQL)
     */
    private bool $defaultExpression;
    private bool $first;

    /**
     * The expression of a generated column: the database calculates the value (#525)
     */
    private ?string $generated;
    private bool $hasDefault;
    private bool $notNull;

    /**
     * The ON UPDATE of the column, for example CURRENT_TIMESTAMP (MySQL)
     */
    private ?string $onUpdate;
    private ?array $options;
    private bool $primary;
    private ?int $scale;
    private int|string|null $size;

    /**
     * The database keeps the value of the generated column (STORED), else it calculates the
     * value at each read (VIRTUAL) (#525)
     */
    private bool $stored;
    private string $type;
    private bool $unsigned;

    public function __construct(
        private readonly string $name,
        array $definition = []
    ) {
        $this->scale         = isset($definition['scale'])  ? (int) $definition['scale'] : null;
        $this->notNull       = (bool) ($definition['notNull']       ?? true);
        $this->unsigned      = (bool) ($definition['unsigned']      ?? false);
        $this->autoIncrement = (bool) ($definition['autoIncrement'] ?? false);
        $this->primary       = (bool) ($definition['primary']       ?? false);
        $this->first         = (bool) ($definition['first']         ?? false);
        $this->after         = $definition['after']         ?? null;
        $this->comment       = $definition['comment']       ?? '';
        $this->onUpdate      = $definition['onUpdate']      ?? null;
        $this->options       = $definition['options']       ?? null;
        $this->generated     = $definition['generated']     ?? null;
        $this->stored        = (bool) ($definition['stored']        ?? false);

        $this->defaultExpression = (bool) ($definition['defaultExpression'] ?? false);

        // The text of a number is the number, as the read gives it (#657), and a second number is the
        // scale, when the file gives no scale (#675). Another text stays: the size of an ENUM can be
        // its values.
        $size = $definition['size'] ?? null;
        if (
            is_string($size)
            && preg_match('/\A\s*\d{1,18}\s*(?:,\s*(-?\d{1,18})\s*)?\z/', $size, $scale) === 1
            && ($this->scale === null || !isset($scale[1]))
        ) {
            $size          = (int) $size;
            $this->scale ??= isset($scale[1]) ? (int) $scale[1] : null;
        }
        $this->size = $size;

        // The name of a TYPE_ constant has no letter case (#659). Another text stays: generate shows
        // the exact name of an unknown type. BLOB, FLOAT and TEXT with a size also stay: the SQL of
        // the constant has no size, and MySQL then makes a smaller column, which can cut a value.
        $type       = (string) ($definition['type'] ?? self::TYPE_VARCHAR);
        $lower      = strtolower($type);
        $keepsSize  = $this->size !== null
            && in_array($lower, [self::TYPE_BLOB, self::TYPE_FLOAT, self::TYPE_TEXT], true);
        $this->type = !$keepsSize && defined(self::class . '::TYPE_' . strtoupper($type)) ? $lower : $type;

        if (array_key_exists('default', $definition)) {
            $default = $definition['default'];
            if ($this->type === self::TYPE_BOOLEAN) {
                // PostgreSQL shows a boolean as a text, which another server does not take. A boolean
                // is a value, not an expression: PostgreSQL refuses the expression 1 (#687).
                $default = match (is_string($default) ? strtolower(trim($default)) : null) {
                    'true'  => true,
                    'false' => false,
                    default => $default,
                };
                $this->defaultExpression = $this->defaultExpression && !is_bool($default);
            }

            // The database has no PHP boolean, and the text of false is the empty text (#683)
            $this->default    = is_bool($default) ? (int) $default : $default;
            $this->hasDefault = true;
        } else {
            $this->default    = null;
            $this->hasDefault = false;
        }
    }

    public function getAfterPosition(): ?string
    {
        return $this->after;
    }

    public function getComment(): string
    {
        return $this->comment;
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    public function getGenerated(): ?string
    {
        return $this->generated;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getOnUpdate(): ?string
    {
        return $this->onUpdate;
    }

    public function getOptions(): ?array
    {
        return $this->options;
    }

    public function getScale(): ?int
    {
        return $this->scale;
    }

    public function getSize(): int|string|null
    {
        return $this->size;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function hasDefault(): bool
    {
        return $this->hasDefault;
    }

    public function isAutoIncrement(): bool
    {
        return $this->autoIncrement;
    }

    public function isDefaultExpression(): bool
    {
        return $this->defaultExpression;
    }

    public function isFirst(): bool
    {
        return $this->first;
    }

    public function isNotNull(): bool
    {
        return $this->notNull;
    }

    public function isPrimary(): bool
    {
        return $this->primary;
    }

    public function isStored(): bool
    {
        return $this->stored;
    }

    public function isUnsigned(): bool
    {
        return $this->unsigned;
    }

    /**
     * The same column with another default
     *
     * @internal
     */
    public function withDefault(mixed $default): self
    {
        $column          = clone $this;
        $column->default = $default;

        return $column;
    }

    /**
     * The same column with NOT NULL. A default of null goes: MySQL refuses it for such a column (#792).
     *
     * @internal
     */
    public function withNotNull(): self
    {
        $column             = clone $this;
        $column->hasDefault = $this->default !== null;
        $column->notNull    = true;

        return $column;
    }

    /**
     * The same column with another type
     *
     * @internal
     */
    public function withType(string $type): self
    {
        $column       = clone $this;
        $column->type = $type;

        return $column;
    }
}
