<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Mail\WelcomeEmail;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditHistoryService;
use App\Services\Audit\AuditLogger;
use App\Services\SystemServices\CsvExporter;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserManagementController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AuditHistoryService $history,
    ) {}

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

        $users->getCollection()->transform(function ($user) use ($request) {
            return [
                'can' => $this->allowedActions($request->user(), $user),
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'roles' => $user->getRoleNames(),
                'created_at' => $user->created_at->format(TimezoneService::DISPLAY_DATE),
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
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // 'create users' alone must not allow minting an admin, and a role
        // manager can only hand out roles whose permissions they hold.
        if (! empty($validated['roles'])) {
            $this->authorize('assignRoles', [new User, $validated['roles']]);
        }

        // Generate a random password
        $generatedPassword = Str::random(12);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($generatedPassword),
        ]);

        // Assign roles if provided
        if (! empty($validated['roles'])) {
            $user->assignRole($validated['roles']);
            $this->audit->recordList($user, 'roles', [], $validated['roles']);
        }

        // Send welcome email with generated password
        Mail::to($user->email)->send(new WelcomeEmail($user, $generatedPassword));

        return redirect()->route('users.index')
            ->with('message', 'User created successfully. A welcome email with login credentials has been sent.');
    }

    /**
     * Display the specified user.
     */
    public function show(Request $request, $user): Response
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('view', $user);

        $user->load('roles', 'permissions');

        return Inertia::render('UserManagement/Show', [
            'user' => [
                'can' => $this->allowedActions($request->user(), $user),
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'is_active' => $user->is_active,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
                'created_at' => $user->created_at->format(TimezoneService::DISPLAY_DATETIME),
                'updated_at' => $user->updated_at->format(TimezoneService::DISPLAY_DATETIME),
            ],
            // Recent audit entries for the History tab, only for those who may read the audit log.
            'history' => Gate::allows('view-audit-log') ? $this->history->forUser($user) : null,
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
    public function update(UpdateUserRequest $request, $user): RedirectResponse
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $validated = $request->validated();

        $syncRoles = $request->user()->can('manageRoles', $user) && isset($validated['roles']);

        if ($syncRoles) {
            $this->authorize('assignRoles', [$user, $validated['roles']]);
        }

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        // Only update password if provided
        if (! empty($validated['password'])) {
            $updateData['password'] = bcrypt($validated['password']);
        }

        $user->update($updateData);

        // Update roles if user has permission to manage roles
        if ($syncRoles) {
            $before = $user->getRoleNames();
            $user->syncRoles($validated['roles']);
            $this->audit->recordList($user, 'roles', $before, $validated['roles']);
        }

        return redirect()->route('users.index')
            ->with('message', 'User updated successfully.');
    }

    /**
     * Remove the specified user from storage.
     */
    public function destroy($user): RedirectResponse
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('delete', $user);

        if ($user->isLastAdmin()) {
            return back()->withErrors([
                'delete' => 'Cannot delete the last admin user.',
            ]);
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('message', 'User deleted successfully.');
    }

    /**
     * Update user roles.
     */
    public function updateRoles(Request $request, $user): RedirectResponse
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('manageRoles', $user);

        $validated = $request->validate([
            'roles' => 'array',
            'roles.*' => 'string|exists:roles,name',
        ]);

        $this->authorize('assignRoles', [$user, $validated['roles'] ?? []]);

        // Sync user roles
        $before = $user->getRoleNames();
        $user->syncRoles($validated['roles'] ?? []);
        $this->audit->recordList($user, 'roles', $before, $validated['roles'] ?? []);

        return back()->with('message', 'User roles updated successfully.');
    }

    /**
     * Toggle user status (activate/deactivate).
     */
    public function toggleStatus($user): RedirectResponse
    {
        if (is_numeric($user)) {
            $user = User::findOrFail($user);
        }
        $this->authorize('toggleStatus', $user);

        if ($user->is_active && $this->wouldLeaveNoActiveAdmin([$user->id])) {
            return back()->withErrors([
                'status' => 'Cannot deactivate the last active admin user.',
            ]);
        }

        $user->update(['is_active' => ! $user->is_active]);

        $message = $user->is_active ? 'User activated successfully.' : 'User deactivated successfully.';

        return back()->with('message', $message);
    }

    /**
     * Handle bulk actions on multiple users.
     */
    public function bulkAction(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'action' => 'required|in:activate,deactivate,delete',
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'exists:users,id',
        ]);

        $users = User::whereIn('id', $validated['user_ids'])->get();

        // Fail closed: every targeted user must be authorized, or nothing happens.
        $ability = $validated['action'] === 'delete' ? 'delete' : 'toggleStatus';
        foreach ($users as $user) {
            $this->authorize($ability, $user);
        }

        $count = 0;
        $message = '';

        switch ($validated['action']) {
            case 'activate':
                $count = User::whereIn('id', $validated['user_ids'])->update(['is_active' => true]);
                $message = "Successfully activated {$count} user(s).";
                break;

            case 'deactivate':
                if ($this->wouldLeaveNoActiveAdmin($validated['user_ids'])) {
                    return back()->withErrors([
                        'bulk_action' => 'Cannot deactivate every active admin user.',
                    ]);
                }

                $count = User::whereIn('id', $validated['user_ids'])->update(['is_active' => false]);
                $message = "Successfully deactivated {$count} user(s).";
                break;

            case 'delete':
                // Prevent deletion of admin users if it would leave no admins
                $adminUsers = $users->filter(fn ($user) => $user->hasRole('admin'));
                $remainingAdmins = User::role('admin')->whereNotIn('id', $validated['user_ids'])->count();

                if ($adminUsers->count() > 0 && $remainingAdmins == 0) {
                    return back()->withErrors([
                        'bulk_action' => 'Cannot delete all admin users.',
                    ]);
                }

                $count = User::whereIn('id', $validated['user_ids'])->delete();
                $message = "Successfully deleted {$count} user(s).";
                break;
        }

        return back()->with('message', $message);
    }

    /**
     * Which per-user controls the signed-in user may see (e.g. not on their own account).
     *
     * @return array{toggle_status: bool, delete: bool}
     */
    private function allowedActions(User $viewer, User $user): array
    {
        return [
            'toggle_status' => $viewer->can('toggleStatus', $user),
            'delete' => $viewer->can('delete', $user),
        ];
    }

    /**
     * Whether switching these users off would leave no active admin able to sign in.
     *
     * @param  array<int, int|string>  $userIds
     */
    private function wouldLeaveNoActiveAdmin(array $userIds): bool
    {
        $activeAdmins = fn () => User::role('admin')->where('is_active', true);

        return $activeAdmins()->whereIn('id', $userIds)->exists()
            && ! $activeAdmins()->whereNotIn('id', $userIds)->exists();
    }

    /**
     * Export users to CSV.
     */
    public function export(Request $request, CsvExporter $csv): StreamedResponse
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

        return $csv->download('users', ['ID', 'Name', 'Email', 'Email Verified', 'Active', 'Roles', 'Created At'], $users->map(fn ($user) => [
            $user->id,
            $user->name,
            $user->email,
            $user->email_verified_at ? 'Yes' : 'No',
            $user->is_active ? 'Yes' : 'No',
            $user->getRoleNames()->implode(', '),
            $user->created_at->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Search users for API (autocomplete, dropdowns, etc.)
     */
    public function search(Request $request): JsonResponse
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
                    'label' => $user->name.' ('.$user->email.')',
                ];
            });

        return response()->json([
            'data' => $users,
            'total' => $users->count(),
        ]);
    }
}
