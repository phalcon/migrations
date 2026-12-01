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
use Nette\PhpGenerator\PhpFile;
use Nette\PhpGenerator\PhpNamespace;
use Nette\PhpGenerator\PsrPrinter;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\Db\UnknownColumnTypeException;
use Phalcon\Migrations\Exception\RuntimeException;
use Phalcon\Migrations\Generator\Snippet;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Version\ItemInterface;

use function addcslashes;
use function addslashes;
use function array_map;
use function array_merge;
use function array_replace;
use function array_unique;
use function fclose;
use function fopen;
use function fputcsv;
use function implode;
use function in_array;
use function is_bool;
use function is_string;
use function join;
use function method_exists;
use function sprintf;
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

    protected array $noSizeColumnTypes = [
        Column::TYPE_BLOB,
        Column::TYPE_BOOLEAN,
        Column::TYPE_DATE,
        Column::TYPE_DATETIME,
        Column::TYPE_DOUBLE,
        Column::TYPE_FLOAT,
        Column::TYPE_JSON,
        Column::TYPE_JSONB,
        Column::TYPE_LONGBLOB,
        Column::TYPE_LONGTEXT,
        Column::TYPE_MEDIUMBLOB,
        Column::TYPE_MEDIUMTEXT,
        Column::TYPE_TEXT,
        Column::TYPE_TIME,
        Column::TYPE_TIMESTAMP,
        Column::TYPE_TINYBLOB,
        Column::TYPE_TINYTEXT,
        Column::TYPE_UUID,
    ];

    protected array $noSizeColumnTypesPostgreSQL = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_BOOLEAN,
        Column::TYPE_INTEGER,
    ];

    /**
     * Numeric columns
     *
     * Used during exporting of data from table
     */
    protected array $numericColumns = [];

    protected array $numericColumnTypes = [
        Column::TYPE_BIGINTEGER,
        Column::TYPE_DECIMAL,
        Column::TYPE_INTEGER,
        Column::TYPE_MEDIUMINTEGER,
        Column::TYPE_SMALLINTEGER,
        Column::TYPE_TINYINTEGER,
    ];

    protected ?string $primaryColumnName = null;

    /**
     * Table columns wrapped with "'" single quote symbol
     */
    protected array $quoteWrappedColumns = [];
    protected array $supportedColumnTypes = [
        Column::TYPE_BIGINTEGER   => 'TYPE_BIGINTEGER',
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
        Column::TYPE_TINYBLOB     => 'TYPE_TINYBLOB',
        Column::TYPE_TINYINTEGER  => 'TYPE_TINYINTEGER',
        Column::TYPE_TINYTEXT     => 'TYPE_TINYTEXT',
        Column::TYPE_UUID         => 'TYPE_UUID',
        Column::TYPE_VARCHAR      => 'TYPE_VARCHAR',
    ];

    protected array $supportedColumnTypesMysql = [
        Column::TYPE_DOUBLE => 'TYPE_DOUBLE',
    ];

    protected array $supportedColumnTypesPgsql = [
        Column::TYPE_DOUBLE => 'TYPE_FLOAT',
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
            $quoteWrappedColumns = "\n";
            foreach ($this->quoteWrappedColumns as $quoteWrappedColumn) {
                $quoteWrappedColumns .= "    $quoteWrappedColumn,\n";
            }
            $body = "\$this->batchInsert({$this->getTableNameConstant($table)}, [{$quoteWrappedColumns}]);";

            $this->class?->addMethod('afterCreateTable')
                ->addComment("This method is called after the table was created\n")
                ->addComment(self::RETURN_VOID)
                ->setReturnType('void')
                ->setBody($body);
        }

        return $this;
    }

    public function addDown(string $table, $exportData = null, bool $shouldExportDataFromTable = false): self
    {
        $this->checkEntityExists();

        $body = "\n";
        if ($exportData === 'always' || $shouldExportDataFromTable) {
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
     * @throws UnknownColumnTypeException
     */
    public function addMorph(Snippet $snippet, string $table, bool $skipRefSchema = false, bool $skipAI = true): self
    {
        $this->checkEntityExists();

        $columns = [];
        foreach ($this->getColumns() as $columnName => $columnDefinition) {
            $definitions = implode(",\n                ", $columnDefinition);
            $columns[] = sprintf(
                $snippet->getColumnTemplate(),
                $this->wrapWithQuotes((string) $columnName),
                $definitions
            );
        }

        $indexes = [];
        foreach ($this->getIndexes() as $indexName => $indexDefinition) {
            [$fields, $indexType] = $indexDefinition;
            $definitions = implode(", ", $fields);
            $indexes[] = sprintf(
                $snippet->getIndexTemplate(),
                $this->wrapWithQuotes((string) $indexName),
                $definitions,
                $this->wrapWithQuotes((string) $indexType)
            );
        }

        $references = [];
        foreach ($this->getReferences($skipRefSchema) as $constraintName => $referenceDefinition) {
            $definitions = implode(",\n                ", $referenceDefinition);
            $references[] = sprintf(
                $snippet->getReferenceTemplate(),
                $this->wrapWithQuotes((string) $constraintName),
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

    public function addUp(string $table, $exportData = null, bool $shouldExportDataFromTable = false): self
    {
        $this->checkEntityExists();

        $body = "\n";
        if ($exportData === 'always' || $shouldExportDataFromTable) {
            $quoteWrappedColumns = "\n";
            foreach ($this->quoteWrappedColumns as $quoteWrappedColumn) {
                $quoteWrappedColumns .= "    $quoteWrappedColumn,\n";
            }
            $body = "\$this->batchInsert({$this->getTableNameConstant($table)}, [{$quoteWrappedColumns}]);";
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
            throw RuntimeException::migrationEntityEmpty();
        }
    }

    public function createDumpFiles(
        string $table,
        string $migrationPath,
        Connection|AdapterInterface $connection,
        ItemInterface $version,
        $exportData = null,
        bool $shouldExportDataFromTable = false
    ): self {
        $conn = $connection instanceof AdapterInterface
            ? $connection->getConnection()
            : $connection;

        $numericColumns = $this->getNumericColumns();
        if ($exportData === 'always' || $exportData === 'oncreate' || $shouldExportDataFromTable) {
            $fileHandler = fopen($migrationPath . $version->getVersion() . '/' . $table . '.dat', 'w');
            foreach ($conn->iterate($this->exportQuery($conn, $table)) as $row) {
                $data = [];
                foreach ($row as $key => $value) {
                    if (isset($numericColumns[$key])) {
                        if ($value === '' || $value === null) {
                            $data[] = 'NULL';
                        } else {
                            $data[] = $value;
                        }
                    } elseif (is_string($value)) {
                        // The text NULL is \NULL: the field NULL is a SQL NULL
                        $data[] = $value === 'NULL' ? '\\NULL' : addslashes($value);
                    } elseif (is_bool($value)) {
                        // A PostgreSQL boolean: 1 or 0, not an empty field for false
                        $data[] = (int) $value;
                    } else {
                        $data[] = $value ?? 'NULL';
                    }

                    unset($value);
                }

                fputcsv($fileHandler, $data, ',', '"', '\\');
                unset($row, $data);
            }

            fclose($fileHandler);
        }

        return $this;
    }

    /**
     * @param string $className Not used: a migration file returns an object of
     *                          an anonymous class. 6.0 removes the parameter.
     */
    public function createEntity(string $className, bool $recreate = false, string $namespace = ''): self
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
            throw RuntimeException::migrationEntityEmpty();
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
        $currentColumnName = null;
        if ($this->adapter === Migration::DB_ADAPTER_POSTGRESQL) {
            $supportedColumnTypes = array_replace($this->supportedColumnTypes, $this->supportedColumnTypesPgsql);
        } elseif ($this->adapter === Migration::DB_ADAPTER_MYSQL) {
            $supportedColumnTypes = array_replace($this->supportedColumnTypes, $this->supportedColumnTypesMysql);
        } else {
            $supportedColumnTypes = $this->supportedColumnTypes;
        }

        foreach ($this->columns as $column) {
            /** @var Column $column */

            $columnType = $column->getType();
            if (!isset($supportedColumnTypes[$columnType])) {
                throw UnknownColumnTypeException::forColumn($column);
            }

            if (in_array($columnType, $this->numericColumnTypes, true)) {
                $this->numericColumns[$column->getName()] = true;
            }

            $definition = [
                "'type' => Column::" . $supportedColumnTypes[$columnType],
            ];

            if ($column->hasDefault() && !$column->isAutoIncrement()) {
                $definition[] = "'default' => " . $this->wrapWithQuotes((string) $column->getDefault(), '"');
            }

            if ($column->isDefaultExpression()) {
                $definition[] = "'defaultExpression' => true";
            }

            if ($column->getOnUpdate() !== null) {
                $definition[] = "'onUpdate' => " . $this->wrapWithQuotes($column->getOnUpdate(), '"');
            }

            if ($this->adapter === Migration::DB_ADAPTER_POSTGRESQL && $column->isPrimary()) {
                $definition[] = "'primary' => true";
                $this->primaryColumnName = $column->getName();
            } elseif ($this->adapter === Migration::DB_ADAPTER_SQLITE && $column->isPrimary()) {
                // SQLite has no index for the primary key, so the columns keep it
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
                    fn($v) => $this->wrapWithQuotes((string) $v),
                    $column->getOptions()
                ));
                $definition[] = "'options' => [{$opts}]";
            }

            if ($column->getComment() !== '') {
                $definition[] = "'comment' => " . $this->wrapWithQuotes($column->getComment(), '"');
            }

            $this->quoteWrappedColumns[] = $this->wrapWithQuotes($column->getName());

            /**
             * Aggregate column definition
             */
            $definition[] = $currentColumnName === null ?
                "'first' => true" :
                "'after' => " . $this->wrapWithQuotes($currentColumnName);
            $currentColumnName = $column->getName();

            yield $column->getName() => $definition;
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
                $definition[] = $this->wrapWithQuotes($column);
            }

            if (!empty($definition)) {
                yield $name => [$definition, $index->getType()];
            }
        }
    }

    public function getNumericColumns(): array
    {
        return $this->numericColumns;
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

            $options[] = sprintf('%s => %s', $this->wrapWithQuotes($name), $this->wrapWithQuotes((string)$value));
        }

        return $options;
    }

    /**
     * Get Primary column name (if exists)
     */
    public function getPrimaryColumnName(): ?string
    {
        return $this->primaryColumnName;
    }

    public function getQuoteWrappedColumns(): array
    {
        return $this->quoteWrappedColumns;
    }

    public function getReferences(bool $skipRefSchema = false): Generator
    {
        foreach ($this->references as $constraintName => $reference) {
            $referenceColumns = [];
            foreach ($reference->getColumns() as $column) {
                $referenceColumns[] = $this->wrapWithQuotes($column);
            }

            $referencedColumns = [];
            foreach ($reference->getReferencedColumns() as $referencedColumn) {
                $referencedColumns[] = $this->wrapWithQuotes($referencedColumn);
            }

            $referencesOptions = [];
            $referencedSchema = $reference->getReferencedSchema();
            if ($skipRefSchema === false && $referencedSchema !== null) {
                $referencesOptions[] = sprintf(
                    "'referencedSchema' => %s",
                    $this->wrapWithQuotes($referencedSchema)
                );
            }

            yield $constraintName => array_merge($referencesOptions, [
                sprintf("'referencedTable' => %s", $this->wrapWithQuotes($reference->getReferencedTable())),
                "'columns' => [" . join(',', array_unique($referenceColumns)) . "]",
                "'referencedColumns' => [" . join(',', array_unique($referencedColumns)) . "]",
                "'onUpdate' => " . $this->wrapWithQuotes((string) $reference->getOnUpdate()),
                "'onDelete' => " . $this->wrapWithQuotes((string) $reference->getOnDelete()),
            ]);
        }
    }

    /**
     * Just wrap string with single quotes
     */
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
     * Get column size basing on its type
     */
    protected function getColumnSize(Column $column): null|int|string
    {
        $columnType = $column->getType();
        $columnsSize = $column->getSize();

        /**
         * Check Postgres
         */
        if (
            $this->adapter === Migration::DB_ADAPTER_POSTGRESQL &&
            in_array($columnType, $this->noSizeColumnTypesPostgreSQL)
        ) {
            return null;
        }

        if ($columnType === Column::TYPE_ENUM || $columnType === Column::TYPE_SET) {
            return null;
        }

        if (
            $this->adapter === Migration::DB_ADAPTER_MYSQL &&
            in_array($columnType, $this->numericColumnTypes)
        ) {
            return $columnsSize ?: null;
        }

        if (in_array($columnType, $this->noSizeColumnTypes)) {
            return null;
        }

        return $columnsSize ?: 1;
    }

    /**
     * The query of the data export: in the order of the primary key, when the
     * table has one, so that two exports of the same data give the same file
     */
    private function exportQuery(Connection $connection, string $table): string
    {
        $primary = [];
        foreach ($this->indexes as $index) {
            if (
                $index->getType() === Index::TYPE_PRIMARY
                || $index->getType() === Index::TYPE_PRIMARY_ALT
                || $index->getName() === 'PRIMARY'
            ) {
                $primary = $index->getColumns();
                break;
            }
        }

        // SQLite has no index for a primary key of one column
        if ($primary === []) {
            foreach ($this->columns as $column) {
                if ($column->isPrimary()) {
                    $primary[] = $column->getName();
                }
            }
        }

        $sql = 'SELECT * FROM ' . $connection->quoteIdentifier($table);
        if ($primary !== []) {
            $sql .= ' ORDER BY ' . implode(', ', array_map(
                static fn (string $column): string => $connection->quoteIdentifier($column),
                $primary
            ));
        }

        return $sql;
    }

    /**
     * Add the TABLE_NAME constant to the class one time, and give the
     * expression that the generated code uses for the table name.
     */
    private function getTableNameConstant(string $table): string
    {
        if ($this->class !== null && !isset($this->class->getConstants()['TABLE_NAME'])) {
            $this->class->addConstant('TABLE_NAME', $table);
        }

        return 'self::TABLE_NAME';
    }
}
