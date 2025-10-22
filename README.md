# WatchTowerX Monitoring Dashboard

<p align="center">
  <img src="public/images/logo.png" alt="WatchTowerX Logo" width="200">
</p>

**Advanced URL and Service Monitoring System with Modern Dashboard & User Management**

Built with Laravel 12 + Vue.js 3 + Inertia.js + Spatie Permissions

## Overview

WatchTowerX is a comprehensive monitoring solution that tracks website uptime, email processing, and system health with a modern Vue.js dashboard. The application automatically monitors registered websites, logs their status, and provides real-time alerts through multiple channels including email and Telegram notifications. Features include interactive charts, real-time updates, role-based access control, complete user management system, and a responsive dark-themed interface.

## Features

### 🎯 **Core Monitoring**

-   **Multi-Site Monitoring**: Monitor multiple websites/services for uptime and response time
-   **Intelligent Status Detection**: Supports multiple HTTP status codes (200, 201, 202, 204, 301, 302, 304)
-   **Connection Error Handling**: Detailed error reporting for DNS, timeout, and connection issues
-   **Response Time Tracking**: Millisecond-precision response time measurement
-   **Dual Alert System**: Email and Telegram notifications for site status changes
-   **Status Tracking**: Tracks consecutive failures, downtime history, and recovery
-   **Email Processing Monitoring**: Track email queue processing and performance
-   **Configurable Notifications**: Feature flags to enable/disable email and Telegram alerts

### 📊 **Modern Dashboard**

-   **Interactive Charts**: Real-time uptime, error counts, and email processing metrics
-   **Auto-Refresh System**: Dashboard automatically refreshes every 30 seconds without page reload
-   **Live Updates**: Real-time timestamp updates and seamless data refreshing
-   **Responsive Design**: Mobile-friendly dark-themed interface
-   **Activity Feeds**: Recent alerts and Telegram activity panels
-   **System Health Table**: At-a-glance status of all monitored systems
-   **Instant Chart Updates**: Chart data updates without animations for immediate feedback
-   **Memory Efficient**: Proper cleanup prevents memory leaks during auto-refresh

### � **User Management & Security**

-   **Complete User CRUD**: Full user management with advanced features
-   **Role Management System**: Comprehensive role and permission management interface
-   **Role-Based Access Control**: Admin, Manager, and Viewer roles with specific permissions
-   **BasePolicy Architecture**: Centralized authorization with admin bypass functionality
-   **Bulk Operations**: Activate, deactivate, and delete multiple users or roles
-   **CSV Export**: Export user and role data for reporting and backup
-   **Admin Protection**: Prevents deletion of the last admin user and admin role
-   **User Status Management**: Active/inactive user status with toggle controls
-   **Permission Matrix**: Fine-grained permission assignment per role

### �🔔 **Advanced Notifications**

-   **Telegram Integration**: Rich formatted messages with MarkdownV2 support
-   **Activity Logging**: All notifications logged to database for audit trails
-   **Recovery Notifications**: Automatic alerts when sites come back online
-   **Configurable Alerts**: Customizable alert messages with detailed information

### 🛠️ **Technical Features**

-   **Vue.js Frontend**: Modern reactive components with Inertia.js
-   **Auto-Refresh Architecture**: 30-second automatic data refresh using Inertia partial reloads
-   **Chart.js Integration**: Dynamic chart updates with disabled animations for instant feedback
-   **Key-Based Re-rendering**: Stable chart updates without recursion or memory issues
-   **Spatie Permissions**: Laravel permissions package for role management
-   **Real-time Charts**: Chart.js integration for data visualization
-   **Portal Dropdowns**: Advanced z-index handling for UI components
-   **CRUD Management**: Full management interfaces for monitored sites, users, and scheduled tasks
-   **Dynamic Scheduling**: Database-driven task scheduling system
-   **Status Logging**: Comprehensive logging of system status changes
-   **Admin Commands**: Command-line tools for user management and testing
-   **Timezone Management**: Configurable timezone support with automatic conversion
-   **Global Configuration**: Feature flags system for runtime configuration
-   **Helper Functions**: Global PHP helpers for configuration and feature management
-   **MarkdownV2 Support**: Rich Telegram message formatting with automatic escaping
-   **Uptime Calculation**: 30-day rolling uptime percentage tracking
-   **Extensible Architecture**: Easy to add more notification channels

## Tech Stack

### Backend

-   **Laravel 12** (PHP 8.2+)
-   **MySQL/SQLite** (configurable database)
-   **Laravel Mail** system for email notifications
-   **Telegram Bot API** integration
-   **IMAP Integration** for email monitoring
-   **Dynamic Task Scheduling** system

### Frontend

-   **Vue.js 3.5** with Composition API
-   **Inertia.js** for SPA-like experience
-   **Tailwind CSS** for styling
-   **Chart.js** for data visualization
-   **Vite 6.4** for asset bundling

### Development

-   **Laravel Breeze** for authentication scaffolding
-   **Spatie Permission** for role and permission management
-   **Hot Module Replacement** for development
-   **Component-based architecture**

## Getting Started

### Prerequisites

-   PHP 8.2+
-   Composer
-   Node.js 18+ & npm
-   MySQL or SQLite database

### Installation

1. **Clone the repository:**

    ```bash
    git clone <your-repo-url>
    cd monitoring-app
    ```

2. **Install PHP dependencies:**

    ```bash
    composer install
    ```

3. **Install Node dependencies:**

    ```bash
    npm install
    ```

4. **Copy and configure environment:**

    ```bash
    cp .env.example .env
    # Edit .env to set database, mail, Telegram, and timezone settings
    ```

