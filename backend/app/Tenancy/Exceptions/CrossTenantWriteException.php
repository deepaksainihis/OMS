<?php

namespace App\Tenancy\Exceptions;

use RuntimeException;

/** Thrown when code tries to write a record into another tenant or move it between tenants. */
class CrossTenantWriteException extends RuntimeException
{
    public function __construct(string $modelClass)
    {
        parent::__construct("Cross-tenant write blocked on [{$modelClass}].");
    }
}
