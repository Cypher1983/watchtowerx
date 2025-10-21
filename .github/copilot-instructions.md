# WatchTowerX Monitoring Dashboard - AI Agent Instructions

## Project Architecture

**WatchTowerX** is a Laravel 12 + Vue.js 3 + Inertia.js monitoring application with role-based access control. It monitors website uptime, processes email notifications, and sends alerts via Telegram with comprehensive user management.

### Stack Overview
- **Backend**: Laravel 12 with custom services, policies, and command architecture
- **Frontend**: Vue.js 3 Composition API + Inertia.js SPA-like experience
- **Database**: MySQL/SQLite with Eloquent models and migration-based schema
- **Authentication**: Laravel Breeze + Sanctum for API tokens
- **Authorization**: Spatie Permission package with custom policy hierarchy
- **Styling**: Tailwind CSS with custom dark theme design system
- **Charts**: Chart.js 4.5 with dynamic imports and responsive design
- **Real-time**: Laravel Pail for log monitoring, queue workers for background tasks

## Core Components & Patterns

### Authentication & Authorization Architecture
- **Spatie Permissions**: Three-tier role system (Admin/Manager/Viewer) with granular permissions
- **BasePolicy Pattern**: All policies extend `BasePolicy` which provides admin bypass in `before()` method
- **Admin Protection**: Database constraints prevent deletion of last admin user and admin role
- **SharePermissions Middleware**: Shares user permissions with Inertia frontend for reactive permission-based UI
- **Custom Role Model**: Extends Spatie's Role with `isAdmin()`, `canBeDeleted()` helper methods
- **Permission Caching**: Uses Spatie's built-in cache with `permission:cache-reset` command

### Service Architecture & Dependency Injection
- **UrlMonitorService**: Core monitoring with configurable timeouts (60s), status validation, and dual-channel alerting
- **TelegramService**: MarkdownV2 formatting with comprehensive `escapeMarkdownV2()` method and activity logging
- **TimezoneService**: Configurable timezone with Blade directives (`@datetime`, `@appTimezone`) and automatic conversion
- **ConfigService**: Database-driven feature flags with global PHP helpers and metadata system
- **EmailProcessedService**: IMAP integration metrics and processing statistics

### Database-Driven Task Scheduling System
- **ScheduledTask Model**: Tasks stored in database with JSON options, dynamically loaded in `routes/console.php`
- **Dynamic Loading**: `Schema::hasTable()` check prevents errors during migrations
- **Web Interface**: Full CRUD with enable/disable toggles, no code deployments needed
- **Cron Integration**: Standard expressions with Laravel's `->cron()` method
- **Options Support**: JSON field for `withoutOverlapping`, `runInBackground`, logging paths

## Key Conventions & Code Patterns

### Feature Flags & Configuration System
```php
// Global helper functions (autoloaded in composer.json)
if (is_feature_enabled('send_monitored_site_email')) {
    Mail::to($this->alertEmail)->send(new SiteDownAlert($site));
}

// Toggle configuration with database persistence
toggle_app_config('feature_flag');

// Get config with fallback defaults
$value = app_config('key_name', 'default_value');

// Available feature flags:
// - send_monitored_site_email
// - send_monitored_site_notifications
```

### Telegram Integration Patterns
```php
// ALWAYS escape for MarkdownV2 - critical for message delivery
$escaped = $this->telegramService->escapeMarkdownV2($text);

// Use configured default bot/chat
$result = $this->telegramService->sendDefaultMessage($message);

// All messages automatically logged to telegram_activity table
// Links require special escaping: str_replace('|', '\\|', $url)

// Message format pattern example:
$message = "🚨 *Alert Title*\\n\\n" .
    "*Detail*: " . $this->telegramService->escapeMarkdownV2($value) . "\\n" .
    "*URL*: \\[Site Name\\]\\(example\\.com\\)\\n";
```

### Frontend Component Architecture
- **Dashboard Components**: Modular widgets in `resources/js/Components/Dashboard/`
- **Chart.js Integration**: Dynamic imports prevent bundle bloat, dark theme defaults
- **Inertia Page Props**: Data passed from controllers, reactive to permission changes
- **Portal Dropdowns**: `<Teleport to="body">` prevents z-index issues with sticky headers
- **Permission-Based Rendering**: `v-if="$page.props.auth.user.can?.permission"` patterns

