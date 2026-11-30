<?php

namespace App\Tenancy\Exceptions;

use RuntimeException;

/** Thrown when tenant-owned data is accessed without a tenant context. */
class MissingTenantContextException extends RuntimeException
{
    public function __construct(string $modelClass)
    {
        parent::__construct("No tenant context while accessing [{$modelClass}]. Access denied (fail-closed).");
    }
}
