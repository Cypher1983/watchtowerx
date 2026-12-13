<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie's create() builds the role through static::query(), so it returns this class.
 *
 * @method static static create(array<string, mixed> $attributes = [])
 */
class Role extends SpatieRole
{
    use Audited;
    use SoftDeletes;
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'guard_name',
        'description',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Check if this is the admin role.
     */
    public function isAdmin(): bool
    {
        return $this->name === 'admin';
    }

    /**
     * Check if this role can be deleted.
     * Admin role cannot be deleted.
     */
    public function canBeDeleted(): bool
    {
        return !$this->isAdmin();
    }

    /**
     * Get formatted permissions for display.
     */
    public function getFormattedPermissionsAttribute(): Collection
    {
        return $this->permissions->pluck('name')->map(function ($permission) {
            return ucwords(str_replace('-', ' ', $permission));
        });
    }

    /**
     * Scope to exclude admin role.
     */
    public function scopeExcludeAdmin($query): Builder
    {
        return $query->where('name', '!=', 'admin');
    }

    /**
     * Boot the model.
     */
    protected static function boot(): void
    {
        parent::boot();

        // Prevent deletion of admin role
        static::deleting(function ($role) {
            if ($role->isAdmin()) {
                throw new \Exception('Cannot delete the admin role.');
            }
        });

        // Also prevent force deletion of admin role
        static::forceDeleting(function ($role) {
            if ($role->isAdmin()) {
                throw new \Exception('Cannot force delete the admin role.');
            }
        });
    }
}