### Mobile-First Responsive Design System
- **Breakpoint Strategy**: Mobile-first approach with progressive enhancement
- **Grid System**: CSS Grid with responsive column spans (`grid-column: span 12` → `span 6` → `span 4`)
- **Navigation Pattern**: Collapsible hamburger menu with `showingNavigationDropdown` state
- **Chart Responsiveness**: Dynamic height/width based on viewport with `maintainAspectRatio: false`
- **Table Handling**: Horizontal scroll containers with proper mobile column priorities

### Authorization Policy Patterns
```php
// All policies extend BasePolicy for admin bypass
abstract class BasePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('admin') ? true : null;
    }
}

// Policy method pattern - check specific permissions
public function viewAny(User $user): bool
{
    return $user->hasAnyPermission(['view alerts', 'manage alerts']);
}

// Self-access pattern for user resources
public function update(User $user, User $model): bool
{
    return $user->id === $model->id || $user->hasPermissionTo('manage users');
}
```

## Mobile-First Responsive Design Patterns

### Responsive Navigation Architecture
```vue
<!-- AuthenticatedLayout.vue - Mobile navigation pattern -->
<div class="sm:hidden">
    <button @click="showingNavigationDropdown = !showingNavigationDropdown">
        <!-- Hamburger menu with animated icon -->
        <svg class="size-6" :class="{'hidden': showingNavigationDropdown, 'inline-flex': !showingNavigationDropdown}">
    </button>
</div>

<!-- Responsive navigation links -->
<ResponsiveNavLink 
    v-if="$page.props.auth.user.can?.viewTelegramActivities"
    :href="route('telegram-activity')"
    :active="route().current('telegram-activity')"
>
    Telegram Activities
</ResponsiveNavLink>
```

### Grid System & Layout Patterns
```vue
<!-- Dashboard.vue - Responsive grid system -->
<template>
    <div class="dashboard-grid">
        <!-- Mobile: span 12, Tablet: span 6, Desktop: span 4 -->
        <section class="summary-section">
            <SummaryCards :data="summaryData" />
        </section>
        
        <!-- Charts adapt to screen size -->
        <section class="charts-section">
            <Chart :height="chartDimensions.uptimeHeight" />
        </section>
    </div>
</template>

<style>
.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(12, 1fr);
    gap: 16px;
}

@media (max-width: 768px) {
    .dashboard-grid {
        gap: 12px;
        grid-template-columns: 1fr; /* Single column on mobile */
    }
    
    .summary-section {
        padding: 12px;
        border-radius: 8px;
    }
}
</style>
```

### Chart Responsiveness Patterns
```javascript
// Dashboard.vue - Dynamic chart dimensions
const chartDimensions = computed(() => {
    if (typeof window === 'undefined') return { uptimeHeight: 200, chartHeight: 180 };
    
    const width = window.innerWidth;
    if (width <= 480) {
        return { uptimeHeight: 150, chartHeight: 160 };
    } else if (width <= 768) {
        return { uptimeHeight: 180, chartHeight: 170 };
    }
    return { uptimeHeight: 220, chartHeight: 180 };
});

// Chart.vue - Mobile-optimized options
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false }, // Hidden on mobile for space
    },
    scales: {
        x: {
            ticks: {
                maxTicksLimit: width <= 480 ? 4 : 8 // Fewer ticks on mobile
            }
        }
    }
};
```