5. **Generate application key:**

    ```bash
    php artisan key:generate
    ```

6. **Run database migrations:**

    ```bash
    php artisan migrate
    ```

7. **Build frontend assets:**

    ```bash
    npm run build
    # OR for development with hot reload:
    npm run dev
    ```

8. **Setup roles and permissions:**

    ```bash
    php artisan db:seed --class=RolePermissionSeeder
    ```

9. **Start the application:**

    ```bash
    php artisan serve
    ```

10. **Visit the dashboard:**
    - Navigate to `http://localhost:8000`
    - Login with admin credentials: `admin@watchtowerx.com` / `admin123`
    - Change the default password immediately

## Dashboard Features

### 📊 **Main Dashboard**

-   **Summary Cards**: Sites count, email processing stats, uptime averages, active alerts
-   **Interactive Charts**:
    -   Uptime percentage over 30 days (line chart)
    -   Error counts over 14 days (bar chart)
    -   Email processing hourly rates (line chart)
-   **Real-time Feeds**: Recent alerts and Telegram activity
-   **System Health Table**: Live status of all monitored systems with 24-hour uptime statistics
-   **Responsive Design**: Works on desktop, tablet, and mobile devices

### 🔍 **Management Views**

-   **Monitored Sites Management**: Full CRUD interface for managing monitored websites and services
-   **Scheduled Tasks Management**: Database-driven task scheduling with enable/disable controls
-   **Recent Alerts Page**: Detailed view of system alerts with severity indicators
-   **Telegram Activity Page**: Complete history of Telegram notifications
-   **Site Details**: Individual site monitoring history and alert logs

### 📋 **Administrative Features**

-   **Site Status Control**: Toggle active/inactive status for monitored sites
-   **Task Scheduling**: Create, edit, and manage scheduled tasks with cron expressions
-   **Bulk Operations**: Mass enable/disable sites and tasks
-   **Consistent Navigation**: Same header and user controls across all pages

### 🎨 **User Interface**

-   **Dark Theme**: Professional dark interface with blue accents
-   **Modern Components**: Vue.js components with smooth transitions
-   **Portal Dropdowns**: Advanced dropdown positioning to avoid z-index issues
-   **Loading States**: Smooth loading indicators and state management

## Configuration

### Default Admin Account

The system comes with a default admin account:

-   **Email**: `admin@watchtowerx.com`
-   **Password**: `admin123` (change immediately after first login)

### Admin Commands

Several commands are available for user and system management:

```bash
# Reset admin password
php artisan admin:reset-password --password=newpassword

# Show admin login details
php artisan admin:login-details

# Test user access permissions
php artisan admin:test-access {user_id}

# Show policy and role summary
php artisan admin:policy-summary

# Create/ensure admin user has all permissions
php artisan admin:ensure-permissions

# Configure application timezone
php artisan timezone:set [timezone]
```

### Feature Configuration

The application includes a global configuration system with feature flags:

```php
// Check if email notifications are enabled
if (is_feature_enabled('send_monitored_site_email')) {
    // Send email alert
}

// Check if Telegram notifications are enabled
if (is_feature_enabled('send_monitored_site_notifications')) {
    // Send Telegram alert
}

// Get configuration values
$value = app_config('key_name', 'default_value');

// Toggle boolean configuration
toggle_app_config('feature_flag');
```

**Available Feature Flags:**

-   `send_monitored_site_email` - Enable/disable email notifications for site monitoring
-   `send_monitored_site_notifications` - Enable/disable Telegram notifications for site monitoring

### Environment Variables

Add the following to your `.env` file:

```env
# Application
APP_NAME="WatchTowerX"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://localhost
APP_TIMEZONE=UTC

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=monitoring_app
DB_USERNAME=your_username
DB_PASSWORD=your_password

# Email Configuration
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-email
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="alerts@yourdomain.com"
MAIL_FROM_NAME="WatchTowerX Monitoring"

# Telegram Configuration
TELEGRAM_SUPPORT_BOT_TOKEN=your_bot_token_here
TELEGRAM_SUPPORT_CHAT_ID=your_chat_id_here
TELEGRAM_SANRAL_BOT_TOKEN=your_secondary_bot_token
TELEGRAM_SANRAL_CHAT_ID=your_secondary_chat_id
```

### Timezone Configuration

WatchTowerX supports configurable timezone settings to display all timestamps consistently in your preferred timezone:

#### Setting Your Timezone

**Method 1 - Interactive Command:**

```bash
php artisan timezone:set
```

**Method 2 - Direct Command:**

```bash
php artisan timezone:set America/New_York
```

**Method 3 - Environment Variable:**

```env
APP_TIMEZONE=Africa/Johannesburg
```

#### Common Timezone Examples

-   **South Africa**: `Africa/Johannesburg`
-   **US Eastern**: `America/New_York`
-   **US Central**: `America/Chicago`
-   **US Pacific**: `America/Los_Angeles`
-   **UK**: `Europe/London`
-   **UTC**: `UTC` (default)

#### Timezone Features

-   **Consistent Display**: All timestamps shown in your configured timezone
-   **Database Storage**: All data stored in UTC for consistency
-   **Telegram Alerts**: Messages include timezone information (e.g., "2024-10-19 14:30:15 America/New_York")
-   **Blade Directives**: Easy timezone-aware display in views
-   **Service Integration**: Automatic conversion in monitoring services

#### Usage in Code

```php
use App\Services\TimezoneService;

// Get current time in app timezone
$now = TimezoneService::now();

// Format for display
$formatted = TimezoneService::formatForDisplay($timestamp);

// Format for Telegram
$telegramTime = TimezoneService::formatForTelegram($timestamp);
```

