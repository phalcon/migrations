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

namespace Phalcon\Migrations\Tests\Unit\Sqlite;

use Phalcon\Migrations\Db\Column;
use Phalcon\Migrations\Db\Index;
use Phalcon\Migrations\Db\IndexExpression;
use Phalcon\Migrations\Tests\AbstractSqliteTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripTrait;

/**
 * The round-trip contract of the morph on SQLite
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
final class RoundTripTest extends AbstractSqliteTestCase
{
    use RoundTripTrait;

    protected static function databaseCases(): array
    {
        $email = new Column('email', ['type' => Column::TYPE_TEXT, 'notNull' => true]);

        // The texts that SQLite gives for the expressions: the texts of the file (#410)
        return [
            'index_expression'        => self::expressionIndexCase(
                'index_expression',
                $email,
                [new IndexExpression('lower("email")')],
                Index::TYPE_UNIQUE
            ),
            'index_expression_mixed'  => self::expressionIndexCase(
                'index_expression_mixed',
                $email,
                ['id', new IndexExpression('lower("email")')]
            ),
            'index_expression_quoted' => self::expressionIndexCase(
                'index_expression_quoted',
                $email,
                [new IndexExpression("\"email\" || '-x'")]
            ),
            'index_partial'           => self::expressionIndexCase(
                'index_partial',
                $email,
                ['id', new IndexExpression('lower("email")')],
                Index::TYPE_UNIQUE,
                '"email" IN (\'a\', \'b\')'
            ),
        ];
    }

    protected static function knownFailures(): array
    {
        // No known failure on SQLite since #342
        return [];
    }
}
