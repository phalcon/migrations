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

namespace Phalcon\Migrations\Tests\Unit\Migration\Action;

use Nette\PhpGenerator\PhpFile;
use Normalizer;
use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Connection;
use Phalcon\Migrations\Db\DataFile;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Db\Dialect\MysqlDialect;
use Phalcon\Migrations\Db\Dialect\PostgresqlDialect;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Db\Reference;
use Phalcon\Migrations\Exception\MigrationEntityEmpty;
use Phalcon\Migrations\Generator\Snippet;
use Phalcon\Migrations\Migration\Action\Generate;
use Phalcon\Migrations\Mvc\Model\Migration;
use Phalcon\Migrations\Tests\AbstractTestCase;
use Phalcon\Migrations\Utils\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionMethod;
use ReflectionParameter;

use function array_column;
use function array_filter;
use function array_map;
use function array_search;
use function class_exists;
use function constant;
use function count;
use function current;
use function file_get_contents;
use function file_put_contents;
use function in_array;
use function is_array;
use function iterator_to_array;
use function method_exists;
use function mkdir;
use function property_exists;
use function str_replace;
use function strpos;
use function substr_count;
use function token_get_all;

use const T_STRING;
use const TOKEN_PARSE;

final class GenerateTest extends AbstractTestCase
{
    public static function tableNameProvider(): array
    {
        return [
            'space'           => ['foo bar'],
            'quote'           => ["o'brien"],
            'hyphen'          => ['foo-bar'],
            'digit'           => ['1table'],
            // The tag of a name of the printer (#554)
            'tag'             => ['t/*(n*/Foo'],
            'tag and a quote' => ["t/*(n*/\\'.PHP_EOL./*(n*/\\'b"],
        ];
    }

    public static function upExportDataProvider(): array
    {
        return [
            'always'            => ['always', false],
            'export from table' => [null, true],
        ];
    }

    public function testAddAfterCreateTableWithOnCreate(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        foreach ($class->getColumns() as $name => $def) {
        }
        $class->addAfterCreateTable('test_table', 'oncreate');

        $code = $class->getCode();

        $this->assertStringContainsString('afterCreateTable', $code);
        $this->assertStringContainsString(
            "\$this->batchInsert(self::TABLE_NAME, [\n            'id',\n            'name',\n        ]);",
            $code
        );
    }

    public function testAddAfterCreateTableWithoutOnCreate(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $class->addAfterCreateTable('test_table', null);

        $this->assertInstanceOf(PhpFile::class, $class->getEntity());
    }

    public function testAddDownGeneratesDownMethod(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $class->addDown('test_table');

        $code = $class->getCode();

        $this->assertStringContainsString('function down', $code);
        // No data by default
        $this->assertStringNotContainsString('batchDelete', $code);
    }

    public function testAddDownWithAlwaysExportData(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $class->addDown('test_table', 'always');

        $code = $class->getCode();

        $this->assertStringContainsString('batchDelete', $code);
    }

    public function testAddDropMorphDropsTheTable(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();

        $code = $class->addDropMorph('test_table')->getCode();

        $this->assertStringContainsString("public const TABLE_NAME = 'test_table';", $code);
        $this->assertStringContainsString(
            "public function morph(): void\n    {\n        \$this->dropTable(self::TABLE_NAME);\n    }",
            $code
        );
        $this->assertStringNotContainsString('morphTable', $code);
        $this->assertStringNotContainsString('function up', $code);
        $this->assertStringNotContainsString('function down', $code);
        token_get_all($code, TOKEN_PARSE);
    }

