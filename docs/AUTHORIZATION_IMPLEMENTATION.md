# WatchTowerX Authorization Implementation

## Overview
Successfully implemented a comprehensive authorization system using **Spatie Laravel Permission**, **Laravel Sanctum**, and **Laravel Policies** for the WatchTowerX monitoring application.

## 🛡️ Components Implemented

### 1. **Spatie Laravel Permission Package**
- ✅ Installed `spatie/laravel-permission` v6.21.0
- ✅ Published and ran permission migrations
- ✅ Created roles and permissions tables

### 2. **Laravel Sanctum API Authentication**
- ✅ Configured Sanctum for API token authentication
- ✅ Added Sanctum middleware to API routes
- ✅ Created API endpoints with authorization

### 3. **Authorization Policies**
- ✅ Created policies for all major resources:
  - `MonitoredSystemPolicy`
  - `AlertPolicy` 
  - `ScheduledTaskPolicy`
  - `UserPolicy`

### 4. **User Model Enhancement**
- ✅ Added `HasRoles` and `HasApiTokens` traits
- ✅ Updated base Controller to use authorization traits

## 🎯 Roles & Permissions Structure

### **Roles Created:**
1. **Admin** - Full system access
2. **Manager** - Can manage most resources except users/settings
3. **Viewer** - Read-only access to monitoring data

### **Permissions Created:**
- `view monitored systems` / `manage monitored systems`
- `view alerts` / `manage alerts`
- `view scheduled tasks` / `manage scheduled tasks`
- `manage users`
- `manage system settings`
- `view dashboard`
- `view reports` / `export reports`

## 👥 Default Users Created

The seeder creates these test users:

| Email | Password | Role |
|-------|----------|------|
| admin@watchtowerx.com | password123 | Admin |
| manager@watchtowerx.com | password123 | Manager |
| viewer@watchtowerx.com | password123 | Viewer |

## 🔒 Authorization Implementation

### **Controllers with Authorization:**
- ✅ `MonitoredSitesController` - All CRUD operations authorized
- ✅ `ScheduledTasksController` - Admin/Manager only access
- ✅ `DashboardsController` - Role-based dashboard access
- ✅ `UserManagementController` - Admin-only user management

### **Frontend Integration:**
- ✅ Role-based navigation visibility
- ✅ Permission-based UI elements
- ✅ User role badges in dropdown
- ✅ SharePermissions middleware for Inertia.js

### **API Endpoints:**
- ✅ `/api/monitored-systems` - Full CRUD with authorization
- ✅ `/api/user` - User info with permissions/roles
- ✅ `/api/tokens` - API token management
- ✅ Protected routes with `auth:sanctum` middleware

## 🎨 UI Features

### **Navigation Updates:**
- Role-based menu items (Users link only for admins)
- Permission-based visibility for Monitored Sites, Alerts
- User role display in dropdown menu

### **User Management Page:**
- ✅ Created `/users` route for admin user management
- ✅ Role assignment interface with dropdowns
- ✅ Color-coded role badges
- ✅ Prevent self-role modification

## 🔧 Technical Implementation

### **Middleware:**
- `SharePermissions` - Shares user permissions with Inertia frontend
- `EnsureFrontendRequestsAreStateful` - Sanctum SPA authentication

### **Policy Methods Implemented:**
```php
// Example from MonitoredSystemPolicy
public function viewAny(User $user): bool
{
    return $user->hasAnyPermission(['view monitored systems', 'manage monitored systems']) ||
           $user->hasAnyRole(['admin', 'manager', 'viewer']);
}
```

### **API Controller Example:**
```php
public function index(): JsonResponse
{
    $this->authorize('viewAny', MonitoredSystem::class);
    // ... rest of method
}
```

## 📡 API Usage Examples

### **Get User Info:**
```bash
GET /api/user
Authorization: Bearer {token}
```

### **Create Monitored System:**
```bash
POST /api/monitored-systems
Authorization: Bearer {token}
Content-Type: application/json

{
    "name": "Example Site",
    "url": "https://example.com",
    "is_active": true
}
```

### **Generate API Token:**
```bash
POST /api/tokens
Authorization: Bearer {existing-token}
Content-Type: application/json

{
    "name": "My API Token"
}
```

## 🧪 Testing the Implementation

### **Login as Different Roles:**
1. **Admin**: Full access to all features including user management
2. **Manager**: Can manage monitored sites, alerts, view scheduled tasks  
3. **Viewer**: Read-only access to dashboard and monitoring data

### **Test Authorization:**
1. Try accessing `/users` as viewer (should be forbidden)
2. Try creating monitored sites as viewer (should be forbidden)
3. Check API endpoints with different role tokens

## 🔄 Next Steps / Future Enhancements

1. **Email Verification**: Add email verification requirement
2. **Two-Factor Auth**: Implement 2FA for admin accounts
3. **Audit Log**: Track user actions and permission changes
4. **Advanced Permissions**: Granular permissions per monitored site
5. **Team Management**: Multi-tenant organization support
6. **Rate Limiting**: API rate limits per user role

## 🛠️ Commands for Management

```bash
# Run the permission seeder
php artisan db:seed --class=RolePermissionSeeder

# Clear permission cache
php artisan permission:cache-reset

# List all permissions
php artisan permission:show

# Create new role
php artisan tinker
Role::create(['name' => 'operator']);

# Assign role to user
$user = User::find(1);
$user->assignRole('admin');
```

## 🔍 File Structure

```
app/
├── Http/
│   ├── Controllers/
│   │   ├── Api/ApiMonitoredSystemController.php
│   │   ├── UserManagementController.php
│   │   └── [Updated existing controllers]
│   ├── Middleware/SharePermissions.php
│   └── Policies/
│       ├── MonitoredSystemPolicy.php
│       ├── AlertPolicy.php
│       ├── ScheduledTaskPolicy.php
│       └── UserPolicy.php
├── Models/User.php [Updated]
database/
├── migrations/
│   └── 2025_10_19_*_create_permission_tables.php
└── seeders/RolePermissionSeeder.php
resources/js/
├── Layouts/AuthenticatedLayout.vue [Updated]
└── Pages/UserManagement/Index.vue [New]
```

This implementation provides a robust, scalable authorization system that can grow with the application's needs while maintaining security best practices.