#### Blade Templates

```blade
{{-- Display datetime in app timezone --}}
@datetime($model->created_at)

{{-- Display with custom format --}}
@datetimeFormat($model->created_at, 'M d, Y g:i A')

{{-- Show current timezone --}}
Current timezone: @appTimezone
```

For complete timezone documentation, see [`TIMEZONE_CONFIGURATION.md`](./TIMEZONE_CONFIGURATION.md).

### Telegram Bot Setup

1. **Create a Telegram Bot:**

    - Open Telegram and search for `@BotFather`
    - Send `/newbot` and follow the instructions
    - Save the API token provided by BotFather

2. **Get Your Chat ID:**

    - Start a chat with your new bot
    - Visit: `https://api.telegram.org/bot<YOUR_BOT_TOKEN>/getUpdates`
    - Find your chat ID in the JSON response

3. **Configure the Bot:**
    - Add the bot token and chat ID to your `.env` file
    - The bot will automatically send formatted alerts with site details

### Development Setup

For development with hot module replacement:

```bash
# Terminal 1: Start the Laravel server
php artisan serve

# Terminal 2: Start Vite dev server for hot reload
npm run dev
```

## Dashboard Navigation

### 🏠 **Main Dashboard** (`/dashboard`)

-   Overview of all monitoring data
-   Interactive charts and real-time feeds
-   System health table with 24-hour uptime statistics
-   Quick access to detailed views

### 🌐 **Monitored Sites** (`/monitored-sites`)

-   Full CRUD management of monitored websites
-   Site status toggling (active/inactive)
-   Individual site details and history
-   Bulk operations and filtering

### ⏰ **Scheduled Tasks** (`/scheduled-tasks`)

-   Database-driven task scheduling interface
-   Create, edit, and delete scheduled tasks
-   Enable/disable tasks with one click
-   Cron expression configuration

### � **User Management** (`/users`) - _Admin Only_

-   Complete user CRUD with role management
-   Bulk user operations (activate, deactivate, delete)
-   CSV export functionality
-   Advanced search and filtering
-   Role assignment (Admin, Manager, Viewer)
-   User status management with toggle controls

### 🛡️ **Role Management** (`/roles`) - _Admin Only_

-   Complete role CRUD with permission assignment
-   Role-based permission matrix management
-   Bulk role operations (delete multiple roles)
-   CSV export functionality for roles and permissions
-   Advanced search and filtering by role name
-   Admin role protection (cannot be deleted or renamed)
-   Permission grouping by resource type
-   Real-time user count per role display

### 📱 **Telegram Activity** (`/telegram-activity`)

-   Complete history of Telegram notifications sent by the system
-   **Advanced Search**: Real-time search through message content with debounced input
-   **Flexible Pagination**: Choose from 15, 25, 50, or 100 items per page
-   **Detailed View**: Click view button to see individual message details
-   **Message Statistics**: Character count, word count, and line count analysis
-   **Table Layout**: Clean table interface with message content, timestamps, and relative time
-   **Empty State Handling**: Context-aware messages for no data vs. search results
-   **Responsive Design**: Mobile-optimized with proper column handling
-   **State Preservation**: Search terms and pagination settings preserved in URL
-   **Consistent UI**: Matches design patterns of other management pages
-   Requires `view monitored systems` permission (available to all roles)

### �🚨 **Recent Alerts** (`/recent-alerts`)

-   Detailed alert history with severity levels
-   Color-coded indicators (Critical, Warning, Info)
-   Searchable and filterable alert list

### 👤 **User Profile** (`/profile`)

-   Account settings and preferences
-   Password and profile management
-   Notification preferences

## Dynamic Scheduled Task Management

The application features a database-driven task scheduling system that allows you to manage Artisan commands without code changes. Tasks are stored in the `scheduled_tasks` table and automatically loaded by the scheduler.

### 🎛️ **Web Interface Management**

Access the scheduled tasks management at `/scheduled-tasks`:

-   **Create Tasks**: Add new scheduled tasks with cron expressions
-   **Edit Tasks**: Modify existing task schedules and options
-   **Enable/Disable**: Toggle tasks on/off without deletion
-   **Delete Tasks**: Remove tasks permanently
-   **Quick Toggle**: One-click enable/disable from the task list

### 🔧 **Task Configuration**

**Table Structure:**

-   `task_name`: Human-friendly display name
-   `command`: Artisan command (e.g., `monitor:urls`)
-   `cron_expression`: Standard cron string (e.g., `*/5 * * * *`)
-   `is_enabled`: Boolean flag to enable/disable
-   `options`: JSON configuration for Laravel scheduling options

**Supported Options:**

```json
{
    "withoutOverlapping": true,
    "runInBackground": true,
    "appendOutputTo": "/path/to/logfile"
}
```

### 🚀 **Dynamic Loading**

The scheduler automatically reads enabled tasks from the database:

```php
// In routes/console.php
foreach (ScheduledTask::where('is_enabled', true)->get() as $task) {
    $schedule = Schedule::command($task->command);
    $schedule->cron($task->cron_expression);

    // Apply options dynamically
    if ($task->options['withoutOverlapping'] ?? false) {
        $schedule->withoutOverlapping();
    }
}
```

### 📊 **Pre-configured Tasks**

Common monitoring tasks are typically configured:

-   `monitor:urls` - Every 5 minutes
-   `monitor:sanral-email` - Every 10 minutes
-   Log cleanup and maintenance tasks
-   Uptime cache updates

---

## Usage

### 🖥️ **Dashboard Usage**

