<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Audit\PlatformAuditEventWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreatePlatformAdmin extends Command
{
    protected $signature = 'siasmk:platform-admin
        {--name= : Full name}
        {--username= : Unique username}
        {--email= : Unique email address}';

    protected $description = 'Create a platform super administrator interactively.';

    public function handle(PlatformAuditEventWriter $audit): int
    {
        $name = $this->option('name') ?: $this->ask('Full name');
        $username = $this->option('username') ?: $this->ask('Username');
        $email = $this->option('email') ?: $this->ask('Email');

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

        $password = $this->secret('Password (input hidden)');
        $confirmation = $this->secret('Confirm password');

        if (!$password || $password !== $confirmation || strlen($password) < 12) {
            $this->error('Password confirmation must match and contain at least 12 characters.');
            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'status' => 'active',
        ]);

        $user->platformRoles()->create([
            'role_key' => 'platform_super_admin',
            'status' => 'active',
        ]);

        $audit->record(
            eventKey: 'platform.super_admin.created',
            actorUserId: $user->id,
            subjectType: User::class,
            subjectId: (string) $user->id,
            metadata: ['created_via' => 'artisan_command'],
        );

        $this->info('Platform super administrator created.');
        return self::SUCCESS;
    }
}