### Table & Data Display Patterns
```vue
<!-- MonitoredSites/Index.vue - Mobile table handling -->
<template>
    <div class="table-container">
        <!-- Mobile card view for narrow screens -->
        <div class="sm:hidden">
            <div v-for="site in sites.data" class="mobile-card">
                <div class="card-header">{{ site.name }}</div>
                <div class="card-details">
                    <span :class="site.is_online ? 'status-up' : 'status-down'">
                        {{ site.status }}
                    </span>
                </div>
            </div>
        </div>
        
        <!-- Desktop table view -->
        <table class="hidden sm:table">
            <thead>
                <tr class="whitespace-nowrap">
                    <th>Site Name</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
        </table>
    </div>
</template>

<style>
.table-container {
    overflow-x: auto; /* Horizontal scroll fallback */
}

.mobile-card {
    background: rgb(11, 18, 32);
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 8px;
}

@media (max-width: 640px) {
    .table-container {
        margin: 0 -8px; /* Extend to screen edges */
    }
}
</style>
```

### Form & Input Responsive Patterns
```vue
<!-- Responsive form layouts -->
<template>
    <form class="form-grid">
        <div class="form-group">
            <label class="form-label">Site Name</label>
            <TextInput class="form-input" />
        </div>
    </form>
</template>

<style>
.form-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}

@media (min-width: 640px) {
    .form-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

.form-input {
    width: 100%;
    font-size: 16px; /* Prevents zoom on iOS */
}

@media (max-width: 480px) {
    .form-group {
        margin-bottom: 12px;
    }
    
    .form-label {
        font-size: 14px;
        margin-bottom: 6px;
    }
}
</style>
```

### Mobile-Specific UI Components
```vue
<!-- TelegramPanel.vue - Mobile activity feed -->
<template>
    <div class="telegram-panel">
        <div class="panel-header">
            <h3 class="panel-title">Recent Activity</h3>
        </div>
        
        <div class="activity-list">
            <div v-for="activity in activities" class="activity-item">
                <!-- Mobile: Stack vertically, Desktop: Inline -->
                <div class="activity-meta">
                    <span class="activity-time">{{ activity.time }}</span>
                    <span class="activity-channel">{{ activity.channel }}</span>
                </div>
                <div class="activity-message">{{ activity.text }}</div>
            </div>
        </div>
    </div>
</template>

<style>
.activity-meta {
    display: flex;
    gap: 8px;
    align-items: center;
    margin-bottom: 4px;
}

@media (max-width: 480px) {
    .activity-meta {
        flex-direction: column;
        align-items: flex-start;
        gap: 2px;
    }
    
    .activity-time {
        font-size: 12px;
    }
    
    .activity-message {
        font-size: 13px;
        line-height: 1.4;
    }
}
</style>
```

### Responsive Typography & Spacing
```css
/* Mobile-first typography system */
.dashboard-title {
    font-size: 1.125rem; /* 18px mobile */
    font-weight: 600;
}

@media (min-width: 640px) {
    .dashboard-title {
        font-size: 1.25rem; /* 20px tablet+ */
    }
}

/* Responsive spacing system */
.dashboard-content {
    padding: 8px; /* Mobile */
}

@media (min-width: 640px) {
    .dashboard-content {
        padding: 16px; /* Tablet */
    }
}

@media (min-width: 1024px) {
    .dashboard-content {
        padding: 20px; /* Desktop */
    }
}

/* Touch-friendly targets */
.btn, .nav-link {
    min-height: 44px; /* iOS recommended touch target */
    padding: 12px 16px;
}

@media (max-width: 480px) {
    .btn {
        width: 100%; /* Full-width buttons on mobile */
        margin-bottom: 8px;
    }
}
```

### Mobile Performance Optimizations
```javascript
// Lazy loading for mobile
const { Chart, registerables } = await import('chart.js');

// Reduced data for mobile
const mobileDataLimit = window.innerWidth <= 768 ? 15 : 30;

// Touch event handling
const handleTouch = (event) => {
    event.preventDefault(); // Prevent double-tap zoom
};

// Viewport meta optimization
// <meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
```

## Theme Consistency & Design System

### Dark Theme Color Palette
```css
/* Core color system used throughout the application */
.text-light {
    color: rgb(230, 238, 246); /* Primary text color */
}

.text-muted {
    color: rgb(154, 164, 178); /* Secondary/muted text */
}

.bg-dark-card {
    background: rgb(11, 18, 32); /* Card backgrounds */
}

/* Primary colors from tailwind.config.js */
primary: {
    DEFAULT: rgb(110, 231, 183),  /* Primary green */
    light: rgb(167, 243, 208),    /* Light green */
    dark: rgb(16, 185, 129),      /* Dark green */
}
```

