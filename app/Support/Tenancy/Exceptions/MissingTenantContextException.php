<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

class MissingTenantContextException extends RuntimeException
{
    public function __construct(string $message = 'Tenant context is required for this operation.')
    {
        parent::__construct($message);
    }
}
