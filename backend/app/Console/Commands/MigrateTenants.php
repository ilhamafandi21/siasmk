<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Tenancy\TenantConnectionManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Throwable;

final class MigrateTenants extends Command
{
    protected $signature = 'siasmk:tenant-migrate {--tenant= : Migrate one tenant registry ID}';

    protected $description = 'Run the versioned tenant schema migrations for active schools.';

    public function handle(TenantConnectionManager $connections): int
    {
        $tenants = Tenant::query()->where('status', 'active');

        if ($this->option('tenant')) {
            $tenants->whereKey((int) $this->option('tenant'));
        }

        $items = $tenants->get();
        if ($items->isEmpty()) {
            $this->warn('No active tenants found.');
            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($items as $tenant) {
            $this->line("Migrating tenant {$tenant->id}: {$tenant->slug}");

            try {
                $connections->connect($tenant);
                $exitCode = Artisan::call('migrate', [
                    '--database' => 'tenant',
                    '--path' => 'database/migrations/tenant',
                    '--force' => true,
                    '--no-interaction' => true,
                ]);
                $this->output->write(Artisan::output());

                if ($exitCode !== self::SUCCESS) {
                    $failed++;
                    $this->error("Migration failed for tenant {$tenant->slug}.");
                }
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
                $this->error("Migration failed for tenant {$tenant->slug}: ".$exception->getMessage());
            } finally {
                $connections->disconnect();
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
