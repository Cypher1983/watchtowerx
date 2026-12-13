<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @method \Illuminate\Database\Eloquent\Collection getAllPermissions()
 * @method \Illuminate\Support\Collection getRoleNames()
 * @method bool hasRole(string|array|\Spatie\Permission\Contracts\Role $roles, string $guard = null)
 * @method bool hasPermissionTo(string|\Spatie\Permission\Contracts\Permission $permission, string $guard = null)
 * @method bool hasAnyPermission(string|array|\Spatie\Permission\Contracts\Permission $permissions, string $guard = null)
 * @method \Illuminate\Database\Eloquent\Model assignRole(string|array|\Spatie\Permission\Contracts\Role $roles)
 *
 * @property \Illuminate\Support\Carbon|null $telegram_linked_at
 */
class User extends Authenticatable
{
    use Audited;

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasApiTokens, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'theme_preference',
        'telegram_user_id',
        'telegram_username',
        'telegram_linked_at',
        'on_call',
        'daily_digest',
    ];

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
            'is_active' => 'boolean',
            'telegram_user_id' => 'integer',
            'telegram_linked_at' => 'datetime',
            'on_call' => 'boolean',
            'daily_digest' => 'boolean',
        ];
    }

    /**
     * Scope to only include active users.
     */
    public function scopeActive($query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to only include inactive users.
     */
    public function scopeInactive($query): Builder
    {
        return $query->where('is_active', false);
    }

    /**
     * Check if the user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    /**
     * Check if the user is the only remaining admin, so removing them would
     * leave nobody able to administer the system.
     */
    public function isLastAdmin(): bool
    {
        return $this->isAdmin() && static::role('admin')->count() <= 1;
    }

    /**
     * Check if the user can manage a specific resource type.
     */
    public function canManage(string $resource): bool
    {
        return $this->isAdmin() || $this->hasPermissionTo("manage {$resource}");
    }

    /**
     * Check if the user can view a specific resource type.
     */
    public function canView(string $resource): bool
    {
        return $this->isAdmin() ||
            $this->hasAnyPermission(["view {$resource}", "manage {$resource}"]);
    }

    /**
     * Get the errors associated with the user (if any tracking is needed).
     *
     * @return HasMany<Error, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(Error::class, 'user_id');
    }
}
