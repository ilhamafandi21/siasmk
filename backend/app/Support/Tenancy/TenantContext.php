<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use LogicException;

final class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        if ($this->tenant !== null && $this->tenant->isNot($tenant)) {
            throw new LogicException('Tenant context cannot be replaced within one request.');
        }

        $this->tenant = $tenant;
    }

    public function tenant(): Tenant
    {
        return $this->tenant ?? throw new LogicException('Tenant context has not been initialized.');
    }

    public function id(): int
    {
        return (int) $this->tenant()->getKey();
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    public function initialized(): bool
    {
        return $this->tenant !== null;
    }
}
