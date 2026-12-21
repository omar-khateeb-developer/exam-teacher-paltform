<?php

namespace App\Support\Tenancy\Exceptions;

use RuntimeException;

class TenantIsolationViolationException extends RuntimeException
{
    public function __construct(string $message = 'Cross-tenant access or mutation is forbidden.')
    {
        parent::__construct($message);
    }
}