1. **Login to the Dashboard:**

    - Navigate to your application URL
    - Register a new account or login with existing credentials
    - Access the main dashboard at `/dashboard`

2. **Monitor System Health:**

    - View real-time uptime statistics and charts that auto-refresh every 30 seconds
    - Charts update instantly without animations for immediate feedback
    - Check 24-hour uptime percentages in the system health table
    - Monitor email processing performance
    - Review recent alerts and system status
    - Watch live data updates without manual page refreshing

3. **Manage Monitored Sites:**

    - Navigate to `/monitored-sites` to manage your monitored websites
    - Add new sites with name, URL, and notes
    - Toggle sites active/inactive as needed
    - View individual site details and monitoring history

4. **Configure Scheduled Tasks:**
    - Access `/scheduled-tasks` to manage automation
    - Create new scheduled tasks with cron expressions
    - Enable/disable tasks without deleting them
    - Monitor task execution and logs

### 🔧 **Adding Sites to Monitor**

**Via Web Interface (Recommended):**

1. Navigate to `/monitored-sites`
2. Click "Add New Site"
3. Fill in site details:
    - Name: Display name for the site
    - URL: Full URL to monitor
    - Host: Hosting provider (optional, e.g., Afrihost, TechnoDezi, Nymbis)
    - Environment Type: Production, Staging, or Development
    - Notes: Optional description
    - Active: Enable/disable monitoring
4. Submit the form

**Programmatically:**

```php
use App\Services\UrlMonitorService;

$monitor = new UrlMonitorService();
$site = $monitor->addSite('My Website', 'https://example.com', 'Website', 'Production site');
```

**Direct Database:**

```php
use App\Models\MonitoredSystem;

MonitoredSystem::create([
    'name' => 'My Website',
    'url' => 'https://example.com',
    'type' => 'Website',
    'host' => 'Afrihost',
    'env_type' => 'Production',
    'notes' => 'Production site',
    'is_active' => true,
    'status' => 'Up',
    'is_online' => true,
]);
```

### ⚡ **Running Monitoring**

The monitoring can be run manually or scheduled:

```bash
# Run monitoring for all active sites
php artisan monitor:urls

# Monitor specific email processing
php artisan monitor:sanral-email
```

**Monitoring Features:**

-   **Timeout Configuration**: 60-second timeout for HTTP requests
-   **Multiple Status Codes**: Accepts 200, 201, 202, 204, 301, 302, 304 as valid
-   **Error Classification**: Distinguishes between server errors (5xx), client errors (4xx), and connection issues
-   **Response Time Tracking**: Microsecond precision timing converted to milliseconds
-   **Consecutive Failure Tracking**: Monitors failure streaks for escalation
-   **Status Change Detection**: Only sends alerts when status changes (up/down)
-   **URL Normalization**: Automatically adds HTTPS and removes trailing slashes

### 📊 **Chart Data**

The dashboard generates sample chart data for demonstration. In production, connect to your actual data sources:

-   **Uptime Data**: Last 30 days of uptime percentages
-   **Error Data**: Last 14 days of error counts
-   **Email Data**: Last 24 hours of email processing rates

### 🔔 **Telegram Features**

-   **Down Alerts**: Immediate notifications when sites go offline
-   **Recovery Alerts**: Notifications when sites come back online
-   **Detailed Information**: Response times, status codes, failure counts
-   **Activity Logging**: All messages logged to `telegram_activity` table
-   **MarkdownV2 Formatting**: Rich formatted messages with links

## Running Tests

```bash
php artisan test
```

## Project Structure

### 🎨 **Frontend Architecture**

-   `resources/js/Pages/Dashboard.vue` - Main dashboard with auto-refresh charts and feeds
    -   30-second auto-refresh using Inertia partial reloads
    -   Key-based chart re-rendering for stable updates
    -   Enhanced uptime status calculation (Excellent, Very Good, Good, Fair)
    -   Improved error handling and memory management
-   `resources/js/Components/Dashboard/Chart.vue` - Chart.js wrapper with auto-update capability
    -   Disabled animations for instant data updates
    -   Computed data processing for stable chart updates
    -   Proxy-safe data handling to prevent recursion errors
    -   Automatic chart cleanup to prevent memory leaks
-   `resources/js/Pages/MonitoredSites/` - Monitored sites CRUD interface
    -   `Index.vue` - Sites listing with pagination
    -   `Create.vue` - Add new monitored site
    -   `Edit.vue` - Edit existing site
    -   `Show.vue` - Site details and history
-   `resources/js/Pages/ScheduledTasks/` - Task management interface
    -   `Index.vue` - Tasks listing with enable/disable
    -   `Create.vue` - Add new scheduled task
    -   `Edit.vue` - Edit task configuration
-   `resources/js/Pages/TelegramActivity/` - Telegram activity management interface
    -   `Index.vue` - Activity listing with search, pagination, and view actions
    -   `Show.vue` - Individual message details with statistics and metadata
-   `resources/js/Pages/RecentAlerts.vue` - Alert history with severity indicators
-   `resources/js/Pages/Users/` - User management interface
    -   `Index.vue` - User listing with bulk operations and CSV export
    -   `Create.vue` - User creation with role assignment
    -   `Edit.vue` - User editing with role management
    -   `Show.vue` - User details and activity history
-   `resources/js/Pages/RoleManagement/` - Role management interface
    -   `Index.vue` - Role listing with permission counts and bulk operations
    -   `Create.vue` - Role creation with permission assignment
    -   `Edit.vue` - Role editing with permission management
    -   `Show.vue` - Role details with permissions and assigned users
