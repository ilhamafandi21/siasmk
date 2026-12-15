<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Audit\PlatformAuditEventWriter;
use App\Support\Tenancy\TenantConnectionManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class ProvisionTenant extends Command
{
    protected $signature = 'siasmk:tenant-provision {name} {slug} {--registration-request= : Approved registration request ID}';

    protected $description = 'Provision an isolated PostgreSQL database and role for a school tenant.';

    public function handle(
        PlatformAuditEventWriter $audit,
        TenantConnectionManager $connections,
    ): int {
        $name = (string) $this->argument('name');
        $slug = strtolower((string) $this->argument('slug'));

        if (trim($name) === '' || mb_strlen($name) > 180 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $this->error('Invalid tenant name or slug. Slug must use lowercase letters, numbers, and single hyphens.');
            return self::FAILURE;
        }

        $registrationId = $this->option('registration-request');
        $registration = null;
        if ($registrationId !== null) {
            $registration = DB::connection('pgsql')->table('tenant_registration_requests')
                ->where('id', (int) $registrationId)->where('status', 'approved')->first();
            if (!$registration || $registration->slug !== $slug || $registration->school_name !== $name) {
                $this->error('Registration request must exist, be approved, and match the exact school name and slug.');
                return self::FAILURE;
            }
        }

        if (Tenant::query()->where('slug', $slug)->exists()) {
            $this->error('Tenant slug already exists.');
            return self::FAILURE;
        }

        if (Tenant::query()->exists()) {
            $this->error('This installation supports one school only. A school is already configured.');
            return self::FAILURE;
        }

        $suffix = substr(hash('sha256', $slug), 0, 10);
        $database = 'school_'.$suffix;
        $username = 'school_'.$suffix;
        $password = Str::random(48);
        $pdo = DB::connection('provisioner')->getPdo();
        $databaseCreated = false;
        $roleCreated = false;
        $tenant = null;

        try {
            $pdo->exec(
                'CREATE ROLE "'.$username.'" LOGIN PASSWORD '.$pdo->quote($password)
                .' NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT'
            );
            $roleCreated = true;

            $pdo->exec('CREATE DATABASE "'.$database.'" OWNER "'.$username.'"');
            $databaseCreated = true;

            $tenant = Tenant::create([
                'name' => $name,
                'slug' => $slug,
                'status' => 'provisioning',
                'database_host' => env('TENANT_DB_HOST', 'postgres'),
                'database_port' => (int) env('TENANT_DB_PORT', 5432),
                'database_name' => $database,
                'database_username' => $username,
                'database_password_encrypted' => Crypt::encryptString($password),
            ]);

            $connections->connect($tenant, allowProvisioning: true);
            $migrationExit = Artisan::call('migrate', [
                '--database' => 'tenant',
                '--path' => 'database/migrations/tenant',
                '--force' => true,
                '--no-interaction' => true,
            ]);
            $this->output->write(Artisan::output());
            $connections->disconnect();

            if ($migrationExit !== self::SUCCESS) {
                throw new RuntimeException('Initial tenant schema migration failed.');
            }

            DB::connection('pgsql')->transaction(function () use ($tenant, $audit, $registrationId): void {
                $tenant->update(['status' => 'active']);
                if ($registrationId !== null) {
                    DB::connection('pgsql')->table('tenant_registration_requests')
                        ->where('id', (int) $registrationId)->where('status', 'approved')
                        ->update(['status' => 'provisioned', 'provisioned_tenant_id' => $tenant->id, 'updated_at' => now()]);
                }
                $audit->record(
                    eventKey: 'tenant.provisioned',
                    tenantId: $tenant->id,
                    subjectType: Tenant::class,
                    subjectId: (string) $tenant->id,
                    metadata: ['database' => $tenant->database_name, 'database_role' => $tenant->database_username],
                );
            });

            $this->info("Tenant created and initialized: {$tenant->name} ({$tenant->slug})");
            $this->line("Tenant registry ID: {$tenant->id}");
            $this->line("Database: {$database}");
            $this->line('Database credentials are stored encrypted in the platform registry.');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            $connections->disconnect();

            if ($tenant) {
                Tenant::query()->whereKey($tenant->id)->delete();
            }
            if ($databaseCreated) {
                $pdo->exec('DROP DATABASE IF EXISTS "'.$database.'"');
            }
            if ($roleCreated) {
                $pdo->exec('DROP ROLE IF EXISTS "'.$username.'"');
            }

            report($exception);
            $this->error('Tenant provisioning failed: '.$exception->getMessage());
            return self::FAILURE;
        }
    }
}
