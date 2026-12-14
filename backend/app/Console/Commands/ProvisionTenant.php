<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Audit\PlatformAuditEventWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class ProvisionTenant extends Command
{
    protected $signature = 'siasmk:tenant-provision {name} {slug}';

    protected $description = 'Provision an isolated PostgreSQL database and role for a school tenant.';

    public function handle(PlatformAuditEventWriter $audit): int
    {
        $name = (string) $this->argument('name');
        $slug = strtolower((string) $this->argument('slug'));

        if (trim($name) === '' || mb_strlen($name) > 180 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $this->error('Invalid tenant name or slug. Slug must use lowercase letters, numbers, and single hyphens.');
            return self::FAILURE;
        }

        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->error('Tenant slug already exists.');
            return self::FAILURE;
        }

        $suffix = substr(hash('sha256', $slug), 0, 10);
        $database = 'school_'.$suffix;
        $username = 'school_'.$suffix;
        $password = Str::random(48);
        $pdo = DB::connection('provisioner')->getPdo();
        $databaseCreated = false;
        $roleCreated = false;

        try {
            $pdo->exec(
                'CREATE ROLE "'.$username.'" LOGIN PASSWORD '.$pdo->quote($password)
                .' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT'
            );
            $roleCreated = true;

            $pdo->exec('CREATE DATABASE "'.$database.'" OWNER "'.$username.'"');
            $databaseCreated = true;

            $tenant = DB::connection('pgsql')->transaction(function () use ($name, $slug, $database, $username, $password, $audit): Tenant {
                $tenant = Tenant::create([
                    'name' => $name,
                    'slug' => $slug,
                    'status' => 'active',
                    'database_host' => env('TENANT_DB_HOST', 'postgres'),
                    'database_port' => (int) env('TENANT_DB_PORT', 5432),
                    'database_name' => $database,
                    'database_username' => $username,
                    'database_password_encrypted' => Crypt::encryptString($password),
                ]);

                $audit->record(
                    eventKey: 'tenant.provisioned',
                    tenantId: $tenant->id,
                    subjectType: Tenant::class,
                    subjectId: (string) $tenant->id,
                    metadata: ['database' => $database, 'database_role' => $username],
                );

                return $tenant;
            });

            $this->info("Tenant created: {$tenant->name} ({$tenant->slug})");
            $this->line("Tenant registry ID: {$tenant->id}");
            $this->line("Database: {$database}");
            $this->line('Database credentials are stored encrypted in the platform registry.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            if ($databaseCreated) {
                $pdo->exec('DROP DATABASE IF EXISTS "'.$database.'"');
            }
            if ($roleCreated) {
                $pdo->exec('DROP ROLE IF EXISTS "'.$username.'"');
            }

            report($exception);
            $this->error('Tenant provisioning failed. No tenant credentials were displayed.');
            return self::FAILURE;
        }
    }
}
