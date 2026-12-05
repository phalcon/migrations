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

namespace Phalcon\Migrations\Exception;

use PDOException;

class SkipForeignChecksNeedsPrivilege extends RuntimeException
{
    /**
     * PostgreSQL rejects the SET of session_replication_role (SQLSTATE 42501)
     */
    public function __construct(PDOException $error)
    {
        parent::__construct(
            'The option skip-foreign-checks on PostgreSQL needs a superuser, or on PostgreSQL 15 and later the SET'
            . ' privilege on session_replication_role (GRANT SET ON PARAMETER session_replication_role TO <role>).'
            . ' DB error: ' . $error->getMessage(),
            0,
            $error
        );
    }
}