-   `resources/js/Layouts/AuthenticatedLayout.vue` - Main application layout with navigation
    -   Desktop navigation with permission-based visibility
    -   Mobile responsive navigation with hamburger menu
    -   Role-based menu item display
    -   User dropdown with profile and admin functions
-   `resources/js/Components/Dashboard/` - Reusable dashboard components
    -   `SummaryCards.vue` - Summary statistics cards
    -   `Chart.vue` - Chart.js wrapper component
    -   `AlertsFeed.vue` - Recent alerts feed
    -   `TelegramPanel.vue` - Telegram activity panel
    -   `SystemHealth.vue` - System status table with uptime stats

### 🔧 **Core Services**

-   `app/Services/UrlMonitorService.php` - Main monitoring logic and site status handling
-   `app/Services/TelegramService.php` - Telegram messaging and activity logging
-   `app/Services/UptimeCalculationService.php` - Uptime statistics and calculations
-   `app/Services/TimezoneService.php` - Timezone conversion and formatting utilities

### 📊 **Models & Database**

-   `app/Models/User.php` - Enhanced user model with role management helper methods
-   `app/Models/Role.php` - Custom role model extending Spatie's Role with admin protection
-   `app/Models/MonitoredSystem.php` - Eloquent model for monitored systems
-   `app/Models/MonitoredSystemStatusLog.php` - Detailed status change logging
-   `app/Models/ScheduledTask.php` - Database-driven scheduled tasks
-   `app/Models/TelegramActivity.php` - Telegram message logging model
-   `app/Models/Alert.php` - System alerts and notifications
-   `app/Models/UptimeLog.php` - Uptime statistics and history
-   `app/Models/EmailProcessing.php` - Email processing metrics
-   `app/Models/Error.php` - Error tracking and logging

### 🔐 **Authorization & Policies**

-   `app/Policies/BasePolicy.php` - Abstract base policy with admin bypass functionality
-   `app/Policies/RolePolicy.php` - Role management authorization with admin role protection
-   `app/Policies/UserPolicy.php` - User management authorization
-   `app/Policies/AlertPolicy.php` - Alert management authorization
-   `app/Policies/MonitoredSystemPolicy.php` - Monitored system authorization
-   `app/Policies/ScheduledTaskPolicy.php` - Scheduled task authorization
-   `app/Http/Middleware/EnsureAdminAccess.php` - Admin-only middleware

### 📧 **Mail & Notifications**

-   `app/Mail/SiteDownAlert.php` - Email alert class for site outages
-   `app/Mail/SiteUpAlert.php` - Email alert class for site recovery
-   `resources/views/emails/site-down-alert.blade.php` - Site down email template
-   `resources/views/emails/site-up-alert.blade.php` - Site recovery email template

### 🗄️ **Database Migrations**

-   `create_monitored_systems_table.php` - Monitored systems configuration
-   `create_monitored_system_status_logs_table.php` - Detailed status change logging
-   `create_scheduled_tasks_table.php` - Database-driven task scheduling
-   `create_telegram_activity_table.php` - Telegram activity logging
-   `create_alerts_table.php` - System alerts and notifications
-   `create_uptime_logs_table.php` - Uptime tracking data
-   `create_email_processings_table.php` - Email processing metrics

### 🗄️ **Database Seeders**

-   `database/seeders/RolePermissionSeeder.php` - Sets up roles and permissions
-   `database/seeders/AdminUserSeeder.php` - Creates default admin user

### 🎯 **Controllers**

-   `app/Http/Controllers/DashboardsController.php` - Dashboard data and views
-   `app/Http/Controllers/MonitoredSitesController.php` - CRUD operations for monitored sites
-   `app/Http/Controllers/ScheduledTasksController.php` - Task management interface
-   `app/Http/Controllers/RoleController.php` - Complete role CRUD with permission management
-   `app/Http/Controllers/UserManagementController.php` - Complete user CRUD with role management
-   `app/Http/Controllers/UserProfileController.php` - User profile management

### 🔧 **Middleware**

-   `app/Http/Middleware/SharePermissions.php` - Shares user permissions with Inertia frontend
    -   Provides role-based menu visibility (`viewTelegramActivities`, `manageUsers`, etc.)
    -   Gates integration for authorization checks
    -   Real-time permission sharing for reactive UI components

### 🔧 **Console Commands**

-   `app/Console/Commands/MonitorUrls.php` - URL monitoring command
-   `app/Console/Commands/MonitorSanralEmail.php` - Email monitoring command
-   `app/Console/Commands/EnsureAdminPermissions.php` - Admin permission setup
-   `app/Console/Commands/TestUserAccess.php` - User access testing
-   `app/Console/Commands/PolicySummary.php` - Policy and role documentation
-   `app/Console/Commands/LoginAsAdmin.php` - Admin login helper
-   `app/Console/Commands/ResetAdminPassword.php` - Admin password reset
-   `app/Console/Commands/SetTimezone.php` - Interactive timezone configuration

### 📝 **Form Requests**

-   `app/Http/Requests/StoreRoleRequest.php` - Role creation validation with permission assignment
-   `app/Http/Requests/UpdateRoleRequest.php` - Role update validation with admin role protection
-   `app/Http/Requests/StoreUserRequest.php` - User creation validation
-   `app/Http/Requests/UpdateUserRequest.php` - User update validation

## API Reference

### 🔔 **TelegramService Methods**

```php
// Send message with custom bot and chat
$telegramService->sendMessage($botToken, $chatId, $message, $parseMode);

// Send message using default configuration
$telegramService->sendDefaultMessage($message);

// Escape text for MarkdownV2
$escaped = $telegramService->escapeMarkdownV2($text);

// Get recent activity for dashboard
$activities = $telegramService->getRecentActivity(50);
```

