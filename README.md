# Phalcon Migrations

[![Discord](https://img.shields.io/discord/310910488152375297?label=Discord)](http://phalcon.io/discord)
[![Packagist Version](https://img.shields.io/packagist/v/phalcon/migrations)](https://packagist.org/packages/phalcon/migrations)
[![PHP from Packagist](https://img.shields.io/packagist/php-v/phalcon/migrations)](https://packagist.org/packages/phalcon/migrations)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=phalcon_migrations&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=phalcon_migrations)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=phalcon_migrations&metric=coverage)](https://sonarcloud.io/summary/new_code?id=phalcon_migrations)
[![Packagist](https://img.shields.io/packagist/dd/phalcon/migrations)](https://packagist.org/packages/phalcon/migrations/stats)

Generate or migrate database changes via migrations.  
Main idea of Phalcon migrations is to automatically detect changes and morphing without writing manual migrations.

## Full documentation

[Phalcon Migrations documentation](https://migrations.phalcon.io)

## Requirements

*  PHP >= 8.2
*  PHP ext-pdo, with the PDO driver of your database (pdo_mysql, pdo_pgsql or pdo_sqlite)
*  PHP ext-mbstring
*  PHP ext-posix (Linux)
*  PostgreSQL 11 or later, if you use PostgreSQL

## Installing via Composer

```
composer require --dev phalcon/migrations
```

## Quick start

What you need for quick start:

*  Configuration file (ex: `migrations.php`) in root of your project (you can also pass them as parameters inside CLI environment)
*  Create database tables structure
*  Execute command to generate migrations

After that you can execute that migrations (run) in another environment to create same DB structure.

### Create configuration file

Configuration filename can be whatever you want.

The file returns a plain array. The `.ini` and `.json` formats are also supported, and `.yaml` and `.yml` with the PHP yaml extension.

```php
<?php

return [
    'database' => [
        'adapter' => 'mysql',
        'host' => '127.0.0.1',
        'username' => 'root',
        'password' => '',
        'dbname' => 'db-name',
        'charset' => 'utf8mb4',
    ],
    'application' => [
        'log-in-db' => true,
        'no-auto-increment' => true,
        'skip-ref-schema' => true,
        'skip-foreign-checks' => true,
        'migrations' => 'db/migrations',
        'ts-based' => true, // true - Use TIMESTAMP as version name, false - use versions
        'export-data-from-tables' => [
            // Tables names
            // Attention! It will export data every new migration
        ],
    ],
];
```

### Generate migrations

```bash
vendor/bin/phalcon-migrations generate
```

Or if you have ready to use configuration file.
```bash
vendor/bin/phalcon-migrations generate --config=migrations.php
```

### Run migrations

```bash
vendor/bin/phalcon-migrations run
```

Or if you have ready to use configuration file.
```bash
vendor/bin/phalcon-migrations run --config=migrations.php
```

### List existing migrations

```bash
vendor/bin/phalcon-migrations list
```