    public function testAddMethodsThrowWhenEntityNotCreated(): void
    {
        $calls = [
            'addAfterCreateTable' => fn (Generate $class) => $class->addAfterCreateTable('test_table', 'oncreate'),
            'addDown'             => fn (Generate $class) => $class->addDown('test_table'),
            'addDropMorph'        => fn (Generate $class) => $class->addDropMorph('test_table'),
            'addMorph'            => fn (Generate $class) => $class->addMorph(new Snippet(), 'test_table'),
            'addUp'               => fn (Generate $class) => $class->addUp('test_table'),
            'checkEntityExists'   => fn (Generate $class) => $class->checkEntityExists(),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call(new Generate('mysql'));
                $this->fail('No exception for ' . $name);
            } catch (MigrationEntityEmpty $exception) {
                $this->assertSame('Migration entity is empty. Call Generate::createEntity()', $exception->getMessage());
            }
        }
    }

    public function testAddMorphGeneratesMorphMethod(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        $class->addMorph(new Snippet(), 'test_table');

        $code = $class->getCode();

        $this->assertStringContainsString('morph', $code);
        $this->assertStringContainsString('test_table', $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/227
     */
    public function testAddMorphKeepsEmptyIndexesAndReferences(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        $class->addMorph(new Snippet(), 'test_table');

        $code = $class->getCode();

        $this->assertStringContainsString("'indexes' => [],", $code);
        $this->assertStringContainsString("'references' => [],", $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/107
     */
    public function testAddMorphUsesTheTableNameConstant(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        $class->addMorph(new Snippet(), 'test_table');

        $code = $class->getCode();

        $this->assertStringContainsString("public const TABLE_NAME = 'test_table';", $code);
        $this->assertStringContainsString('$this->morphTable(self::TABLE_NAME, [', $code);
        $this->assertStringNotContainsString("morphTable('test_table'", $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/107
     */
    public function testAddMorphWritesPartsInOrderWithDefaults(): void
    {
        $columns    = [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])];
        $indexes    = [new Index('id_index', ['id'], '')];
        $references = [
            'fk_test' => new Reference('fk_test', [
                'referencedTable'   => 'parent',
                'referencedSchema'  => 'public',
                'columns'           => ['id'],
                'referencedColumns' => ['id'],
            ]),
        ];
        $options = ['auto_increment' => '7', 'engine' => 'InnoDB'];
        $class   = new Generate('mysql', $columns, $indexes, $references, $options);
        $class->createEntity();

        // The defaults: the referenced schema is written, the auto increment value is not
        $code = $class->addMorph(new Snippet(), 'test_table')->getCode();

        $this->assertStringContainsString("'referencedSchema' => 'public'", $code);
        $this->assertStringContainsString("'AUTO_INCREMENT' => ''", $code);
        $this->assertLessThan(strpos($code, "'indexes' => ["), strpos($code, "'columns' => ["));
        $this->assertLessThan(strpos($code, "'references' => ["), strpos($code, "'indexes' => ["));
        $this->assertLessThan(strpos($code, "'options' => ["), strpos($code, "'references' => ["));
    }

    public function testAddUpAndDownUseTheTableNameConstant(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        $class->addMorph(new Snippet(), 'test_table')
              ->addUp('test_table', 'always')
              ->addDown('test_table', 'always')
              ->addAfterCreateTable('test_table', 'oncreate');

        $code = $class->getCode();

        $this->assertSame(1, substr_count($code, 'const TABLE_NAME'));
        $this->assertSame(2, substr_count($code, '$this->batchInsert(self::TABLE_NAME, ['));
        $this->assertStringContainsString('$this->batchDelete(self::TABLE_NAME);', $code);
    }

    /**
     * The column list of batchInsert() does not depend on a read of the columns before it
     */
    public function testAddUpBeforeAddMorphListsEachColumn(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        $class->addUp('test_table', 'always');

        $this->assertStringContainsString(
            "\$this->batchInsert(self::TABLE_NAME, [\n            'id',\n            'name',\n        ]);",
            $class->getCode()
        );
    }

    public function testAddUpGeneratesUpMethod(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $class->addUp('test_table');

        $code = $class->getCode();

        $this->assertStringContainsString('function up', $code);
        // No data by default
        $this->assertStringNotContainsString('batchInsert', $code);
    }

    #[DataProvider('upExportDataProvider')]
    public function testAddUpWithExportDataWritesEachColumn(?string $exportData, bool $fromTable): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'size' => 11, 'notNull' => true]),
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        $class->createEntity();
        foreach ($class->getColumns() as $name => $def) {
        }
        $class->addUp('test_table', $exportData, $fromTable);

        $this->assertStringContainsString(
            "\$this->batchInsert(self::TABLE_NAME, [\n            'id',\n            'name',\n        ]);",
            $class->getCode()
        );
    }

    public function testCheckEntityExistsThrowsWhenEntityNotCreated(): void
    {
        $class = new Generate('mysql');

        $this->expectException(MigrationEntityEmpty::class);

        $class->getEntity();
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public function testColumnHasDefault(): void
    {
        $expected           = "'default' => \"0\"";
        $columnsWithDefault = [
            new Column('column_default', [
                'type'    => Column::TYPE_INTEGER,
                'size'    => 10,
                'notNull' => true,
                'default' => 0,
            ]),
        ];

        $columnsWithDefaultAndAI = [
            new Column('column_ai', [
                'type'          => Column::TYPE_INTEGER,
                'size'          => 10,
                'notNull'       => true,
                'autoIncrement' => true,
                'first'         => true,
                'primary'       => true,
                'default'       => 0,
            ]),
        ];

        $class1 = new Generate(Migration::DB_ADAPTER_MYSQL, $columnsWithDefault);
        $class2 = new Generate(Migration::DB_ADAPTER_MYSQL, $columnsWithDefaultAndAI);
        $class3 = new Generate(Migration::DB_ADAPTER_POSTGRESQL, $columnsWithDefault);
        $class4 = new Generate(Migration::DB_ADAPTER_POSTGRESQL, $columnsWithDefaultAndAI);
        $class5 = new Generate(Migration::DB_ADAPTER_SQLITE, $columnsWithDefault);
        $class6 = new Generate(Migration::DB_ADAPTER_SQLITE, $columnsWithDefaultAndAI);

        $array1 = current(iterator_to_array($class1->getColumns()));
        $array2 = current(iterator_to_array($class2->getColumns()));
        $array3 = current(iterator_to_array($class3->getColumns()));
        $array4 = current(iterator_to_array($class4->getColumns()));
        $array5 = current(iterator_to_array($class5->getColumns()));
        $array6 = current(iterator_to_array($class6->getColumns()));

        $this->assertSame($expected, $array1[1]);
        $this->assertFalse(in_array($expected, $array2));
        $this->assertSame($expected, $array3[1]);
        $this->assertFalse(in_array($expected, $array4));
        $this->assertSame($expected, $array5[1]);
        $this->assertFalse(in_array($expected, $array6));
    }

    /**
     * @throws UnknownColumnTypeException
     *
     * @see https://github.com/phalcon/migrations/issues/113
     */
    public function testColumnHasDefaultExpression(): void
    {
        $columns = [
            new Column('id', [
                'type'              => Column::TYPE_UUID,
                'notNull'           => true,
                'default'           => 'gen_random_uuid()',
                'defaultExpression' => true,
            ]),
        ];

        $class  = new Generate('postgresql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $this->assertContains("'default' => \"gen_random_uuid()\"", $result['id']);
        $this->assertContains("'defaultExpression' => true", $result['id']);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/258
     */
    public function testColumnHasOnUpdate(): void
    {
        $columns = [
            new Column('updated', [
                'type'     => Column::TYPE_TIMESTAMP,
                'notNull'  => false,
                'default'  => 'CURRENT_TIMESTAMP',
                'onUpdate' => 'CURRENT_TIMESTAMP',
            ]),
        ];

        $class  = new Generate('mysql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $this->assertContains("'onUpdate' => \"CURRENT_TIMESTAMP\"", $result['updated']);
    }

    public function testConstructMysql(): void
    {
        $adapter = 'mysql';
        $class   = new Generate($adapter);

        $this->assertSame($adapter, $class->getAdapter());
        $this->assertIsObject($class->getColumns());
        $this->assertIsObject($class->getIndexes());
        $this->assertIsObject($class->getReferences());
        $this->assertIsArray($class->getOptions(false));
        $this->assertNull($class->getPrimaryColumnName());
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public function testConstructPostgresql(): void
    {
        $adapter = 'postgresql';
        $class   = new Generate($adapter);

        $this->assertSame($adapter, $class->getAdapter());
        $this->assertIsObject($class->getColumns());
        $this->assertIsObject($class->getIndexes());
        $this->assertIsObject($class->getReferences());
        $this->assertIsArray($class->getOptions(false));
        $this->assertNull($class->getPrimaryColumnName());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/415
     */
    public function testCreateEntityHasNoClassNameParameter(): void
    {
        $parameters = (new ReflectionMethod(Generate::class, 'createEntity'))->getParameters();

        $this->assertSame(
            ['recreate', 'namespace'],
            array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters)
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/87
     */
    public function testCreateEntityHasStrictTypes(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();

        $this->assertStringContainsString('declare(strict_types=1);', $class->getCode());
        $this->assertTrue($class->getEntity()->hasStrictTypes());
    }

    public function testCreateEntityIsIdempotent(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $first = $class->getEntity();
        $class->createEntity();

        $this->assertSame($first, $class->getEntity());
    }

    public function testCreateEntityReturnsPhpFile(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();

        $entity = $class->getEntity();

        $this->assertInstanceOf(PhpFile::class, $entity);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/41
     */
    public function testCreateEntityWithNamespace(): void
    {
        $class = new Generate('mysql');
        $class->createEntity(false, 'App\\Migrations');

        $code = $class->getCode();

        $this->assertStringContainsString("namespace App\\Migrations;\n\nuse Phalcon\\Migrations\\Db\\Column;", $code);
        $this->assertStringContainsString('use Phalcon\\Migrations\\Mvc\\Model\\Migration;', $code);
        $this->assertStringContainsString("\nreturn new class extends Migration {\n", $code);
        $this->assertStringNotContainsString('TestMigration', $code);
    }

    public function testCreateEntityWithRecreateFlagCreatesNewEntity(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();
        $first = $class->getEntity();

        $class->createEntity(true);
        $second = $class->getEntity();

        $this->assertNotSame($first, $second);
    }

    /**
     * DataFile writes the data files: Generate gives only the query
     *
     * @see https://github.com/phalcon/migrations/issues/345
     */
    public function testDataExportMethodsAreRemoved(): void
    {
        $this->assertFalse(method_exists(Generate::class, 'createDumpFiles'));
        $this->assertFalse(method_exists(Generate::class, 'getNumericColumns'));
        $this->assertFalse(property_exists(Generate::class, 'numericColumns'));
        $this->assertFalse(property_exists(Generate::class, 'numericColumnTypes'));
        $this->assertTrue((new ReflectionMethod(Generate::class, 'exportQuery'))->isPublic());
    }

    /**
     * The rows in the order of the primary key: two exports of the same data
     * give the same file
     *
     * @see https://github.com/phalcon/migrations/issues/329
     */
    public function testExportQueryOrdersByThePrimaryKey(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => ':memory:'],
        ]));
        // A text primary key: SQLite gives the rows in the order of the inserts
        $connection->execute('CREATE TABLE dump_order (code TEXT NOT NULL PRIMARY KEY, n INTEGER)');
        $connection->execute("INSERT INTO dump_order VALUES ('c', 3), ('a', 1), ('b', 2)");
        $columns = [
            new Column('code', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true, 'primary' => true]),
            new Column('n', ['type' => Column::TYPE_INTEGER, 'notNull' => false]),
        ];
        $dir = $this->getOutputDir('generate-dump-order');

        // The primary key from the column, and from an index of each kind
        $generates = [
            '1.0.0' => new Generate('sqlite', $columns),
            '1.0.1' => new Generate('sqlite', [], [new Index('pk_order', ['code'], Index::TYPE_PRIMARY)]),
            '1.0.2' => new Generate('sqlite', [], [new Index('pk_order', ['code'], Index::TYPE_PRIMARY_ALT)]),
            '1.0.3' => new Generate('sqlite', [], [new Index('PRIMARY', ['code'], '')]),
        ];
        foreach ($generates as $version => $generate) {
            mkdir($dir . '/' . $version);
            (new DataFile(DataFile::path($dir . '/', $version, 'dump_order')))->write(
                $connection->iterate($generate->exportQuery($connection, 'dump_order')),
                []
            );

            $this->assertSame("a,1\nb,2\nc,3\n", file_get_contents($dir . '/' . $version . '/dump_order.dat'));
        }
    }

    /**
     * The ORDER BY has the columns of the primary index, not of an index before it, in quotes
     *
     * @see https://github.com/phalcon/migrations/issues/345
     */
    public function testExportQueryQuotesTheColumnsOfThePrimaryIndex(): void
    {
        $connection = Connection::fromConfig(Config::fromArray([
            'database' => ['adapter' => 'sqlite', 'dbname' => ':memory:'],
        ]));
        $generate   = new Generate('sqlite', [], [
            new Index('idx_n', ['n'], ''),
            new Index('pk_order', ['code', 'n'], Index::TYPE_PRIMARY),
        ]);

        $this->assertSame(
            'SELECT * FROM "dump_order" ORDER BY "code", "n"',
            $generate->exportQuery($connection, 'dump_order')
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/225
     */
    public function testGeneratedCodeEscapesValues(): void
    {
        $columns    = [
            new Column("o'id", ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'first' => true]),
            new Column('note', [
                'type'    => Column::TYPE_VARCHAR,
                'size'    => 50,
                'notNull' => true,
                'default' => 'say "hi" $x \\n',
                'comment' => 'cost in $USD "net" \\',
                'after'   => "o'id",
            ]),
            new Column('state', [
                'type'    => Column::TYPE_ENUM,
                'options' => ['a"b', "c'd"],
                'notNull' => true,
                'after'   => 'note',
            ]),
        ];
        // The adapters give the indexes and the references by name
        $indexes    = ["idx'note" => new Index("idx'note", ['note'], '')];
        $references = [
            "fk'ref" => new Reference("fk'ref", [
                'referencedTable'   => "other'table",
                'columns'           => ["o'id"],
                'referencedColumns' => ["ref'id"],
                'onUpdate'          => 'CASCADE',
                'onDelete'          => 'CASCADE',
            ]),
        ];

        $class = new Generate('mysql', $columns, $indexes, $references, ['TABLE_COLLATION' => "x'y"]);
        $class->createEntity();
        $class->addMorph(new Snippet(), "o'brien")
              ->addUp("o'brien", 'always')
              ->addDown("o'brien", 'always');

        $code = $class->getCode();

        // Throws a ParseError when the generated code is not valid PHP
        token_get_all($code, TOKEN_PARSE);

        $this->assertStringContainsString("public const TABLE_NAME = 'o\\'brien';", $code);
        $this->assertStringContainsString("'o\\'id'", $code);
        $this->assertStringContainsString("'default' => \"say \\\"hi\\\" \\\$x \\\\n\"", $code);
        $this->assertStringContainsString("'comment' => \"cost in \\\$USD \\\"net\\\" \\\\\"", $code);
        $this->assertStringContainsString("'options' => ['a\"b', 'c\\'d']", $code);
        $this->assertStringContainsString("'after' => 'o\\'id'", $code);
        $this->assertStringContainsString("new Index('idx\\'note'", $code);
        $this->assertStringContainsString("'fk\\'ref'", $code);
        $this->assertStringContainsString("'referencedTable' => 'other\\'table'", $code);
        $this->assertStringContainsString("'referencedColumns' => ['ref\\'id']", $code);
        $this->assertStringContainsString("'TABLE_COLLATION' => 'x\\'y'", $code);
    }

    /**
     * With no Normalizer class, a text that is not in NFC keeps its form (#523):
     * the printer before nette/php-generator 4.2.5 composed such a text only with
     * ext-intl. A new process has no Normalizer class that an earlier test loaded.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetCodeKeepsATextThatIsNotNfcWithNoIntl(): void
    {
        if (class_exists(Normalizer::class, false)) {
            $this->markTestSkipped('With a Normalizer class, the file has escapes for such a text');
        }

        $columns = [new Column('decomposed', ['type' => Column::TYPE_TEXT, 'comment' => "e\u{0301}"])];

        $class = new Generate('postgresql', $columns);
        $class->createEntity();
        $code = $class->addMorph(new Snippet(), 'test_table')->getCode();

        $this->assertStringContainsString("'comment' => \"e\u{0301}\"", $code);
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/87
     */
    public function testGetCodeReturnsAnonymousClass(): void
    {
        $class = new Generate('mysql');
        $class->createEntity();

        $code = $class->getCode();

        $this->assertStringStartsWith(
            "<?php\n\ndeclare(strict_types=1);\n\nuse Phalcon\\Migrations\\Db\\Column;",
            $code
        );
        // PSR-12: a docblock above "return" is read as a file docblock in the wrong place
        $this->assertStringContainsString(
            "\n\n// The migration of the table in TABLE_NAME\nreturn new class extends Migration {\n",
            $code
        );
        $this->assertStringNotContainsString('/**', $code);
        $this->assertStringEndsWith("};\n", $code);
        $this->assertStringNotContainsString('TestMigration', $code);

        // Throws a ParseError when the generated code is not valid PHP
        token_get_all($code, TOKEN_PARSE);
    }

    /**
     * A table name that a class name cannot have gives a file that runs (B27)
     *
     * @see https://github.com/phalcon/migrations/issues/87
     */
    #[DataProvider('tableNameProvider')]
    public function testGetCodeRunsForAnyTableName(string $table): void
    {
        $class = new Generate('mysql', [new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true])]);
        $class->createEntity();
        $class->addMorph(new Snippet(), $table);

        $fileName = $this->getOutputDir('issue-87-names') . '/' . $this->dataName() . '.php';
        file_put_contents($fileName, $class->getCode());
        $migration = include $fileName;

        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertSame($table, constant($migration::class . '::TABLE_NAME'));
    }

    public function testGetCodeThrowsWhenEntityNotCreated(): void
    {
        $class = new Generate('mysql');

        $this->expectException(MigrationEntityEmpty::class);
        $this->expectExceptionMessage('Migration entity is empty. Call Generate::createEntity()');

        $class->getCode();
    }

    /**
     * With a Normalizer class, a name that is not in NFC has an escape for each
     * byte from 0x80, as the printer before nette/php-generator 4.2.5 composed it
     * (#539). The test loads the class in a new process: ext-intl, or the Symfony
     * polyfill.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetCodeWritesTheBytesOfANameThatIsNotNfc(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $code = $this->codeWithNames("e\u{0301}");

        $this->assertTheNames('e\xCC\x81', $code);
        $this->assertStringNotContainsString("c\u{00E9}", $code);
    }

    /**
     * A name that is not UTF-8 has an escape for each byte from 0x80, as the
     * printer before nette/php-generator 4.2.5 stopped on it (#539)
     */
    public function testGetCodeWritesTheBytesOfANameThatIsNotUtf8(): void
    {
        $this->assertTheNames('\xFF', $this->codeWithNames("\xFF"));
    }

    /**
     * The printer of the file removes the tag of a name (nette Helpers::tagName()), also in a
     * string: such a name has an escape for the first "*" of the tag (#554)
     */
    public function testGetCodeWritesTheBytesOfANameWithATag(): void
    {
        $this->assertTheNames('/\x2A(n*/Foo', $this->codeWithNames('/*(n*/Foo'));
    }

    /**
     * With a Normalizer class, a name with the tag of a name that is not in NFC has the two
     * escapes (#539, #554). The test loads the class in a new process: ext-intl, or the Symfony
     * polyfill.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetCodeWritesTheBytesOfANameWithATagThatIsNotNfc(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $this->assertTheNames('/\x2A(n*/Fooe\xCC\x81', $this->codeWithNames("/*(n*/Fooe\u{0301}"));
    }

    /**
     * A name with the tag of a name and a byte that is not UTF-8 has the two escapes (#539, #554)
     */
    public function testGetCodeWritesTheBytesOfANameWithATagThatIsNotUtf8(): void
    {
        $this->assertTheNames('/\x2A(n*/Foo\xFF', $this->codeWithNames("/*(n*/Foo\xFF"));
    }

    /**
     * With a Normalizer class, a text that is not in NFC has an escape for each
     * byte from 0x80, as the printer before nette/php-generator 4.2.5 composed it
     * (#523). The test loads the class in a new process: ext-intl, or the Symfony
     * polyfill.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testGetCodeWritesTheBytesOfATextThatIsNotNfc(): void
    {
        if (!class_exists(Normalizer::class)) {
            $this->markTestSkipped('No ext-intl and no polyfill of Normalizer');
        }

        $columns = [
            new Column('decomposed', ['type' => Column::TYPE_TEXT, 'comment' => "e\u{0301}"]),
            new Column('composed', ['type' => Column::TYPE_TEXT, 'comment' => "\u{00E9}"]),
            new Column('mixed', ['type' => Column::TYPE_TEXT, 'comment' => "e\u{0301}\nb"]),
            // The text is NFC, but the "n" of the escape composes with the mark
            new Column('mark', ['type' => Column::TYPE_TEXT, 'comment' => "a\n\u{0301}b"]),
        ];

        $class = new Generate('postgresql', $columns);
        $class->createEntity();
        $code = $class->addMorph(new Snippet(), 'test_table')->getCode();

        $this->assertStringContainsString('\'comment\' => "e\xCC\x81"', $code);
        $this->assertStringContainsString("'comment' => \"\u{00E9}\"", $code);
        $this->assertStringContainsString('\'comment\' => "e\xCC\x81\nb"', $code);
        $this->assertStringContainsString('\'comment\' => "a\n\xCC\x81b"', $code);
    }

    /**
     * A text that is not UTF-8 has an escape for each byte from 0x80, as the
     * printer before nette/php-generator 4.2.5 stopped on it (#523)
     */
    public function testGetCodeWritesTheBytesOfATextThatIsNotUtf8(): void
    {
        $columns = [
            new Column('bad', ['type' => Column::TYPE_TEXT, 'comment' => "a\xFFb"]),
            new Column('good', ['type' => Column::TYPE_TEXT, 'comment' => "\u{00E9}"]),
            new Column('mixed', ['type' => Column::TYPE_TEXT, 'comment' => "a\xFF\nb"]),
        ];

        $class = new Generate('postgresql', $columns);
        $class->createEntity();
        $code = $class->addMorph(new Snippet(), 'test_table')->getCode();

        $this->assertStringContainsString('\'comment\' => "a\xFFb"', $code);
        $this->assertStringContainsString("'comment' => \"\u{00E9}\"", $code);
        $this->assertStringContainsString('\'comment\' => "a\xFF\nb"', $code);
    }

    /**
     * The printer of the file removes the tag of a name (nette Helpers::tagName()) and, with the
     * namespace of the file, the backslashes after it, also in a string: a quote after them ended
     * the string, and the rest of the text was code. Such a text or name has an escape for the
     * first "*" of the tag. A text like a tag that is not a tag keeps its quotes (#554).
     */
    public function testGetCodeWritesTheBytesOfATextWithATag(): void
    {
        $columns = [
            new Column('n', ['type' => Column::TYPE_TEXT, 'comment' => 'see /*(n*/Foo']),
            new Column('c', ['type' => Column::TYPE_TEXT, 'comment' => '/*(c*/Bar']),
            new Column('f', ['type' => Column::TYPE_TEXT, 'comment' => '/*(f*/baz']),
            new Column('quote', ['type' => Column::TYPE_TEXT, 'comment' => "a/*(n*/\\\".PHP_EOL./*(n*/\\\"b"]),
            new Column("x/*(n*/\\'.PHP_EOL./*(n*/\\'y", ['type' => Column::TYPE_TEXT]),
            new Column('other', ['type' => Column::TYPE_TEXT, 'comment' => '/*(x*/Foo']),
            new Column('round', ['type' => Column::TYPE_TEXT, 'comment' => '/*(n)*/Foo']),
        ];

        $class = new Generate('postgresql', $columns);
        $class->createEntity();
        $code = $class->addMorph(new Snippet(), 'test_table')->getCode();

        $this->assertStringContainsString('\'comment\' => "see /\x2A(n*/Foo"', $code);
        $this->assertStringContainsString('\'comment\' => "/\x2A(c*/Bar"', $code);
        $this->assertStringContainsString('\'comment\' => "/\x2A(f*/baz"', $code);
        $this->assertStringContainsString(
            <<<'PHP'
            'comment' => "a/\x2A(n*/\\\".PHP_EOL./\x2A(n*/\\\"b"
            PHP,
            $code
        );
        $this->assertStringContainsString(
            <<<'PHP'
            "x/\x2A(n*/\\'.PHP_EOL./\x2A(n*/\\'y"
            PHP,
            $code
        );
        $this->assertStringContainsString('\'comment\' => "/*(x*/Foo"', $code);
        $this->assertStringContainsString('\'comment\' => "/*(n)*/Foo"', $code);

        // Throws a ParseError when the generated code is not valid PHP
        $tokens = token_get_all($code, TOKEN_PARSE);
        $names  = array_column(
            array_filter($tokens, static fn (array|string $token): bool => is_array($token) && $token[0] === T_STRING),
            1
        );
        $this->assertNotContains('PHP_EOL', $names);
    }

    /**
     * A column with no size has no size in the file (#390: was the size 1)
     */
    public function testGetColumnSizeOfColumnWithNoSize(): void
    {
        $class = new Generate('postgresql', [new Column('code', ['type' => Column::TYPE_VARCHAR, 'notNull' => true])]);

        foreach (iterator_to_array($class->getColumns())['code'] as $item) {
            $this->assertStringNotContainsString("'size'", $item);
        }
    }

    public function testGetColumnSizeSkipsForEnumType(): void
    {
        $columns = [
            new Column('status', ['type' => Column::TYPE_ENUM, 'notNull' => true]),
        ];

        $class  = new Generate('mysql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $found = false;
        foreach ($result['status'] as $item) {
            if (strpos($item, "'size'") !== false) {
                $found = true;
            }
        }
        $this->assertFalse($found, 'ENUM column should have no size');
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/155
     */
    public function testGetColumnSizeSkipsForJsonTypes(): void
    {
        foreach (['mysql' => Column::TYPE_JSON, 'postgresql' => Column::TYPE_JSONB] as $adapter => $type) {
            $class = new Generate($adapter, [new Column('doc', ['type' => $type, 'notNull' => false])]);
            foreach ($class->getColumns() as $definition) {
                foreach ($definition as $item) {
                    $this->assertStringNotContainsString("'size'", $item, $type . ' column should have no size');
                }
            }
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/218
     */
    public function testGetColumnSizeSkipsForMysqlBoolean(): void
    {
        // The normal form of MySQL has no size for a BOOLEAN (#342)
        $columns = [
            (new MysqlDialect())->normalizeColumn(
                new Column('active', ['type' => Column::TYPE_BOOLEAN, 'size' => 3, 'notNull' => true])
            ),
        ];

        $class  = new Generate('mysql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $found = false;
        foreach ($result['active'] as $item) {
            if (strpos($item, "'size'") !== false) {
                $found = true;
            }
        }
        $this->assertFalse($found, 'BOOLEAN column in MySQL should have no size');
    }

    public function testGetColumnSizeSkipsForPostgresqlNoSizeTypes(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
        ];

        $class  = new Generate('postgresql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $found = false;
        foreach ($result['id'] as $item) {
            if (strpos($item, "'size'") !== false) {
                $found = true;
            }
        }
        $this->assertFalse($found, 'Integer column in PostgreSQL should have no size');
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/155
     */
    public function testGetColumnSizeSkipsForSet(): void
    {
        // The normal form of MySQL has no size for a SET (#342)
        $columns = [
            (new MysqlDialect())->normalizeColumn(new Column('os', [
                'type'    => Column::TYPE_SET,
                'size'    => 11,
                'notNull' => true,
                'options' => ['Android', 'iOS'],
            ])),
        ];

        $class  = new Generate('mysql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $this->assertContains("'type' => Column::TYPE_SET", $result['os']);
        $this->assertContains("'options' => ['Android', 'iOS']", $result['os']);
        foreach ($result['os'] as $item) {
            $this->assertStringNotContainsString("'size'", $item, 'SET column should have no size');
        }
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/105
     */
    public function testGetColumnSizeSkipsForUuid(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_UUID, 'notNull' => true]),
        ];

        $class  = new Generate('postgresql', $columns);
        $result = [];
        foreach ($class->getColumns() as $name => $def) {
            $result[$name] = $def;
        }

        $this->assertContains("'type' => Column::TYPE_UUID", $result['id']);
        foreach ($result['id'] as $item) {
            $this->assertStringNotContainsString("'size'", $item, 'UUID column should have no size');
        }
    }

    /**
     * Generate prints the column that it gets: the normal form decides the size
     * and the primary flag (#342)
     */
    public function testGetColumnsPrintsTheColumnThatItGets(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('body', ['type' => Column::TYPE_TEXT, 'size' => 65535, 'notNull' => true]),
        ];

        foreach (['mysql', 'postgresql', 'sqlite'] as $adapter) {
            $printed = iterator_to_array((new Generate($adapter, $columns))->getColumns());
            $this->assertContains("'primary' => true", $printed['id'], $adapter);
            $this->assertContains("'size' => 65535", $printed['body'], $adapter);
        }
    }

    public function testGetColumnsTypeAndPrimaryOfEachAdapter(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('rate', ['type' => Column::TYPE_DOUBLE, 'notNull' => true]),
        ];

        // Migration::generate() gives Generate the normal form of each column (#342)
        $normal = static fn (DialectInterface $dialect): array => array_map(
            static fn (Column $column): Column => $dialect->normalizeColumn($column),
            $columns
        );
        $mysql  = iterator_to_array((new Generate('mysql', $normal(new MysqlDialect())))->getColumns());
        $pgsql  = iterator_to_array((new Generate('postgresql', $normal(new PostgresqlDialect())))->getColumns());

        // MySQL keeps the primary key in the indexes; PostgreSQL keeps DOUBLE (#389: was FLOAT)
        $this->assertNotContains("'primary' => true", $mysql['id']);
        $this->assertContains("'type' => Column::TYPE_DOUBLE", $mysql['rate']);
        $this->assertContains("'primary' => true", $pgsql['id']);
        $this->assertContains("'type' => Column::TYPE_DOUBLE", $pgsql['rate']);
    }

    /**
     * A default and a comment have the escapes of an ENUM value (#523). The
     * printer also removes the spaces before a new line.
     */
    public function testGetColumnsWritesTheEscapesOfADefaultAndAComment(): void
    {
        $columns = [
            new Column('t', [
                'type'    => Column::TYPE_TEXT,
                'default' => "a\nb\tc\x1Ad",
                'comment' => "x  \ny",
            ]),
            new Column('p', [
                'type'    => Column::TYPE_TEXT,
                'default' => 'plain',
                'comment' => 'note',
            ]),
        ];

        $columns = iterator_to_array((new Generate('postgresql', $columns))->getColumns());

        $this->assertContains('\'default\' => "a\nb\tc\x1Ad"', $columns['t']);
        $this->assertContains('\'comment\' => "x  \ny"', $columns['t']);
        $this->assertContains('\'default\' => "plain"', $columns['p']);
        $this->assertContains('\'comment\' => "note"', $columns['p']);
    }

    /**
     * The printer of the file changes a tab and a new line, also in a string, and
     * the printer before nette/php-generator 4.2.5 also changed a control
     * character and a Unicode line end: such a byte of a value is an escape in
     * double quotes (#509)
     */
    public function testGetColumnsWritesTheEscapesOfAnEnumValue(): void
    {
        $columns = [
            new Column('kind', [
                'type'    => Column::TYPE_ENUM,
                'notNull' => true,
                // A digit after the NUL: the escape has two hex digits, so the digit stays
                'options' => [
                    "a\nb",
                    "c\rd",
                    "e\0" . '1',
                    "f\n\"\$\\",
                    "g\n{\$x}",
                    "h\ti",
                    "j\x1Ak\x7F",
                    "l\u{0085}m",
                    "n\u{2028}o",
                    'p',
                ],
            ]),
        ];

        $columns = iterator_to_array((new Generate('mysql', $columns))->getColumns());

        // One line in the file: the two lines here have a space between them
        $expected = str_replace("\n", ' ', <<<'PHP'
            'options' => ["a\nb", "c\rd", "e\x001", "f\n\"\$\\", "g\n{\$x}",
            "h\ti", "j\x1Ak\x7F", "l\xC2\x85m", "n\xE2\x80\xA8o", 'p']
            PHP);
        $this->assertContains($expected, $columns['kind']);
    }

    /**
     * #304: on PostgreSQL the other indexes keep the primary key column
     */
    /**
     * @see https://github.com/phalcon/migrations/issues/525
     */
    public function testGetColumnsWritesTheGeneratedOptions(): void
    {
        $columns = [
            new Column('a', ['type' => Column::TYPE_INTEGER]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']),
            new Column('c', [
                'type'      => Column::TYPE_VARCHAR,
                'size'      => 40,
                'generated' => "json_unquote(json_extract(`j`,_utf8mb4'\$.name'))",
                'stored'    => true,
            ]),
        ];

        $columns = iterator_to_array((new Generate('mysql', $columns))->getColumns());

        $this->assertContains('\'generated\' => "(`a` * 2)"', $columns['b']);
        $this->assertNotContains("'stored' => true", $columns['b']);
        $this->assertContains(
            '\'generated\' => "json_unquote(json_extract(`j`,_utf8mb4\'\$.name\'))"',
            $columns['c']
        );
        $this->assertContains("'stored' => true", $columns['c']);
        foreach ($columns['a'] as $line) {
            $this->assertStringNotContainsString("'generated'", $line);
        }
    }

    public function testGetIndexesKeepsPrimaryKeyColumnOnPostgresql(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 20]),
        ];
        $indexes = [
            'probe_pkey'      => new Index('probe_pkey', ['id'], Index::TYPE_PRIMARY),
            'probe_name_id'   => new Index('probe_name_id', ['name', 'id'], ''),
            'probe_id_unique' => new Index('probe_id_unique', ['id'], Index::TYPE_UNIQUE),
        ];

        $class = new Generate('postgresql', $columns, $indexes);
        iterator_to_array($class->getColumns());

        $this->assertSame(
            [
                'probe_pkey'      => [["'id'"], Index::TYPE_PRIMARY, []],
                'probe_name_id'   => [["'name'", "'id'"], '', []],
                'probe_id_unique' => [["'id'"], Index::TYPE_UNIQUE, []],
            ],
            iterator_to_array($class->getIndexes())
        );
    }

    public function testGetIndexesWithPrimaryAndRegularIndexes(): void
    {
        $indexes = [
            'PRIMARY'  => new Index('PRIMARY', ['id'], Index::TYPE_PRIMARY),
            'idx_name' => new Index('idx_name', ['name'], ''),
        ];

        $class  = new Generate('mysql', [], $indexes);
        $result = [];
        foreach ($class->getIndexes() as $name => $def) {
            $result[$name] = $def;
        }

        $this->assertArrayHasKey('PRIMARY', $result);
        $this->assertArrayHasKey('idx_name', $result);
    }

    /**
     * The printer of the file changes a new line in the text of an expression (#523)
     */
    public function testGetIndexesWritesTheEscapesOfAnExpression(): void
    {
        $indexes = [
            'idx' => new Index('idx', [new IndexExpression("(t || '\n'::text)")], ''),
            'idy' => new Index('idy', [new IndexExpression('lower(t)')], ''),
        ];

        $this->assertSame(
            [
                'idx' => [['new IndexExpression("(t || \'\n\'::text)")'], '', []],
                'idy' => [["new IndexExpression('lower(t)')"], '', []],
            ],
            iterator_to_array((new Generate('postgresql', [], $indexes))->getIndexes())
        );
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/624
     */
    public function testGetIndexesWritesThePrefixLengths(): void
    {
        $indexes = [
            'ku' => new Index('ku', ['u', 'w'], Index::TYPE_UNIQUE, ['u' => 5]),
            '7k' => new Index('7k', ['7', 'w'], '', ['7' => 3, 'w' => 2]),
        ];

        $this->assertSame(
            [
                'ku' => [["'u'", "'w'"], Index::TYPE_UNIQUE, ["'u' => 5"]],
                '7k' => [["'7'", "'w'"], '', ["'7' => 3", "'w' => 2"]],
            ],
            iterator_to_array((new Generate('mysql', [], $indexes))->getIndexes())
        );
    }

    /**
     * The printer of the file changes a new line in the value of a table option (#523)
     */
    public function testGetOptionsWritesTheEscapesOfAValue(): void
    {
        $options = ['partition_bound' => "FOR VALUES IN ('a\nb')", 'partition_by' => 'LIST (t)'];

        $this->assertSame(
            [
                '\'PARTITION_BOUND\' => "FOR VALUES IN (\'a\nb\')"',
                "'PARTITION_BY' => 'LIST (t)'",
            ],
            (new Generate('postgresql', [], [], [], $options))->getOptions(false)
        );
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public function testGetPrimaryColumnNameIsTheLastPrimaryColumn(): void
    {
        $columns = [
            new Column('a', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('c', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        iterator_to_array($class->getColumns());

        $this->assertSame('b', $class->getPrimaryColumnName());
    }

    public function testGetPrimaryColumnNameWithNoReadOfTheColumns(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true, 'primary' => true]),
            new Column('name', ['type' => Column::TYPE_VARCHAR, 'size' => 10, 'notNull' => true]),
        ];

        $this->assertSame('id', (new Generate('mysql', $columns))->getPrimaryColumnName());
    }

    /**
     * @throws UnknownColumnTypeException
     */
    public function testGetQuoteWrappedColumns(): void
    {
        $columns = [
            new Column('column1', [
                'type'    => Column::TYPE_INTEGER,
                'size'    => 10,
                'notNull' => true,
            ]),
            new Column('column2', [
                'type'    => Column::TYPE_VARCHAR,
                'size'    => 255,
                'notNull' => true,
            ]),
        ];

        $class           = new Generate('mysql', $columns);
        $preparedColumns = [];
        foreach ($class->getColumns() as $name => $definition) {
            $preparedColumns[$name] = $definition;
        }

        $this->assertSame(count($columns), count($preparedColumns));
        $this->assertSame(count($columns), count($class->getQuoteWrappedColumns()));
        $this->assertSame("'column1'", $class->getQuoteWrappedColumns()[0]);
        $this->assertSame("'column2'", $class->getQuoteWrappedColumns()[1]);
    }

    /**
     * A second read of the columns does not repeat the names (H2 of the refactoring)
     *
     * @throws UnknownColumnTypeException
     */
    public function testGetQuoteWrappedColumnsAfterTwoReadsHasEachColumnOneTime(): void
    {
        $columns = [
            new Column('column1', ['type' => Column::TYPE_INTEGER, 'size' => 10, 'notNull' => true]),
            new Column('column2', ['type' => Column::TYPE_VARCHAR, 'size' => 255, 'notNull' => true]),
        ];

        $class = new Generate('mysql', $columns);
        iterator_to_array($class->getColumns());
        iterator_to_array($class->getColumns());

        $this->assertSame(["'column1'", "'column2'"], $class->getQuoteWrappedColumns());
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/543
     */
    public function testGetQuoteWrappedColumnsLeavesOutAGeneratedColumn(): void
    {
        $columns = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'primary' => true]),
            new Column('a', ['type' => Column::TYPE_INTEGER]),
            new Column('b', ['type' => Column::TYPE_INTEGER, 'generated' => '(`a` * 2)']),
        ];

        $this->assertSame(["'id'", "'a'"], (new Generate('mysql', $columns))->getQuoteWrappedColumns());
    }

    public function testGetReferences(): void
    {
        $references = [
            'fk_accessToken_client_1' => new Reference(
                'fk_accessToken_client_1',
                [
                    'referencedTable'   => 'client',
                    'referencedSchema'  => 'public',
                    'columns'           => ['clientId'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]
            ),
        ];

        $class               = new Generate('mysql', [], [], $references);
        $generatedReferences = [];
        foreach ($class->getReferences() as $name => $reference) {
            $generatedReferences[$name] = $reference;
        }

        $this->assertSame(count($references), count($generatedReferences));
        $this->assertNotFalse(array_search("'referencedSchema' => 'public'", current($generatedReferences)));
    }

    public function testGetReferencesWithoutSchema(): void
    {
        $references1 = [
            'fk_accessToken_client_1' => new Reference(
                'fk_accessToken_client_1',
                [
                    'referencedTable'   => 'client',
                    'columns'           => ['clientId'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]
            ),
        ];

        $references2 = [
            'fk_accessToken_client_1' => new Reference(
                'fk_accessToken_client_1',
                [
                    'referencedSchema'  => 'public',
                    'referencedTable'   => 'client',
                    'columns'           => ['clientId'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]
            ),
        ];

        $schemaFound1        = false;
        $generatedReferences = [];
        $class               = new Generate('mysql', [], [], $references1);
        foreach ($class->getReferences() as $name => $reference) {
            $generatedReferences[$name] = $reference;
            foreach ($reference as $option) {
                if (strpos($option, 'referencedSchema') !== false) {
                    $schemaFound1 = true;
                    break;
                }
            }
        }

        $schemaFound2        = false;
        $generatedReferences = [];
        $class               = new Generate('mysql', [], [], $references1);
        foreach ($class->getReferences(true) as $name => $reference) {
            $generatedReferences[$name] = $reference;
            foreach ($reference as $option) {
                if (strpos($option, 'referencedSchema') !== false) {
                    $schemaFound2 = true;
                    break;
                }
            }
        }

        $this->assertSame(count($references1), count($generatedReferences));
        $this->assertFalse($schemaFound1);
        $this->assertSame(count($references2), count($generatedReferences));
        $this->assertFalse($schemaFound2);
    }

    public function testGetReferencesWithSchema(): void
    {
        $references = [
            'fk_accessToken_client_1' => new Reference(
                'fk_accessToken_client_1',
                [
                    'referencedTable'   => 'client',
                    'columns'           => ['clientId'],
                    'referencedColumns' => ['id'],
                    'onUpdate'          => 'NO ACTION',
                    'onDelete'          => 'NO ACTION',
                ]
            ),
        ];

        $schemaFound         = false;
        $generatedReferences = [];
        $class               = new Generate('mysql', [], [], $references);
        foreach ($class->getReferences() as $name => $reference) {
            $generatedReferences[$name] = $reference;
            foreach ($reference as $option) {
                if (strpos($option, 'referencedSchema') !== false) {
                    $schemaFound = true;
                    break;
                }
            }
        }

        $this->assertSame(count($references), count($generatedReferences));
        $this->assertFalse($schemaFound);
    }

    public function testGetReferencesWritesEachValue(): void
    {
        $references = [
            'fk_test' => new Reference('fk_test', [
                'referencedTable'   => 'parent',
                'columns'           => ['a', 'a', 'b'],
                'referencedColumns' => ['x', 'x', 'y'],
                'onUpdate'          => 'CASCADE',
                'onDelete'          => 'SET NULL',
            ]),
        ];

        $generated = iterator_to_array((new Generate('mysql', [], [], $references))->getReferences());

        // A column two times is written one time
        $this->assertSame(
            [
                "'referencedTable' => 'parent'",
                "'columns' => ['a','b']",
                "'referencedColumns' => ['x','y']",
                "'onUpdate' => 'CASCADE'",
                "'onDelete' => 'SET NULL'",
            ],
            $generated['fk_test']
        );
    }

    public function testThrowUnknownColumnTypeException(): void
    {
        $this->expectException(\Phalcon\Migrations\Exception\Db\UnknownColumnTypeException::class);

        $columns = [
            new Column('unknown', [
                'type'    => 9000,
                'size'    => 10,
                'notNull' => true,
            ]),
        ];

        $data  = [];
        $class = new Generate('mysql', $columns);
        foreach ($class->getColumns() as $column) {
            $data[] = $column;
        }
    }

    public function testWrapWithQuotes(): void
    {
        $class = new Generate('mysql');

        $this->assertSame("'column'", $class->wrapWithQuotes('column'));
        $this->assertSame('"column"', $class->wrapWithQuotes('column', '"'));
    }

    /**
     * @see https://github.com/phalcon/migrations/issues/225
     */
    public function testWrapWithQuotesEscapesTheValue(): void
    {
        $class = new Generate('mysql');

        $this->assertSame("'o\\'brien\\\\x'", $class->wrapWithQuotes("o'brien\\x"));
        $this->assertSame('"say \\"hi\\" \\$x"', $class->wrapWithQuotes('say "hi" $x', '"'));
    }

    /**
     * Each name of the code of codeWithNames() has the escape of the mark. The
     * column "c" is in five places: its definition, the 'after' of the next
     * column, the index, the reference and the call of batchInsert().
     */
    private function assertTheNames(string $escaped, string $code): void
    {
        // Throws a ParseError when the generated code is not valid PHP
        token_get_all($code, TOKEN_PARSE);

        $this->assertSame(5, substr_count($code, '"c' . $escaped . '"'));
        $this->assertStringContainsString('new Index("i' . $escaped . '", ["c' . $escaped . '"], \'\')', $code);
        $this->assertStringContainsString('"f' . $escaped . '"', $code);
        $this->assertStringContainsString("'referencedSchema' => \"s{$escaped}\"", $code);
        $this->assertStringContainsString("'referencedTable' => \"t{$escaped}\"", $code);
        $this->assertStringContainsString("'referencedColumns' => [\"r{$escaped}\"]", $code);
        // A name in NFC stays as it is; a tab has an escape (the printer changes a tab)
        $this->assertStringContainsString("'caf\u{00E9}'", $code);
        $this->assertStringContainsString('"a\tb"', $code);
    }

    /**
     * The code of a table with the mark in the names of a column, an index, a
     * reference, its schema, its table and its column, and with the data
     */
    private function codeWithNames(string $mark): string
    {
        $columns    = [
            new Column('id', ['type' => Column::TYPE_INTEGER, 'notNull' => true]),
            new Column("c{$mark}", ['type' => Column::TYPE_TEXT]),
            new Column('z', ['type' => Column::TYPE_TEXT]),
            new Column("caf\u{00E9}", ['type' => Column::TYPE_TEXT]),
            new Column("a\tb", ['type' => Column::TYPE_TEXT]),
        ];
        $indexes    = ["i{$mark}" => new Index("i{$mark}", ["c{$mark}"], '')];
        $references = [
            "f{$mark}" => new Reference("f{$mark}", [
                'referencedSchema'  => "s{$mark}",
                'referencedTable'   => "t{$mark}",
                'columns'           => ["c{$mark}"],
                'referencedColumns' => ["r{$mark}"],
            ]),
        ];

        $class = new Generate('postgresql', $columns, $indexes, $references);
        $class->createEntity();

        return $class->addMorph(new Snippet(), 'test_table')
                     ->addUp('test_table', 'always')
                     ->getCode();
    }
}
