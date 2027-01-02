<?php

namespace App\Models;

use App\Enums\PermissionName;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Collection;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements OAuthenticatable, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        // 'name',
        'first_name',
        'last_name',
        'email',
        'password',
        "role_id",
    ];

    // protected $guarded = ["id"];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function role(): BelongsTo {
        return $this->belongsTo(Role::class);
    }

    public function isAdministrator(): bool
    {
        return $this->role?->system_key === 'admin';
    }

    public function permissions(): Collection
    {
        return $this->role?->permissions->pluck('name') ?? collect();
    }

    public function hasAccess(PermissionName $permission): bool
    {
        return $this->isAdministrator() || $this->permissions()->contains($permission->value);
    }

    public function canAccessAdmin(): bool
    {
        return $this->isAdministrator()
            || $this->hasAccess(PermissionName::EditProducts)
            || $this->hasAccess(PermissionName::ViewOrders)
            || $this->hasAccess(PermissionName::AdjustInventory);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function addresses(): HasMany { return $this->hasMany(Address::class); }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
