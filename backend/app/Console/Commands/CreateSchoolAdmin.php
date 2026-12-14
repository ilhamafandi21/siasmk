<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Audit\PlatformAuditEventWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class CreateSchoolAdmin extends Command
{
    protected $signature = 'siasmk:school-admin
        {tenant : Existing active school tenant slug}
        {--name= : Full name for a new user}
        {--username= : Unique username for a new user}
        {--email= : Email address}
    ';

    protected $description = 'Create or attach the first school administrator to an active tenant.';

    public function handle(PlatformAuditEventWriter $audit): int
    {
        $tenant = Tenant::query()->where('slug', strtolower((string) $this->argument('tenant')))
            ->where('status', 'active')->first();
        if (!$tenant) {
            $this->error('Active tenant not found. Provision and migrate the tenant first.');
            return self::FAILURE;
        }

        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Administrator email'))));
        $username = strtolower(trim((string) ($this->option('username') ?: $this->ask('Username'))));
        $existing = User::query()->where('email', $email)->orWhere('username', $username)->first();

        if ($existing && ($existing->email !== $email || $existing->username !== $username)) {
            $this->error('Email and username must resolve to the same existing account, or both must be unused.');
            return self::FAILURE;
        }

        if ($existing && $existing->status !== 'active') {
            $this->error('The existing account is not active.');
            return self::FAILURE;
        }

        if (!$existing) {
            $name = $this->option('name') ?: $this->ask('Administrator full name');
            $validator = Validator::make(
                compact('name', 'username', 'email'),
                [
                    'name' => ['required', 'string', 'max:255'],
                    'username' => ['required', 'alpha_dash', 'min:3', 'max:80', 'unique:pgsql.users,username'],
                    'email' => ['required', 'email', 'max:255', 'unique:pgsql.users,email'],
                ],
            );
            if ($validator->fails()) {
                $this->error($validator->errors()->first());
                return self::FAILURE;
            }

            $password = $this->secret('Initial password (input hidden)');
            $confirmation = $this->secret('Confirm password');
            if (!$password || $password !== $confirmation || strlen($password) < 12) {
                $this->error('Password confirmation must match and contain at least 12 characters.');
                return self::FAILURE;
            }

            $existing = User::create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'status' => 'active',
            ]);
        }

        $membership = $existing->tenantMemberships()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'role_key' => 'school_administrator'],
            ['status' => 'active'],
        );

        $audit->record(
            eventKey: 'school.administrator.provisioned',
            tenantId: $tenant->id,
            subjectType: User::class,
            subjectId: (string) $existing->id,
            metadata: ['role' => 'school_administrator', 'membership_id' => $membership->id, 'created_via' => 'artisan_command'],
        );

        $this->info("School administrator access is ready for {$tenant->name} ({$tenant->slug}).");
        $this->line('Account email: '.$existing->email);
        $this->line('No password is displayed.');
        return self::SUCCESS;
    }
}