### 🌐 **UrlMonitorService Methods**

```php
// Monitor all active sites
$results = $urlMonitor->monitorAllSites();

// Monitor specific site
$result = $urlMonitor->monitorSite($site);

// Add new site to monitor
$site = $urlMonitor->addSite($name, $url, $type, $notes);
```

### 📊 **Controller Methods**

**Dashboard Controller:**

```php
// Get dashboard data
$dashboardController = new DashboardsController();
$data = $dashboardController->index(); // Returns Inertia response

// Get recent alerts
$alerts = $dashboardController->recentalerts();

// Get Telegram activity with search and pagination
$activity = $dashboardController->telegramactivity($request);

// View individual Telegram activity
$details = $dashboardController->showtelegramactivity($telegramActivity);
```

**Monitored Sites Controller:**

```php
// CRUD operations for monitored sites
$sitesController = new MonitoredSitesController();

// List all sites with pagination
$sites = $sitesController->index();

// Create new site
$sitesController->store($request);

// Toggle site active status
$sitesController->toggleActive($site);
```

**User Management Controller:**

```php
// Complete user CRUD operations
$userController = new UserManagementController();

// List users with search and filtering
$users = $userController->index($request);

// Create/update users with role assignment
$userController->store($storeRequest);
$userController->update($updateRequest, $user);

// Bulk operations
$userController->bulkAction($request);

// CSV export
$userController->export($request);

// Role management
$userController->updateRoles($request, $user);
```

**Role Management Controller:**

```php
// Complete role CRUD operations
$roleController = new RoleController();

// List roles with search and filtering
$roles = $roleController->index($request);

// Create/update roles with permission assignment
$roleController->store($storeRequest);
$roleController->update($updateRequest, $role);

// Bulk operations
$roleController->bulkAction($request);

// CSV export
$roleController->export($request);

// Permission management
$roleController->updatePermissions($request, $role);

// Role statistics and search
$roleController->statistics();
$roleController->search($request);
```

**Scheduled Tasks Controller:**

```php
// Manage scheduled tasks
$tasksController = new ScheduledTasksController();

// List all tasks
$tasks = $tasksController->index();

// Create/update tasks
$tasksController->store($request);
$tasksController->update($request, $task);

// Toggle task enabled status
$tasksController->toggleEnabled($task);
```

## Development

### 🛠️ **Frontend Development**

```bash
# Start development server with hot reload
npm run dev

# Build for production
npm run build

# Type checking (if using TypeScript)
npm run type-check
```

### 🔧 **Component Development**

Create new dashboard components in `resources/js/Components/Dashboard/`:

```vue
<!-- Example: NewMetric.vue -->
<template>
    <div class="metric-card">
        <h3>{{ title }}</h3>
        <div class="metric-value">{{ value }}</div>
    </div>
</template>

<script setup>
defineProps({
    title: String,
    value: [String, Number],
});
</script>

<style scoped>
.metric-card {
    background: #0b1220;
    border-radius: 12px;
    padding: 20px;
}
</style>
```

### 🎨 **Styling Guidelines**

-   Use Tailwind CSS utility classes
-   Follow the dark theme color scheme:
    -   Background: `#071021` to `#071829` (gradient)
    -   Cards: `#0b1220`
    -   Text: `#e6eef6` (primary), `#9aa4b2` (muted)
    -   Accent: `#6ee7b7` (green), `#3b82f6` (blue)
-   Use consistent spacing: 12px, 16px, 20px
-   Border radius: 12px for cards, 8px for buttons

## Extending

### 🔌 **Adding New Notification Channels**

1. Create a new service class (e.g., `SlackService`, `DiscordService`)
2. Implement similar methods to `TelegramService`
3. Integrate into `UrlMonitorService` alert methods
4. Add configuration variables to `.env`

Example Slack integration:

```php
class SlackService
{
    public function sendMessage($webhook, $message)
    {
        // Slack API implementation
    }
}
```

### 🎨 **Adding New Dashboard Components**

1. Create Vue component in `resources/js/Components/Dashboard/`
2. Import and use in `Dashboard.vue`
3. Add props for data binding
4. Follow existing styling patterns

### 📊 **Custom Chart Types**

Extend the Chart component to support new chart types:

```vue
<!-- In Chart.vue -->
<script setup>
const chartTypes = {
    line: "line",
    bar: "bar",
    doughnut: "doughnut", // Add new type
    // ... other types
};
</script>
```

### 🔧 **Custom Alert Logic**

-   Modify `handleSiteOnline()` and `handleSiteOffline()` methods in `UrlMonitorService`
-   Customize message templates in the service classes
-   Add new fields to `MonitoredSystem` model if needed
-   Create new alert types in the `Alert` model

### 🌐 **Adding New Monitoring Types**

1. Extend `MonitoredSystem` model with new type
2. Add monitoring logic to `UrlMonitorService`
3. Create specific alert templates
4. Update dashboard to display new metrics

## User Management & Roles

### 🔐 **Role System**

The application uses Spatie Permission package with three main roles:

**👑 Admin Role:**

-   Full access to all resources and operations
-   User management (create, edit, delete users)
-   Role assignment and permission management
-   System configuration and settings
-   Cannot be deleted if it's the last admin user

**👔 Manager Role:**

-   View and manage alerts
-   View and create monitored systems
-   View scheduled tasks
-   Limited user access (cannot manage users)

**👁️ Viewer Role:**

