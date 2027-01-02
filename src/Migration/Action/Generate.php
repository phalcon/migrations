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

namespace Phalcon\Migrations\Migration\Action;

use Generator;
use Nette\PhpGenerator\ClassType;
use Nette\PhpGenerator\Literal;
use Nette\PhpGenerator\PhpFile;
use Nette\PhpGenerator\PhpNamespace;
use Nette\PhpGenerator\PsrPrinter;
use Normalizer;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Columns;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\MigrationEntityEmpty;
use Phalcon\Migrations\Generator\Snippet;
use Phalcon\Migrations\Mvc\Model\Migration;

use function addcslashes;
use function array_map;
use function array_merge;
use function array_unique;
use function bin2hex;
use function class_exists;
use function implode;
use function normalizer_is_normalized;
use function preg_match;
use function preg_replace_callback;
use function sprintf;
use function str_split;
use function strtoupper;

/**
 * Action class to generate migration file contents
 */
class Generate
{
    /**
     * The return tag of the methods of a generated migration
     */
    private const RETURN_VOID = '@return void';

    /**
     * A PCRE part for the first "*" of the tag of a name of the printer (nette
     * Helpers::tagName()): a slash, "*(", the letter n, c or f, "*" and a slash
     */
    private const TAG = '(?<=\/)\*(?=\([cfn]\*\/)';

    protected array $supportedColumnTypes = [
        Column::TYPE_BIGINTEGER   => 'TYPE_BIGINTEGER',
        Column::TYPE_BINARY       => 'TYPE_BINARY',
        Column::TYPE_BIT          => 'TYPE_BIT',
        Column::TYPE_BLOB         => 'TYPE_BLOB',
        Column::TYPE_BOOLEAN      => 'TYPE_BOOLEAN',
        Column::TYPE_CHAR         => 'TYPE_CHAR',
        Column::TYPE_DATE         => 'TYPE_DATE',
        Column::TYPE_DATETIME     => 'TYPE_DATETIME',
        Column::TYPE_DECIMAL      => 'TYPE_DECIMAL',
        Column::TYPE_DOUBLE       => 'TYPE_DOUBLE',
        Column::TYPE_ENUM         => 'TYPE_ENUM',
        Column::TYPE_FLOAT        => 'TYPE_FLOAT',
        Column::TYPE_INTEGER      => 'TYPE_INTEGER',
        Column::TYPE_JSON         => 'TYPE_JSON',
        Column::TYPE_JSONB        => 'TYPE_JSONB',
        Column::TYPE_LONGBLOB     => 'TYPE_LONGBLOB',
        Column::TYPE_LONGTEXT     => 'TYPE_LONGTEXT',
        Column::TYPE_MEDIUMBLOB   => 'TYPE_MEDIUMBLOB',
        Column::TYPE_MEDIUMINTEGER => 'TYPE_MEDIUMINTEGER',
        Column::TYPE_MEDIUMTEXT   => 'TYPE_MEDIUMTEXT',
        Column::TYPE_SET          => 'TYPE_SET',
        Column::TYPE_SMALLINTEGER => 'TYPE_SMALLINTEGER',
        Column::TYPE_TEXT         => 'TYPE_TEXT',
        Column::TYPE_TIME         => 'TYPE_TIME',
        Column::TYPE_TIMESTAMP    => 'TYPE_TIMESTAMP',
        Column::TYPE_TIMESTAMPTZ  => 'TYPE_TIMESTAMPTZ',
        Column::TYPE_TINYBLOB     => 'TYPE_TINYBLOB',
        Column::TYPE_TINYINTEGER  => 'TYPE_TINYINTEGER',
        Column::TYPE_TINYTEXT     => 'TYPE_TINYTEXT',
        Column::TYPE_UUID         => 'TYPE_UUID',
        Column::TYPE_VARBINARY    => 'TYPE_VARBINARY',
        Column::TYPE_VARCHAR      => 'TYPE_VARCHAR',
        Column::TYPE_YEAR         => 'TYPE_YEAR',
    ];

    /**
     * Migration class entity
     */
    private ?ClassType $class = null;

    /**
     * Migration file entity
     */
    private ?PhpFile $file = null;

