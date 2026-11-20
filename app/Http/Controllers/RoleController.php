<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RoleController extends Controller
{
    /**
     * Display a listing of roles.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Role::class);

        $search = $request->get('search');
        $perPage = $request->get('per_page', 15);
        $showDeleted = $request->boolean('show_deleted', false);

        $query = Role::with('permissions')
            ->when($showDeleted, function ($query) {
                $query->withTrashed();
            })
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $roles = $query->paginate($perPage)->withQueryString();

        $roles->getCollection()->transform(function ($role) {
            return [
                'id' => $role->id,
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                'permissions_count' => $role->permissions->count(),
                'permissions' => $role->permissions->pluck('name'),
                'formatted_permissions' => $role->formatted_permissions,
                'users_count' => $role->users()->count(),
                'can_be_deleted' => $role->canBeDeleted(),
                'is_admin' => $role->isAdmin(),
                'deleted_at' => $role->deleted_at?->format('M j, Y'),
                'created_at' => $role->created_at->format('M j, Y'),
            ];
        });

        return Inertia::render('RoleManagement/Index', [
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'per_page' => $perPage,
                'show_deleted' => $showDeleted,
            ],
        ]);
    }

    /**
     * Show the form for creating a new role.
     */
    public function create(): Response
    {
        $this->authorize('create', Role::class);

        $permissions = Permission::all(['id', 'name'])
            ->map(function ($permission) {
                return [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'formatted_name' => ucwords(str_replace('-', ' ', $permission->name)),
                ];
            })
            ->groupBy(function ($permission) {
                return explode(' ', $permission['formatted_name'])[0];
            });

        return Inertia::render('RoleManagement/Create', [
            'permissions' => $permissions,
        ]);
    }

    /**
     * Store a newly created role in storage.
     */
    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (! empty($validated['permissions'])) {
            $this->authorize('managePermissions', new Role);
        }

        $role = Role::create([
            'name' => $validated['name'],
            'guard_name' => 'web',
        ]);

        // Assign permissions if provided
        if (!empty($validated['permissions'])) {
            $role->givePermissionTo($validated['permissions']);
        }

        return redirect()->route('roles.index')
            ->with('message', 'Role created successfully.');
    }

    /**
     * Display the specified role.
     */
    public function show($role): Response
    {
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }

        $this->authorize('view', $role);

        $role->load('permissions', 'users');

        return Inertia::render('RoleManagement/Show', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                'permissions' => $role->permissions->map(function ($permission) {
                    return [
                        'id' => $permission->id,
                        'name' => $permission->name,
                        'formatted_name' => ucwords(str_replace('-', ' ', $permission->name)),
                    ];
                }),
                'users' => $role->users->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                    ];
                }),
                'users_count' => $role->users->count(),
                'can_be_deleted' => $role->canBeDeleted(),
                'is_admin' => $role->isAdmin(),
                'created_at' => $role->created_at ? $role->created_at->format('M j, Y g:i A') : 'N/A',
                'updated_at' => $role->updated_at ? $role->updated_at->format('M j, Y g:i A') : 'N/A',
            ],
        ]);
    }

    /**
     * Show the form for editing the specified role.
     */
    public function edit($role): Response
    {
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        $this->authorize('update', $role);

        $permissions = Permission::all(['id', 'name'])
            ->map(function ($permission) {
                return [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'formatted_name' => ucwords(str_replace('-', ' ', $permission->name)),
                ];
            })
            ->groupBy(function ($permission) {
                return explode(' ', $permission['formatted_name'])[0];
            });

        $role->load('permissions');

        return Inertia::render('RoleManagement/Edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                'permissions' => $role->permissions->pluck('name'),
                'can_be_deleted' => $role->canBeDeleted(),
                'is_admin' => $role->isAdmin(),
            ],
            'permissions' => $permissions,
        ]);
    }

    /**
     * Update the specified role in storage.
     */
    public function update(UpdateRoleRequest $request, $role): RedirectResponse
    {
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        $validated = $request->validated();

        // Don't allow updating admin role name
        if (!$role->isAdmin()) {
            $role->update([
                'name' => $validated['name'],
            ]);
        }

        // Update permissions
        if (isset($validated['permissions'])) {
            $current = $role->permissions->pluck('name')->sort()->values()->all();
            $requested = collect($validated['permissions'])->unique()->sort()->values()->all();

            if ($requested !== $current) {
                $this->authorize('managePermissions', $role);
                $role->syncPermissions($validated['permissions']);
            }
        }

        return redirect()->route('roles.index')
            ->with('message', 'Role updated successfully.');
    }

    /**
     * Remove the specified role from storage.
     */
    public function destroy($role): RedirectResponse
    {
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        $this->authorize('delete', $role);

        // Additional check to prevent admin role deletion
        if ($role->isAdmin()) {
            return back()->withErrors([
                'delete' => 'Cannot delete the admin role.'
            ]);
        }

        // Check if role is assigned to any users
        if ($role->users()->count() > 0) {
            return back()->withErrors([
                'delete' => 'Cannot delete role that is assigned to users. Please remove all users from this role first.'
            ]);
        }

        $role->delete();

        return redirect()->route('roles.index')
            ->with('message', 'Role deleted successfully.');
    }

    /**
     * Restore the specified soft deleted role.
     */
    public function restore($role): RedirectResponse
    {
        if (is_numeric($role)) {
            $role = Role::withTrashed()->findOrFail($role);
        }

        $this->authorize('restore', $role);

        $role->restore();

        return redirect()->route('roles.index')
            ->with('message', 'Role restored successfully.');
    }

    /**
     * Permanently delete the specified role.
     */
    public function forceDelete($role): RedirectResponse
    {
        if (is_numeric($role)) {
            $role = Role::withTrashed()->findOrFail($role);
        }

        $this->authorize('forceDelete', $role);

        $role->forceDelete();

        return redirect()->route('roles.index')
            ->with('message', 'Role permanently deleted successfully.');
    }

    /**
     * Handle bulk actions on multiple roles.
     */
    public function bulkAction(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => 'required|in:delete',
            'role_ids' => 'required|array|min:1',
            'role_ids.*' => 'exists:roles,id',
        ]);

        $roles = Role::whereIn('id', $validated['role_ids'])->get();
        $currentUser = $request->user();

        // Check permissions and filter out admin roles
        $deletableRoles = $roles->filter(function ($role) use ($currentUser) {
            return $currentUser->can('delete', $role) &&
                $role->canBeDeleted() &&
                $role->users()->count() === 0;
        });

        if ($deletableRoles->isEmpty()) {
            return back()->withErrors([
                'bulk_action' => 'No roles can be deleted. Admin role cannot be deleted, and roles assigned to users must be unassigned first.'
            ]);
        }

        $count = 0;
        switch ($validated['action']) {
            case 'delete':
                foreach ($deletableRoles as $role) {
                    $role->delete();
                    $count++;
                }
                $message = "Successfully deleted {$count} role(s).";
                break;
        }

        return back()->with('message', $message);
    }

    /**
     * Update role permissions.
     */
    public function updatePermissions(Request $request, $role): RedirectResponse
    {
        if (is_numeric($role)) {
            $role = Role::findOrFail($role);
        }
        $this->authorize('managePermissions', $role);

        $validated = $request->validate([
            'permissions' => 'array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('message', 'Role permissions updated successfully.');
    }

    /**
     * Get role statistics for dashboard or reports.
     */
    public function statistics(): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $stats = [
            'total_roles' => Role::count(),
            'roles_with_users' => Role::has('users')->count(),
            'empty_roles' => Role::doesntHave('users')->count(),
            'roles_by_permission_count' => Role::withCount('permissions')
                ->get()
                ->groupBy('permissions_count')
                ->map->count(),
        ];

        return response()->json($stats);
    }

    /**
     * Export roles to CSV.
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Role::class);

        $search = $request->get('search');

        $query = Role::with('permissions', 'users')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%");
            })
            ->orderBy('name');

        $roles = $query->get();

        $filename = 'roles_export_' . now()->format('Y_m_d_H_i_s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($roles) {
            $file = fopen('php://output', 'w');

            // CSV headers
            fputcsv($file, ['ID', 'Name', 'Guard Name', 'Permissions', 'Users Count', 'Can Be Deleted', 'Created At']);

            foreach ($roles as $role) {
                fputcsv($file, [
                    $role->id,
                    $role->name,
                    $role->guard_name,
                    $role->permissions->pluck('name')->implode(', '),
                    $role->users()->count(),
                    $role->canBeDeleted() ? 'Yes' : 'No',
                    $role->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Search roles for API (autocomplete, dropdowns, etc.)
     */
    public function search(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Role::class);

        $search = $request->get('q', '');
        $limit = min($request->get('limit', 10), 50); // Max 50 results

        $roles = Role::when($search, function ($query, $search) {
            $query->where('name', 'like', "%{$search}%");
        })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name'])
            ->map(function ($role) {
                return [
                    'id' => $role->id,
                    'name' => $role->name,
                    'label' => ucwords(str_replace('-', ' ', $role->name)),
                ];
            });

        return response()->json([
            'data' => $roles,
            'total' => $roles->count(),
        ]);
    }
}