-   Read-only access to dashboard
-   View alerts (no management)
-   View monitored systems (no management)
-   No access to user management or system settings

### 🛡️ **Authorization System**

The application uses a BasePolicy pattern:

```php
// BasePolicy with admin bypass
abstract class BasePolicy
{
    public function before(User $user, string $ability): bool|null
    {
        if ($user->hasRole('admin')) {
            return true; // Admin users bypass all checks
        }

        return null; // Fall through to individual policy methods
    }
}
```

All policies extend BasePolicy, ensuring admin users have unrestricted access while other roles follow permission-based authorization.

### 👥 **User Management Features**

-   **Bulk Operations**: Select multiple users for activate/deactivate/delete operations
-   **Advanced Search**: Filter by name, email, role, and status
-   **CSV Export**: Export user data with applied filters
-   **Role Management**: Assign/remove roles with dropdown interface
-   **Status Toggle**: Quick activate/deactivate user accounts
-   **Admin Protection**: System prevents deletion of the last admin user

## Troubleshooting

### 🐛 **Common Issues**

**Dropdown Z-Index Problems:**

-   The app uses portal-based dropdowns via Vue's `<Teleport>`
-   If dropdowns appear behind content, check for new stacking contexts

**Dashboard Auto-Refresh Issues:**

-   Auto-refresh runs every 30 seconds automatically
-   If data appears stale, check network connectivity
-   Charts should update without animations - if animations appear, rebuild frontend: `npm run build`
-   Memory usage should remain stable - auto-refresh includes cleanup mechanisms

**Chart Rendering Issues:**

-   Charts now use key-based re-rendering to prevent update conflicts
-   If charts don't update, check browser console for JavaScript errors
-   Charts should render instantly without animation effects
-   Clear browser cache if old chart behavior persists

**Auto-Refresh Not Working:**

-   Verify you're on the dashboard page (`/dashboard`)
-   Check browser console for network errors during refresh
-   Auto-refresh uses Inertia partial reloads - ensure Inertia.js is properly loaded
-   If refresh stops working, reload the page manually to restart the interval

**Chart Data Issues:**

-   Dashboard should handle missing data gracefully with fallback structures
-   If charts show "no data", verify monitoring is running: `php artisan monitor:urls`
-   Chart errors are logged to console with detailed information for debugging

**Hot Reload Not Working:**

-   Stop and restart `npm run dev`
-   Check that Vite dev server is running on correct port
-   Clear browser cache

**Authentication Issues:**

-   Run `php artisan migrate` to ensure user tables exist
-   Check `.env` for correct `APP_KEY`
-   Clear application cache: `php artisan cache:clear`
-   Ensure roles and permissions are seeded: `php artisan db:seed --class=RolePermissionSeeder`

**Dashboard Shows No Data:**

-   Verify you're logged in as admin user: `admin@watchtowerx.com`
-   Reset admin password if needed: `php artisan admin:reset-password`
-   Check if authorization is working: `php artisan admin:test-access 1`
-   Run monitoring to populate data: `php artisan monitor:urls`

**User Management Issues:**

-   Verify admin role exists: `php artisan admin:policy-summary`
-   Check user permissions: `php artisan admin:test-access {user_id}`
-   Ensure proper role assignment in user creation/editing

**Navigation Menu Missing:**

-   Clear permission cache: `php artisan permission:cache-reset`
-   Rebuild frontend assets: `npm run build`
-   Check user role assignment: ensure admin role is assigned
-   Verify SharePermissions middleware is sharing correct permissions
-   For Telegram Activities: requires `view monitored systems` permission

### 📝 **Logs and Debugging**

```bash
# Laravel logs
tail -f storage/logs/laravel.log

# Use Laravel Pail for real-time log monitoring
php artisan pail

# Check scheduled tasks
php artisan schedule:list

# Clear schedule cache after task changes
php artisan schedule:clear-cache

# User and permission debugging
php artisan admin:policy-summary
php artisan admin:test-access {user_id}

# Check for JavaScript errors in browser console
# Enable Vue.js devtools for component inspection

# Database queries (enable in .env)
DB_LOG_QUERIES=true
```

### 🔧 **Quick Setup for New Installations**

If you're setting up the application fresh and encountering issues:

```bash
# 1. Complete setup sequence
composer install
npm install
cp .env.example .env
php artisan key:generate

# 2. Database setup
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder

# 3. Admin account setup
php artisan admin:reset-password
php artisan admin:login-details

# 4. Build frontend
npm run build

# 5. Test the setup
php artisan admin:policy-summary
php artisan monitor:urls

# 6. Start the application
php artisan serve
```

### 🛠️ **Development Workflow**

```bash
# Start all development services
composer dev

# This runs concurrently:
# - php artisan serve (Laravel server)
# - php artisan queue:listen (Queue worker)
# - php artisan pail (Log monitoring)
# - npm run dev (Vite dev server)
```

