<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $connection = 'pgsql';

    protected $fillable = ['name', 'username', 'email', 'password', 'status'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_pending_secret', 'mfa_recovery_codes'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'mfa_enabled_at' => 'datetime', 'mfa_pending_expires_at' => 'datetime', 'mfa_recovery_codes' => 'array'];
    }

    public function tenantMemberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function platformRoles(): HasMany
    {
        return $this->hasMany(PlatformUserRole::class);
    }
}
