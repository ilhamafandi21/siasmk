<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $connection = 'pgsql';

    protected $fillable = [
        'name', 'slug', 'status', 'database_host', 'database_port',
        'database_name', 'database_username', 'database_password_encrypted',
    ];

    protected $hidden = ['database_password_encrypted'];

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
