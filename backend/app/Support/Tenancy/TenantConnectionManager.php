<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class TenantConnectionManager
{
    public function connect(Tenant $tenant, bool $allowProvisioning = false): void
    {
        if (!$tenant->isActive() && !($allowProvisioning && $tenant->status === 'provisioning')) {
            throw new RuntimeException('Tenant is not active.');
        }

        $password = Crypt::decryptString($tenant->database_password_encrypted);

        config([
            'database.connections.tenant' => [
                'driver' => 'pgsql',
                'host' => $tenant->database_host,
                'port' => (string) $tenant->database_port,
                'database' => $tenant->database_name,
                'username' => $tenant->database_username,
                'password' => $password,
                'charset' => 'utf8',
                'prefix' => '',
                'prefix_indexes' => true,
                'search_path' => 'public',
                'sslmode' => env('TENANT_DB_SSLMODE', 'prefer'),
            ],
        ]);

        DB::purge('tenant');
        DB::connection('tenant')->getPdo();
    }

    public function disconnect(): void
    {
        if (config('database.connections.tenant') !== null) {
            DB::disconnect('tenant');
            DB::purge('tenant');
        }

        config(['database.connections.tenant' => null]);
    }
}