    /**
     * The namespace of the file (the global namespace when there is none)
     */
    private ?PhpNamespace $namespace = null;

    public function __construct(
        private string $adapter,
        protected array $columns = [],
        protected array $indexes = [],
        protected array $references = [],
        protected array $options = []
    ) {
    }

    public function addAfterCreateTable(string $table, $exportData = null): self
    {
        $this->checkEntityExists();

        if ($exportData === 'oncreate') {
            $body = $this->batchInsertBody($table);

            $this->class?->addMethod('afterCreateTable')
                ->addComment("This method is called after the table was created\n")
                ->addComment(self::RETURN_VOID)
                ->setReturnType('void')
                ->setBody($body);
        }

        return $this;
    }

    public function addDown(string $table, $exportData = null): self
    {
        $this->checkEntityExists();

        $body = "\n";
        if ($exportData === 'always') {
            $body = "\$this->batchDelete({$this->getTableNameConstant($table)});";
        }

        $this->class?->addMethod('down')
            ->addComment("Reverse the migrations\n")
            ->addComment(self::RETURN_VOID)
            ->setReturnType('void')
            ->setBody($body);

        return $this;
    }

    /**
     * The morph() of a drop file: it drops the table (#347)
     */
    public function addDropMorph(string $table): self
    {
        $this->checkEntityExists();

        $this->class?->addMethod('morph')
            ->addComment("Drop the table\n")
            ->addComment(self::RETURN_VOID)
            ->setReturnType('void')
            ->setBody("\$this->dropTable({$this->getTableNameConstant($table)});");

        return $this;
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public function addMorph(string $table, bool $skipRefSchema = false, bool $skipAI = true): self
    {
        $this->checkEntityExists();

        $snippet = new Snippet();
        $columns = [];
        foreach ($this->getColumns() as $columnName => $columnDefinition) {
            $definitions = implode(",\n                ", $columnDefinition);
            $columns[] = sprintf(
                $snippet->getColumnTemplate(),
                $this->wrapText((string) $columnName),
                $definitions
            );
        }

        $indexes = [];
        foreach ($this->getIndexes() as $indexName => $indexDefinition) {
            [$fields, $indexType, $lengths, $arguments] = $indexDefinition;
            $definitions = implode(", ", $fields);
            // Only MySQL has prefix lengths, and MySQL has none of the named arguments
            $template  = match (true) {
                $lengths !== []   => $snippet->getIndexWithLengthsTemplate(),
                $arguments !== [] => $snippet->getIndexWithArgumentsTemplate(),
                default           => $snippet->getIndexTemplate(),
            };
            $indexes[] = sprintf(
                $template,
                $this->wrapText((string) $indexName),
                $definitions,
                $this->wrapWithQuotes((string) $indexType),
                implode(', ', $lengths === [] ? $arguments : $lengths)
            );
        }

        // The use line of IndexExpression only in a file that needs it (#410)
        foreach ($this->indexes as $index) {
            if ($index->hasExpression()) {
                $this->namespace?->addUse(IndexExpression::class);
                break;
            }
        }

        $references = [];
        foreach ($this->getReferences($skipRefSchema) as $constraintName => $referenceDefinition) {
            $definitions = implode(",\n                ", $referenceDefinition);
            $references[] = sprintf(
                $snippet->getReferenceTemplate(),
                $this->wrapText((string) $constraintName),
                $definitions
            );
        }

        $options = [];
        foreach ($this->getOptions($skipAI) as $option) {
            $options[] = sprintf($snippet->getOptionTemplate(), $option);
        }

        $body = sprintf(
            $snippet->getMorphTemplate(),
            $this->getTableNameConstant($table),
            $snippet->definitionToString('columns', $columns)
            // An empty list is kept, so that the morph removes the last index or foreign key
            . $snippet->definitionToString('indexes', $indexes, true)
            . $snippet->definitionToString('references', $references, true)
            . $snippet->definitionToString('options', $options)
        );

        $this->class?->addMethod('morph')
            ->addComment("Define the table structure\n")
            ->addComment(self::RETURN_VOID)
            ->addComment('@throws \Exception')
            ->setReturnType('void')
            ->setBody($body);

        return $this;
    }

    public function addUp(string $table, $exportData = null): self
    {
        $this->checkEntityExists();

        $body = "\n";
        if ($exportData === 'always') {
            $body = $this->batchInsertBody($table);
        }

        $this->class?->addMethod('up')
            ->addComment("Run the migrations\n")
            ->addComment(self::RETURN_VOID)
            ->setReturnType('void')
            ->setBody($body);

        return $this;
    }

    public function checkEntityExists(): void
    {
        if (null === $this->file) {
            throw new MigrationEntityEmpty();
        }
    }

    public function createEntity(bool $recreate = false, string $namespace = ''): self
    {
        if (null === $this->class || $recreate) {
            $this->file = new PhpFile();
            $this->file->setStrictTypes();

            $this->namespace = $this->file->addNamespace($namespace);
            $this->namespace->addUse(Column::class)
                ->addUse(Index::class)
                ->addUse(Reference::class)
                ->addUse(Migration::class);

            $this->class = new ClassType(null);
            $this->class->setExtends(Migration::class);
        }

        return $this;
    }

    public function getAdapter(): string
    {
        return $this->adapter;
    }

    /**
     * The text of the migration file: the file returns an object of an
     * anonymous class
     */
    public function getCode(): string
    {
        if (null === $this->class || null === $this->namespace) {
            throw new MigrationEntityEmpty();
        }

        $printer = new PsrPrinter();

        return "<?php\n\ndeclare(strict_types=1);\n\n"
            . $printer->printNamespace($this->namespace)
            . "// The migration of the table in TABLE_NAME\n"
            . 'return new class ' . $printer->printClass($this->class, $this->namespace) . ";\n";
    }

    /**
     * Prepare table columns
     *
     * @throws UnknownColumnTypeException
     */
    public function getColumns(): Generator
    {
        $previousColumnName = null;

        foreach ($this->columns as $column) {
            /** @var Column $column */
            yield $column->getName() => $this->columnDefinition($column, $previousColumnName);
            $previousColumnName = $column->getName();
        }
    }

    public function getEntity(): ?PhpFile
    {
        $this->checkEntityExists();

        return $this->file;
    }

    public function getIndexes(): Generator
    {
        foreach ($this->indexes as $name => $index) {
            /** @var Index $index */
            $definition = [];
            foreach ($index->getColumns() as $column) {
                $definition[] = $column instanceof IndexExpression
                    ? 'new IndexExpression(' . $this->wrapText($column->getText()) . ')'
                    : $this->wrapText($column);
            }

            // The prefix length of each column part (MySQL, #624)
            $lengths = [];
            foreach ($index->getPrefixLengths() as $column => $length) {
                $lengths[] = $this->wrapText((string) $column) . ' => ' . $length;
            }

            $arguments = [];
            if ($index->getWhere() !== '') {
                $arguments[] = 'where: ' . $this->wrapText($index->getWhere());
            }

            if ($index->getInclude() !== []) {
                $include     = array_map($this->wrapText(...), $index->getInclude());
                $arguments[] = 'include: [' . implode(', ', $include) . ']';
            }

            if ($index->isNullsNotDistinct()) {
                $arguments[] = 'nullsNotDistinct: true';
            }

            $collations = [];
            foreach ($index->getCollations() as $column => $collation) {
                $collations[] = $this->wrapText((string) $column) . ' => ' . $this->wrapText($collation);
            }

            if ($collations !== []) {
                $arguments[] = 'collations: [' . implode(', ', $collations) . ']';
            }

            if (!empty($definition)) {
                yield $name => [$definition, $index->getType(), $lengths, $arguments];
            }
        }
    }

    public function getOptions(bool $skipAI): array
    {
        $options = [];
        foreach ($this->options as $name => $value) {
            /**
             * All options keys must be UPPERCASE!
             */
            $name = strtoupper($name);
            if ($skipAI && $name === 'AUTO_INCREMENT') {
                $value = '';
            }

            $options[] = sprintf('%s => %s', $this->wrapWithQuotes($name), $this->wrapText((string)$value));
        }

        return $options;
    }

    public function getReferences(bool $skipRefSchema = false): Generator
    {
        foreach ($this->references as $constraintName => $reference) {
            $referenceColumns = [];
            foreach ($reference->getColumns() as $column) {
                $referenceColumns[] = $this->wrapText($column);
            }

            $referencedColumns = [];
            foreach ($reference->getReferencedColumns() as $referencedColumn) {
                $referencedColumns[] = $this->wrapText($referencedColumn);
            }

            $referencesOptions = [];
            $referencedSchema = $reference->getReferencedSchema();
            if ($skipRefSchema === false && $referencedSchema !== null) {
                $referencesOptions[] = sprintf(
                    "'referencedSchema' => %s",
                    $this->wrapText($referencedSchema)
                );
            }

            yield $constraintName => array_merge($referencesOptions, [
                sprintf("'referencedTable' => %s", $this->wrapText($reference->getReferencedTable())),
                "'columns' => [" . implode(',', array_unique($referenceColumns)) . "]",
                "'referencedColumns' => [" . implode(',', array_unique($referencedColumns)) . "]",
                "'onUpdate' => " . $this->wrapWithQuotes((string) $reference->getOnUpdate()),
                "'onDelete' => " . $this->wrapWithQuotes((string) $reference->getOnDelete()),
            ]);
        }
    }

    /**
     * Wrap the value with quotes, as a PHP string literal. A backslash and the
     * quote are escaped. In double quotes, the "$" is also escaped.
     */
    public function wrapWithQuotes(string $columnName, string $quote = "'"): string
    {
        $special = $quote === '"' ? '\\"$' : '\\' . $quote;

        return $quote . addcslashes($columnName, $special) . $quote;
    }

    /**
     * The size of the column: the normal form of the dialect decides it (#342)
     */
    protected function getColumnSize(Column $column): null|int|string
    {
        return $column->getSize();
    }

    /**
     * The call of batchInsert() that loads the data file of the table, with each column
     */
    private function batchInsertBody(string $table): string
    {
        $quoteWrappedColumns = "\n";
        foreach ($this->getQuoteWrappedColumns() as $quoteWrappedColumn) {
            $quoteWrappedColumns .= "    $quoteWrappedColumn,\n";
        }

        return "\$this->batchInsert({$this->getTableNameConstant($table)}, [{$quoteWrappedColumns}]);";
    }

    /**
     * The lines of the definition of one column. The column before it gives the place of the
     * column ('after'); the first column has no column before it.
     *
     * @throws UnknownColumnTypeException
     */
    private function columnDefinition(Column $column, ?string $previous): array
    {
        $columnType = $column->getType();
        if (!isset($this->supportedColumnTypes[$columnType])) {
            throw new UnknownColumnTypeException($column);
        }

        $definition = [
            "'type' => Column::" . $this->supportedColumnTypes[$columnType],
        ];

        if ($column->hasDefault() && !$column->isAutoIncrement()) {
            $definition[] = "'default' => " . $this->wrapText((string) $column->getDefault(), '"');
        }

        if ($column->isDefaultExpression()) {
            $definition[] = "'defaultExpression' => true";
        }

        if ($column->getOnUpdate() !== null) {
            $definition[] = "'onUpdate' => " . $this->wrapWithQuotes($column->getOnUpdate(), '"');
        }

        // A generated column: its expression, and STORED (#525)
        if ($column->getGenerated() !== null) {
            $definition[] = "'generated' => " . $this->wrapText($column->getGenerated(), '"');
            if ($column->isStored()) {
                $definition[] = "'stored' => true";
            }
        }

        // The normal form keeps the flag where the columns hold the primary key (#342)
        if ($column->isPrimary()) {
            $definition[] = "'primary' => true";
        }

        if ($column->isUnsigned()) {
            $definition[] = "'unsigned' => true";
        }

        if ($column->isNotNull()) {
            $definition[] = "'notNull' => true";
        } elseif (!$column->isPrimary()) {
            // A primary key column cannot have NULL values.
            $definition[] = "'notNull' => false";
        }

        if ($column->isAutoIncrement()) {
            $definition[] = "'autoIncrement' => true";
        }

        /**
         * Define column size
         */
        $columnSize = $this->getColumnSize($column);
        if ($columnSize !== null) {
            $definition[] = "'size' => $columnSize";
        }

        if ($column->getScale()) {
            $definition[] = "'scale' => " . $column->getScale();
        }

        if ($column->getOptions() !== null) {
            $opts = implode(', ', array_map(
                fn($v) => $this->wrapText((string) $v),
                $column->getOptions()
            ));
            $definition[] = "'options' => [{$opts}]";
        }

        if ($column->getComment() !== '') {
            $definition[] = "'comment' => " . $this->wrapText($column->getComment(), '"');
        }

        /**
         * Aggregate column definition
         */
        $definition[] = $previous === null ?
            "'first' => true" :
            "'after' => " . $this->wrapText($previous);

        return $definition;
    }

    /**
     * The text as a PHP string literal: in double quotes, with an escape for
     * each byte that the pattern finds. A text with no such byte is in the
     * quote that the caller gives.
     *
     * @param non-empty-string $pattern
     */
    private function escapeText(string $value, string $pattern, string $quote): string
    {
        if (preg_match($pattern, $value) !== 1) {
            return $this->wrapWithQuotes($value, $quote);
        }

        $escaped = preg_replace_callback(
            $pattern,
            static fn(array $match): string => match ($match[0]) {
                "\n"    => '\n',
                "\r"    => '\r',
                "\t"    => '\t',
                default => '\x' . implode('\x', str_split(strtoupper(bin2hex($match[0])), 2)),
            },
            addcslashes($value, '\\"$')
        );

        return '"' . $escaped . '"';
    }

    /**
     * The name of each column of the data file as a PHP string literal (#539), in the order of
     * the columns: no generated column (#543)
     *
     * @return list<string>
     */
    private function getQuoteWrappedColumns(): array
    {
        return array_map(
            fn (string $name): string => $this->wrapText($name),
            Columns::fromIterable($this->columns)->dataNames()
        );
    }

    /**
     * Add the TABLE_NAME constant to the class one time, and give the
     * expression that the generated code uses for the table name. A table name
     * with a tag is the literal of wrapText(): the printer before
     * nette/php-generator 4.2.5 removed the tag of a name in a constant, and the
     * literal keeps the generated files the same (#554).
     */
    private function getTableNameConstant(string $table): string
    {
        if ($this->class !== null && !isset($this->class->getConstants()['TABLE_NAME'])) {
            $this->class->addConstant(
                'TABLE_NAME',
                preg_match('/' . self::TAG . '/', $table) === 1 ? new Literal($this->wrapText($table)) : $table
            );
        }

        return 'self::TABLE_NAME';
    }

    /**
     * A text or a name from the database, as a PHP string literal. The printer of
     * a method body changes some bytes, also in a string: it removes the tag of
     * a name (also the backslashes after it, and it can make a class name after
     * it shorter), and it changes a tab and a new line. A text with such a byte,
     * a control character or a Unicode line end is in double quotes, with an
     * escape for each such byte; for a tag, the escape of its first "*" (#509,
     * #523, #539, #554). A text that is not UTF-8, and with a Normalizer class
     * (ext-intl, or a polyfill that the application loads) a literal that is not
     * in NFC (also an escape before a combining mark), has an escape for each
     * byte from 0x80. The printer before nette/php-generator 4.2.5 also removed
     * a control character, changed a Unicode line end, stopped on a text that is
     * not UTF-8 and composed a literal to NFC: the escapes stay, so that the
     * generated files do not change. A text with no such byte is in the quote
     * that the caller gives.
     */
    private function wrapText(string $value, string $quote = "'"): string
    {
        // The C0 controls and DEL; in UTF-8, the C1 controls and U+2028, U+2029; a tag
        $pattern = '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]|' . self::TAG . '/';
        $literal = $this->escapeText($value, $pattern, $quote);
        if (
            preg_match('//u', $value) !== 1
            || (class_exists(Normalizer::class, false) && !normalizer_is_normalized($literal))
        ) {
            $literal = $this->escapeText($value, '/[\x00-\x1F\x7F-\xFF]|' . self::TAG . '/', $quote);
        }

        return $literal;
    }
}
