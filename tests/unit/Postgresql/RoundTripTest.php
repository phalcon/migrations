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

namespace Phalcon\Migrations\Tests\Unit\Postgresql;

use Phalcon\Migrations\Tests\AbstractPostgresqlTestCase;
use Phalcon\Migrations\Tests\RoundTrip\RoundTripTrait;

/**
 * The round-trip contract of the morph on PostgreSQL
 *
 * @see https://github.com/phalcon/migrations/issues/341
 */
final class RoundTripTest extends AbstractPostgresqlTestCase
{
    use RoundTripTrait;

    protected static function databaseCases(): array
    {
        return [];
    }

    protected static function knownFailures(): array
    {
        return [];
    }
}