## Contributing

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/new-feature`
3. Make your changes following the coding standards
4. Test your changes thoroughly
5. Commit your changes: `git commit -m 'Add new feature'`
6. Push to the branch: `git push origin feature/new-feature`
7. Submit a pull request

## License

MIT License - see LICENSE file for details.

---

## Recent Updates

### Version History

**Current Branch: `main`**

**Latest Updates (October 2025):**

-   ✅ **Enhanced Monitored Sites**: Added host provider and environment type fields for better site categorization
-   ✅ **Host Provider Tracking**: Optional host field to track which provider hosts each site (Afrihost, TechnoDezi, Nymbis, etc.)
-   ✅ **Environment Classification**: Environment type field with Production, Staging, and Development options
-   ✅ **Improved Site Management**: Enhanced site listing with environment badges and host information display
-   ✅ **Auto-Refresh Dashboard**: Dashboard now auto-refreshes every 30 seconds without page reload
-   ✅ **Chart Animation Control**: Disabled chart animations for instant data updates
-   ✅ **Real-Time Data Updates**: Chart data updates seamlessly with new monitoring data
-   ✅ **Key-Based Chart Re-rendering**: Implemented stable chart updates without recursion errors
-   ✅ **Enhanced Chart Error Handling**: Robust error handling prevents JavaScript crashes
-   ✅ **Proxy-Safe Data Processing**: Fixed Vue.js proxy issues with chart data structures
-   ✅ **Memory Leak Prevention**: Proper chart cleanup and interval management
-   ✅ **Improved Uptime Status**: More granular uptime status levels (Excellent, Very Good, Good, Fair)
-   ✅ **Enhanced Telegram Activity Management**: Complete overhaul with search, pagination, and detail views
-   ✅ **Telegram Activity Search**: Real-time search through message content with 300ms debounce
-   ✅ **Flexible Pagination**: Choose from 15, 25, 50, or 100 items per page with URL state preservation
-   ✅ **Individual Message Details**: Dedicated show page with message statistics and metadata
-   ✅ **Table-Based Interface**: Clean table layout matching other management pages design patterns
-   ✅ **View Button Integration**: Eye icon view buttons with tooltips for detailed message inspection
-   ✅ **Message Statistics**: Character count, word count, and line count analysis on detail pages
-   ✅ **Responsive Telegram Interface**: Mobile-optimized with proper column handling and no-wrap time display
-   ✅ **Advanced Monitoring System**: Intelligent HTTP status detection with 60-second timeouts
-   ✅ **Error Classification**: Detailed error handling for DNS, timeout, and connection issues
-   ✅ **Feature Flag System**: Global configuration with runtime feature toggles
-   ✅ **Configuration Helpers**: PHP helper functions for configuration management
-   ✅ **MarkdownV2 Telegram**: Rich formatted Telegram messages with proper escaping
-   ✅ **Uptime Calculation**: 30-day rolling uptime percentage tracking
-   ✅ **Status Change Alerts**: Smart alerting only when site status changes
-   ✅ **Response Time Precision**: Microsecond timing with millisecond display
-   ✅ **URL Normalization**: Automatic HTTPS and trailing slash handling
-   ✅ **Telegram Activities Navigation Fix**: Fixed missing navigation link and permission system
-   ✅ **SharePermissions Middleware Update**: Added viewTelegramActivities permission sharing
-   ✅ **Route Name Consistency**: Fixed telegram-activity route naming in navigation
-   ✅ **Mobile Navigation Enhancement**: Added Telegram Activities to responsive navigation menu
-   ✅ **Permission Cache Reset**: Implemented permission cache clearing for immediate updates
-   ✅ **Complete Role Management System**: Full CRUD with permission matrix and admin protection
-   ✅ **Role-Based Permission Assignment**: Granular permission management per role
-   ✅ **Admin Role Protection**: Prevents deletion and renaming of admin role
-   ✅ **Role Export Functionality**: CSV export for roles and permissions data
-   ✅ **Permission Grouping**: Organized permission assignment by resource type
-   ✅ **Bulk Role Operations**: Multiple role management with safeguards
-   ✅ **Timezone Configuration System**: Configurable timezone support with automatic conversion
-   ✅ **TimezoneService**: Centralized timezone handling and formatting utilities
-   ✅ **Interactive Timezone Setup**: `php artisan timezone:set` command with timezone selection
-   ✅ **Blade Directives**: @datetime, @datetimeFormat, @appTimezone for templates
-   ✅ **Timezone-Aware Alerts**: Telegram messages include configured timezone information
-   ✅ **Complete User Management System**: Full CRUD with role management and bulk operations
-   ✅ **Role-Based Access Control**: Admin, Manager, Viewer roles with proper authorization
-   ✅ **BasePolicy Architecture**: Centralized policy system with admin bypass functionality
-   ✅ **Admin Protection**: Prevents deletion of last admin user with safeguards
-   ✅ **CSV Export**: User data export functionality for reporting
-   ✅ **Advanced Search & Filtering**: Comprehensive user search with role filtering
-   ✅ **Admin Commands**: CLI tools for user management, testing, and documentation
-   ✅ **Policy Testing**: Automated commands to verify user access permissions
-   ✅ **Dashboard Authorization**: Fixed dashboard route to use proper controller method
-   ✅ **Scheduled Task CRUD**: Complete web interface for managing scheduled tasks
-   ✅ **24-Hour Uptime Tracking**: Enhanced dashboard with 24-hour uptime statistics
-   ✅ **Monitored Sites Management**: Full CRUD interface for site management
-   ✅ **Status Logging**: Detailed logging of system status changes
-   ✅ **Dynamic Task Scheduling**: Database-driven task scheduling system
-   ✅ **Laravel 12 Upgrade**: Updated to latest Laravel version
-   ✅ **Vue.js 3.5**: Updated frontend to latest Vue.js version
-   ✅ **Improved Dashboard Layout**: Enhanced styling and user experience
-   ✅ **Toggle Controls**: One-click enable/disable for sites and tasks

**Development Features:**

-   **Composer Dev Script**: Single command to start all development services
-   **Laravel Pail**: Real-time log monitoring
-   **Hot Module Replacement**: Instant frontend updates during development
-   **Concurrent Development**: Laravel, queue, logs, and Vite all running together

---

Built with ❤️ using Laravel 12, Vue.js 3, and modern web technologies.
