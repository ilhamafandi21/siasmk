<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformUserRole extends Model
{
    protected $connection = 'pgsql';

    protected $fillable = ['user_id', 'role_key', 'status'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
