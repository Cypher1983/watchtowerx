<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\Role;
use Illuminate\Database\Eloquent\Collection as RoleCollection;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Permission;

/**
 * Lines roles up against every permission for the read-only compare page:
 * one row per permission, in area order, with whether each role has it.
 */
class RoleComparisonService
{
    /** The most roles side by side; more would not fit a screen. */
    public const MAX_ROLES = 4;

    /**
     * @param  RoleCollection<int, Role>  $roles
     * @return array{roles: list<array{id: int, name: string, is_admin: bool, permissions_count: int, only_here: int}>, rows: list<array{name: string, area: string, granted: list<bool>, same: bool}>}
     */
    public function compare(RoleCollection $roles): array
    {
        $roles->load('permissions');
        $held = $roles->map(fn (Role $role) => $role->permissions->pluck('name')->flip())->values();

        $rows = Permission::query()
            ->pluck('name')
            ->sortBy(fn (string $name): string => $this->area($name).' '.$name)
            ->map(function (string $name) use ($held): array {
                $granted = $held->map(fn (Collection $names): bool => $names->has($name))->all();

                return [
                    'name' => $name,
                    'area' => $this->area($name),
                    'granted' => $granted,
                    'same' => count(array_unique($granted)) === 1,
                ];
            })
            ->values()
            ->all();

        $columns = $roles->values()->map(fn (Role $role, int $index): array => [
            'id' => $role->id,
            'name' => $role->name,
            'is_admin' => $role->isAdmin(),
            'permissions_count' => $role->permissions->count(),
            'only_here' => collect($rows)
                ->filter(fn (array $row): bool => $row['granted'][$index] && array_sum($row['granted']) === 1)
                ->count(),
        ])->all();

        return ['roles' => $columns, 'rows' => $rows];
    }

    /** "view monitored systems" → "monitored systems", as the permission grid groups them. */
    private function area(string $name): string
    {
        $words = explode(' ', $name);
        $action = $words[0] === 'force' ? 2 : 1;

        return count($words) > $action ? implode(' ', array_slice($words, $action)) : $name;
    }
}
