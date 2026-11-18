<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Mail\WelcomeEmail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController extends Controller
{
    /**
     * Display a listing of users.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $search = $request->get('search');
        $roleFilter = $request->get('role');
        $perPage = $request->get('per_page', 15);

        $query = User::with('roles')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })
            ->when($roleFilter, function ($query, $roleFilter) {
                $query->whereHas('roles', function ($q) use ($roleFilter) {
                    $q->where('name', $roleFilter);
                });
            })
            ->orderBy('name');

        $users = $query->paginate($perPage)->withQueryString();

        $users->getCollection()->transform(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'roles' => $user->getRoleNames(),
                'created_at' => $user->created_at->format('M j, Y'),
                'is_active' => $user->is_active,
            ];
        });

        $roles = Role::all(['id', 'name']);

        return Inertia::render('UserManagement/Index', [
            'users' => $users,
            'roles' => $roles,
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Show the form for creating a new user.
     */
    public function create(): Response
    {
        $this->authorize('create', User::class);

        $roles = Role::all(['id', 'name']);

        return Inertia::render('UserManagement/Create', [
            'roles' => $roles,
        ]);
    }

    /**
     * Store a newly created user in storage.
     */
    public function store(StoreUserRequest $request)
    {
        $validated = $request->validated();

        // 'create users' alone must not allow minting an admin.
        if (! empty($validated['roles'])) {
            $this->authorize('manageRoles', new User);
        }

        // Generate a random password
        $generatedPassword = Str::random(12);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($generatedPassword),
        ]);

        // Assign roles if provided
        if (!empty($validated['roles'])) {
            $user->assignRole($validated['roles']);
        }

        // Send welcome email with generated password
        Mail::to($user->email)->send(new WelcomeEmail($user, $generatedPassword));

        return redirect()->route('users.index')
            ->with('message', 'User created successfully. A welcome email with login credentials has been sent.');
    }

    /**
     * Display the specified user.
     */
    public function show($user): Response
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('view', $user);

        $user->load('roles', 'permissions');

        return Inertia::render('UserManagement/Show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'is_active' => $user->is_active,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'created_at' => $user->created_at->format('M j, Y g:i A'),
                'updated_at' => $user->updated_at->format('M j, Y g:i A'),
            ],
        ]);
    }

    /**
     * Show the form for editing the specified user.
     */
    public function edit($user): Response
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('update', $user);

        $roles = Role::all(['id', 'name']);
        $user->load('roles');

        return Inertia::render('UserManagement/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_active' => $user->is_active,
                'roles' => $user->getRoleNames(),
            ],
            'roles' => $roles,
        ]);
    }

    /**
     * Update the specified user in storage.
     */
    public function update(UpdateUserRequest $request, $user)
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $validated = $request->validated();

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        // Only update password if provided
        if (!empty($validated['password'])) {
            $updateData['password'] = bcrypt($validated['password']);
        }

        $user->update($updateData);

        // Update roles if user has permission to manage roles
        if ($request->user()->can('manageRoles', $user) && isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        return redirect()->route('users.index')
            ->with('message', 'User updated successfully.');
    }

    /**
     * Remove the specified user from storage.
     */
    public function destroy($user)
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('delete', $user);

        // Prevent deletion of the last admin user
        if ($user->hasRole('admin')) {
            $adminCount = User::role('admin')->count();
            if ($adminCount <= 1) {
                return back()->withErrors([
                    'delete' => 'Cannot delete the last admin user.'
                ]);
            }
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('message', 'User deleted successfully.');
    }

    /**
     * Update user roles.
     */
    public function updateRoles(Request $request, $user)
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('manageRoles', $user);

        $validated = $request->validate([
            'roles' => 'array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        // Sync user roles
        $user->syncRoles($validated['roles'] ?? []);

        return back()->with('message', 'User roles updated successfully.');
    }

    /**
     * Toggle user status (activate/deactivate).
     */
    public function toggleStatus($user)
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('update', $user);

        $user->update(['is_active' => !$user->is_active]);

        $message = $user->is_active ? 'User activated successfully.' : 'User deactivated successfully.';

        return back()->with('message', $message);
    }

    /**
     * Handle bulk actions on multiple users.
     */
    public function bulkAction(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|in:activate,deactivate,delete',
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'exists:users,id',
        ]);

        $users = User::whereIn('id', $validated['user_ids'])->get();
        $currentUser = $request->user();

        foreach ($users as $user) {
            // Skip if user doesn't have permission for this specific user
            switch ($validated['action']) {
                case 'activate':
                case 'deactivate':
                    if (!$currentUser->can('update', $user)) {
                        continue 2;
                    }
                    break;
                case 'delete':
                    if (!$currentUser->can('delete', $user)) {
                        continue 2;
                    }
                    break;
            }
        }

        $count = 0;
        $message = '';

        switch ($validated['action']) {
            case 'activate':
                $count = User::whereIn('id', $validated['user_ids'])->update(['is_active' => true]);
                $message = "Successfully activated {$count} user(s).";
                break;

            case 'deactivate':
                $count = User::whereIn('id', $validated['user_ids'])->update(['is_active' => false]);
                $message = "Successfully deactivated {$count} user(s).";
                break;

            case 'delete':
                // Prevent deletion of admin users if it would leave no admins
                $adminUsers = $users->filter(fn($user) => $user->hasRole('admin'));
                $remainingAdmins = User::role('admin')->whereNotIn('id', $validated['user_ids'])->count();

                if ($adminUsers->count() > 0 && $remainingAdmins == 0) {
                    return back()->withErrors([
                        'bulk_action' => 'Cannot delete all admin users.'
                    ]);
                }

                $count = User::whereIn('id', $validated['user_ids'])->delete();
                $message = "Successfully deleted {$count} user(s).";
                break;
        }

        return back()->with('message', $message);
    }

    /**
     * Export users to CSV.
     */
    public function export(Request $request)
    {
        $this->authorize('export', User::class);

        $search = $request->get('search');
        $roleFilter = $request->get('role');

        $query = User::with('roles')
            ->when($search, function ($query, $search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            })
            ->when($roleFilter, function ($query, $roleFilter) {
                $query->whereHas('roles', function ($q) use ($roleFilter) {
                    $q->where('name', $roleFilter);
                });
            })
            ->orderBy('name');

        $users = $query->get();

        $filename = 'users_export_' . now()->format('Y_m_d_H_i_s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($users) {
            $file = fopen('php://output', 'w');

            // CSV headers
            fputcsv($file, ['ID', 'Name', 'Email', 'Email Verified', 'Active', 'Roles', 'Created At']);

            foreach ($users as $user) {
                fputcsv($file, [
                    $user->id,
                    $user->name,
                    $user->email,
                    $user->email_verified_at ? 'Yes' : 'No',
                    $user->is_active ? 'Yes' : 'No',
                    $user->getRoleNames()->implode(', '),
                    $user->created_at->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Search users for API (autocomplete, dropdowns, etc.)
     */
    public function search(Request $request)
    {
        $this->authorize('viewAny', User::class);

        $search = $request->get('q', '');
        $limit = min($request->get('limit', 10), 50); // Max 50 results

        $users = User::when($search, function ($query, $search) {
            $query->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%");
        })
            ->where('is_active', true)
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'email'])
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'label' => $user->name . ' (' . $user->email . ')',
                ];
            });

        return response()->json([
            'data' => $users,
            'total' => $users->count(),
        ]);
    }
}