### Layout & Card Patterns
```vue
<!-- Standard page layout pattern -->
<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Page Title</h2>
                    <p class="text-sm text-muted mt-1">Page description</p>
                </div>
                <div class="flex space-x-2">
                    <!-- Action buttons -->
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Card with consistent styling -->
                <div class="bg-dark-card rounded-lg p-4 border border-white/10">
                    <!-- Card content -->
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
```

### Status Badges & Role Colors
```javascript
// Consistent status badge colors
const getBadgeColor = (isActive) => {
    return isActive 
        ? 'bg-green-400/10 text-green-400 border-green-400/20' 
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

// Role-based color system
const getRoleBadgeColor = (role) => {
    const colors = {
        'admin': 'bg-red-400/10 text-red-400 border-red-400/20',
        'manager': 'bg-blue-400/10 text-blue-400 border-blue-400/20',
        'user': 'bg-green-400/10 text-green-400 border-green-400/20',
        'viewer': 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20'
    };
    return colors[role.toLowerCase()] || 'bg-gray-400/10 text-gray-400 border-gray-400/20';
};
```

### Form Input Styling
```css
/* Custom form elements matching dark theme */
.role-select {
    background: rgb(26, 35, 50);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    padding: 6px 10px;
    color: rgb(230, 238, 246);
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 120px;
}

.role-select:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.role-select:focus {
    outline: none;
    border-color: rgb(96, 165, 250);
    box-shadow: 0 0 0 1px rgb(96, 165, 250);
}
```

### Table & List Patterns
```vue
<!-- Consistent table styling -->
<div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full">
            <thead class="bg-white/5 border-b border-white/10">
                <tr>
                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                        Column Header
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
                <tr class="hover:bg-white/5 transition-colors">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <!-- Cell content -->
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
```

### Pagination Component Pattern
```vue
<!-- Standard pagination styling -->
<div class="px-6 py-4 border-t border-white/10">
    <div class="flex items-center justify-between">
        <div class="text-sm text-muted">
            Showing {{ items.from }} to {{ items.to }} of {{ items.total }} results
        </div>
        <div class="flex space-x-1">
            <Link
                v-if="link.url"
                :href="link.url"
                :class="[
                    'px-3 py-2 text-sm border rounded transition-colors',
                    link.active 
                        ? 'bg-primary border-primary text-white' 
                        : 'border-white/20 text-muted hover:bg-white/5'
                ]"
            >
                <span v-html="link.label"></span>
            </Link>
        </div>
    </div>
</div>
```

### Button Hierarchy & Styling
```vue
<!-- Primary action button -->
<PrimaryButton>
    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <!-- Icon -->
    </svg>
    Primary Action
</PrimaryButton>

<!-- Secondary action button -->
<SecondaryButton>
    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <!-- Icon -->
    </svg>
    Secondary Action
</SecondaryButton>

<!-- Danger action button -->
<DangerButton>
    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <!-- Icon -->
    </svg>
    Delete Action
</DangerButton>
```

### Empty State Patterns
```vue
<!-- Consistent empty state design -->
<tr v-if="items.length === 0">
    <td colspan="6" class="px-6 py-12 text-center">
        <div class="text-muted">
            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <!-- Relevant icon -->
            </svg>
            <h3 class="mt-2 text-sm font-medium text-light">No items found</h3>
            <p class="mt-1 text-sm text-muted">Get started by creating a new item.</p>
            <Link v-if="!filters.search" :href="route('items.create')" class="mt-4 inline-block">
                <PrimaryButton>Create Your First Item</PrimaryButton>
            </Link>
        </div>
    </td>
</tr>
```

## Critical Workflows

### Development Setup
```bash
# Single command for all services
composer dev
# Runs: Laravel server, queue worker, pail logs, Vite dev server

# Individual commands
npm run dev          # Vite with HMR
php artisan serve    # Laravel server
php artisan pail     # Real-time logs
```

