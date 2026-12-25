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

use Phalcon\Migrations\Db\Adapter\AdapterFactory;
use Phalcon\Migrations\Db\Adapter\AdapterInterface;
use Phalcon\Migrations\Db\Dialect\DialectFactory;
use Phalcon\Migrations\Db\Dialect\DialectInterface;
use Phalcon\Migrations\Utils\Config;

/**
 * The database of an action: the adapter, the config, the schema and the dialect. The schema and
 * the dialect are made one time.
 *
 * @internal
 *
 * @see https://github.com/phalcon/migrations/issues/478
 */
final class Database
{
    public readonly DialectInterface $dialect;

    /**
     * The schema of the config, else the default schema of the database (null for SQLite)
     */
    public readonly ?string $schema;

    public function __construct(
        public readonly AdapterInterface $adapter,
        public readonly Config $config,
    ) {
        $this->dialect = $adapter->getConnection()->getDialect();
        $this->schema  = self::schemaOf($config);
    }

    public static function fromConfig(Config $config): self
    {
        return new self(AdapterFactory::create(Connection::fromConfig($config)), $config);
    }

    /**
     * The schema of the config, else the default schema of its adapter (null for SQLite)
     */
    public static function schemaOf(Config $config): ?string
    {
        return $config->schema
            ?? DialectFactory::create((string) $config->adapter)->defaultSchema((string) $config->dbname);
    }

    /**
     * Two names of one table, as the dialect compares them on this adapter
     */
    public function isSameTable(string $first, string $second): bool
    {
        return $this->dialect->isSameTableName($this->adapter, $first, $second);
    }

    /**
     * A list of the names, compared as this database compares the names of tables
     *
     * @param array<int|string> $names
     */
    public function tableNames(array $names): TableNames
    {
        return TableNames::fromIterable($names, $this->isSameTable(...));
    }
}
