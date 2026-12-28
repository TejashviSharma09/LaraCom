<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = ['name'];

    public $timestamps = false;

    public static function customer(): self
    {
        $role = static::where('system_key', 'customer')->first();
        abort_unless($role && ! $role->permissions()->exists(), 503, 'Customer role is misconfigured.');

        return $role;
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