### Admin Management Commands
```bash
php artisan admin:reset-password     # Reset admin password
php artisan admin:test-access {id}   # Test user permissions
php artisan admin:policy-summary     # Show authorization matrix
php artisan timezone:set            # Configure app timezone
```

### Monitoring & Alerts
- **Status Change Detection**: Only alerts when site status changes (up ↔ down)
- **Consecutive Failure Tracking**: Escalation based on failure count
- **Dual Channel Alerts**: Email + Telegram with feature flags
- **URL Normalization**: Automatic HTTPS addition and trailing slash removal

## Integration Points

### Email Processing (IMAP)
- **Webklex IMAP**: Configured in `config/imap.php` for email monitoring
- **MonitorRASupportEmail**: Processes support tickets with MarkdownV2 formatting
- **EmailProcessedService**: Tracks email processing metrics

### External Dependencies
- **Chart.js 4.5**: Dynamic imports for performance, dark theme optimized
- **Spatie Permissions**: Custom Role model extends base with admin protection
- **Laravel Sanctum**: API authentication for potential future API endpoints
- **Telegram Bot API**: Direct HTTP calls with proper error handling

## File Organization Patterns

### Policy Structure
```
app/Policies/
├── BasePolicy.php           # Admin bypass, extend for all policies
├── UserPolicy.php          # Self-edit + admin manage pattern
├── RolePolicy.php          # Admin-only with role protection
└── MonitoredSystemPolicy.php # View/manage permission split
```

### Frontend Architecture
```
resources/js/
├── Components/Dashboard/    # Reusable dashboard widgets
├── Layouts/                # AuthenticatedLayout with navigation
├── Pages/                  # Inertia page components
└── composables/            # Vue composables for shared logic
```

### Service Layer
```
app/Services/
├── UrlMonitorService.php   # Core monitoring with alert integration
├── TelegramService.php     # MarkdownV2 messaging + activity logging
├── TimezoneService.php     # Timezone conversion utilities
└── ConfigService.php      # Feature flags and app configuration
```

## Domain-Specific Knowledge

### Monitoring Logic
- **Valid Status Codes**: 200,201,202,204,301,302,304 considered "up"
- **Error Classification**: Distinguishes 4xx, 5xx, and connection errors
- **Response Time**: Microsecond precision stored as milliseconds
- **Uptime Calculation**: 30-day rolling average with cache optimization

### User Management
- **Role Hierarchy**: Admin > Manager > Viewer with specific permission sets
- **Bulk Operations**: Multi-select with protection against admin deletion
- **CSV Export**: Filtered export functionality for users and roles
- **Status Management**: Active/inactive users with toggle controls

### Telegram Formatting
- **MarkdownV2 Required**: All special characters must be escaped
- **Message Logging**: Every message stored in `telegram_activity` table
- **Channel Support**: Multiple bot configurations for different purposes
- **Timezone Display**: Messages include configured timezone information

---

*Always check feature flags before implementing notifications. Use proper MarkdownV2 escaping for Telegram. Extend BasePolicy for new authorization policies. Follow the responsive design patterns established in existing components.*

## Advanced Patterns & Implementation Details

### Database Migration Patterns
```php
// Schema checks for dynamic loading (routes/console.php)
if (Schema::hasTable('scheduled_tasks')) {
    foreach (ScheduledTask::where('is_enabled', true)->get() as $task) {
        $schedule = Schedule::command($task->command)->cron($task->cron_expression);
    }
}

// Admin protection constraints
Schema::table('users', function (Blueprint $table) {
    $table->boolean('is_active')->default(true);
    // Cannot delete last admin user
});
```

### Vue.js Component Conventions
```vue
<!-- Dashboard component structure -->
<template>
  <div class="chart-container">
    <h3 class="chart-title">{{ title }}</h3>
    <canvas :id="chartId"></canvas>
  </div>
</template>

<script setup>
// Dynamic Chart.js import pattern
onMounted(async () => {
  const { Chart, registerables } = await import('chart.js');
  Chart.register(...registerables);
  // Dark theme defaults applied automatically
});
</script>

<!-- Permission-based rendering -->
<NavLink
  v-if="$page.props.auth.user.can?.viewMonitoredSites"
  :href="route('monitored-sites.index')"
>
  Monitored Sites
</NavLink>
```

### Error Handling & Logging
```php
// UrlMonitorService error classification
try {
    $response = Http::timeout($this->timeoutSeconds)->get($site->url);
    $statusCode = $response->status();
    
    if (in_array($statusCode, $this->validStatusCodes)) {
        $this->handleSiteOnline($site, $responseTime, $statusCode);
    } elseif ($statusCode >= 400 && $statusCode < 500) {
        $error = "Client Error ({$statusCode})";
    } elseif ($statusCode >= 500) {
        $error = "Server Error ({$statusCode})";
    }
} catch (ConnectionException $e) {
    $error = "Connection failed: " . $e->getMessage();
}
```

### Configuration & Environment Patterns
```bash
# Environment variables structure
APP_TIMEZONE=UTC                    # Configurable timezone
TELEGRAM_SUPPORT_BOT_TOKEN=         # Primary bot
TELEGRAM_SUPPORT_CHAT_ID=           # Primary chat
TELEGRAM_SANRAL_BOT_TOKEN=          # Secondary bot for email processing
TELEGRAM_SANRAL_CHAT_ID=            # Secondary chat

# Feature flag database structure
Config::create([
    'key' => 'send_monitored_site_email',
    'value' => true,
    'metadata' => json_encode([
        'title' => 'Email Notifications',
        'description' => 'Send email alerts for site status changes'
    ])
]);
```

### Frontend State Management
```javascript
// Inertia.js prop sharing from SharePermissions middleware
// app/Http/Middleware/SharePermissions.php
$permissions = [
    'viewMonitoredSites' => $user->can('view monitored systems'),
    'manageUsers' => $user->can('manage users'),
    'viewTelegramActivities' => $user->can('view monitored systems'),
];

// Accessible in Vue as $page.props.auth.user.can
```

### Command Architecture
```php
// Admin commands pattern (app/Console/Commands/)
class PolicySummary extends Command
{
    protected $signature = 'admin:policy-summary';
    
    public function handle()
    {
        // Show authorization matrix
        $this->table(['Resource', 'Admin', 'Manager', 'Viewer'], [
            ['Users', '✓ Full', '✗ None', '✗ None'],
            ['Alerts', '✓ Full', '✓ View/Create', '✓ View Only'],
        ]);
    }
}

// Email monitoring with IMAP integration
class MonitorRASupportEmail extends Command
{
    public function handle()
    {
        $client = Client::account('sanral');
        $messages = $client->getFolder('INBOX')->query()->unseen()->get();
        
        foreach ($messages as $message) {
            $escaped = $this->telegramService->escapeMarkdownV2($message->getSubject());
            $this->telegramService->sendDefaultMessage($escaped);
        }
    }
}
```

### Model Relationships & Scopes
```php
// MonitoredSystem model patterns
class MonitoredSystem extends Model
{
    protected $casts = [
        'last_checked_at' => 'datetime',
        'last_downtime_at' => 'datetime',
        'is_active' => 'boolean',
    ];
    
    // Relationship for status logging
    public function statusLogs()
    {
        return $this->hasMany(MonitoredSystemStatusLog::class);
    }
    
    // Scope for active monitoring
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
    
    // Calculate uptime percentage
    public function getUptimePercentageAttribute()
    {
        return UptimeCalculationService::calculate30DayUptime($this);
    }
}

// Custom Role model extending Spatie
class Role extends SpatieRole
{
    public function isAdmin(): bool
    {
        return $this->name === 'admin';
    }
    
    public function canBeDeleted(): bool
    {
        return !$this->isAdmin();
    }
}
```

### Testing & Development Utilities
```bash
# Development workflow commands
composer dev                        # Start all services concurrently
php artisan admin:test-access 1     # Test user permissions
php artisan admin:policy-summary    # Show authorization matrix
php artisan permission:cache-reset  # Clear permission cache
php artisan monitor:urls            # Manual monitoring run
php artisan pail                    # Real-time log monitoring

# Queue processing for background tasks
php artisan queue:listen --tries=1  # Part of composer dev
```