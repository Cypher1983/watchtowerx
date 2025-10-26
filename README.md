# WatchTowerX Monitoring Dashboard

<p align="center">
  <img src="public/images/logo.png" alt="WatchTowerX Logo" width="200">
</p>

**Advanced URL and Service Monitoring System with Modern Dashboard & Comprehensive User Management**

Built with Laravel 12 + Vue.js 3.5.22 + Inertia.js 2.2.8 + Spatie Permissions 6.21

---

## 📋 Quick Overview

WatchTowerX is a production-ready monitoring solution that combines intelligent website uptime tracking with a powerful role-based user management system. The application automatically monitors registered websites, tracks response times, logs status changes, and delivers real-time alerts through email and Telegram. Built on Laravel 12 with a modern Vue.js 3.5.22 frontend, it features an auto-refreshing dashboard, interactive charts, comprehensive user/role management, and a flexible feature flag system for runtime configuration.

## Overview

WatchTowerX is a comprehensive monitoring solution that tracks website uptime, email processing, and system health through a modern Vue.js dashboard. The application automatically monitors registered websites, logs their status with microsecond precision, and provides real-time alerts through multiple channels including email and Telegram notifications.

**Key capabilities include:**

-   **Intelligent Monitoring**: 60-second HTTP timeouts with support for multiple valid status codes (200-304 range)
-   **Smart Alerting**: Dual-channel notifications (Email + Telegram) with status change detection
-   **Interactive Dashboard**: Auto-refreshing every 30 seconds with Chart.js visualizations and real-time feeds
-   **Complete User Management**: Role-based access control (Admin/Manager/Viewer) with granular permissions
-   **Database-Driven Configuration**: Feature flags, scheduled tasks, and timezone settings manageable via web interface
-   **Production Ready**: Comprehensive error handling, logging, and monitoring with Laravel 12 architecture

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

-   **Vue.js 3.5.22 Frontend**: Modern reactive components with Composition API and Inertia.js 2.2.8
-   **Auto-Refresh Architecture**: 30-second automatic data refresh using Inertia partial reloads with state preservation
-   **Chart.js Integration**: Dynamic chart updates with disabled animations for instant feedback
-   **Key-Based Re-rendering**: Stable chart updates using reactive keys to prevent recursion errors
-   **Spatie Permissions 6.21**: Advanced role and permission management with caching
-   **Portal Dropdowns**: Teleport-based dropdowns preventing z-index conflicts
-   **Complete CRUD Interfaces**: Full management for monitored sites, users, roles, and scheduled tasks
-   **Database-Driven Scheduling**: Dynamic task scheduling with JSON options and enable/disable toggles
-   **Comprehensive Logging**: Status changes, active logs, uptime logs, and Telegram activity tracking
-   **CLI Admin Tools**: 10+ artisan commands for user management, testing, and system configuration
-   **Timezone Management**: Configurable timezone with automatic UTC conversion and Blade directives
-   **Feature Flags System**: Database-driven configuration with global PHP helpers (`is_feature_enabled()`, `app_config()`)
-   **MarkdownV2 Support**: Rich Telegram formatting with comprehensive `escapeMarkdownV2()` method
-   **Uptime Calculation**: 30-day rolling average with cache optimization via `UptimeCalculationService`
-   **Service Layer Architecture**: Dedicated services for monitoring, Telegram, timezone, configuration, and email processing
-   **Policy-Based Authorization**: BasePolicy pattern with automatic admin bypass
-   **IMAP Integration**: Email monitoring via Webklex IMAP package with custom handlers
-   **Extensible Architecture**: Easy to add notification channels and monitoring types

## Tech Stack

### Backend

-   **Laravel 12** (PHP 8.2+) with latest framework features
-   **MySQL/SQLite** (configurable database with Eloquent ORM)
-   **Laravel Mail** system for email notifications (SMTP/queue support)
-   **Telegram Bot API** direct HTTP integration with MarkdownV2
-   **Webklex IMAP** package for email monitoring
-   **Spatie Permission** package for roles and permissions
-   **Laravel Sanctum** for API token authentication
-   **Database-Driven Scheduling** with dynamic task loading

### Frontend

-   **Vue.js 3.5.22** with Composition API
-   **Inertia.js 2.2.8** for SPA-like experience
-   **Tailwind CSS** for styling
-   **Chart.js 4.5.1** for data visualization
-   **Vite 7.0.0** for asset bundling

### Development

-   **Laravel Breeze** for authentication scaffolding with Inertia stack
-   **Laravel Pail** for real-time log monitoring
-   **Concurrently** for running multiple dev services
-   **Hot Module Replacement** via Vite dev server
-   **Component-based architecture** with reusable Vue components
-   **Composer Dev Script** - single command for full dev environment

## Getting Started

### Prerequisites

-   **PHP 8.2+** with required extensions (OpenSSL, PDO, Mbstring, Tokenizer, XML, Ctype, JSON, BCMath)
-   **Composer** 2.0+
-   **Node.js 18+** & npm
-   **MySQL 8.0+** or **SQLite 3** database
-   **Web server** (Apache/Nginx) for production deployment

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

8. **Seed roles and permissions:**

    ```bash
    php artisan db:seed --class=RolePermissionSeeder
    php artisan db:seed --class=AdminUserSeeder
    ```

9. **Clear permission cache (if needed):**

    ```bash
    php artisan permission:cache-reset
    ```

10. **Start the application:**

    ```bash
    # Development - runs all services concurrently
    composer dev

    # OR manually start individual services:
    php artisan serve           # Laravel server
    npm run dev                # Vite dev server
    php artisan queue:listen   # Queue worker
    php artisan pail           # Log monitoring
    ```

11. **Visit the dashboard:**
    - Navigate to `http://localhost:8000`
    - Login with admin credentials: `admin@watchtowerx.com` / `admin123`
    - **⚠️ IMPORTANT**: Change the default password immediately using the profile settings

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

# Ensure admin user has all permissions
php artisan admin:ensure-permissions

# Configure application timezone
php artisan timezone:set [timezone]

# Run URL monitoring manually
php artisan monitor:urls

# Monitor email processing
php artisan monitor:sanral-email
php artisan monitor:ra-support-email

# Clear log files
php artisan clear:logs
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

**Recommended: Use Composer Dev Script (All-in-One)**

```bash
composer dev
```

This single command runs all development services concurrently with proper logging:

-   🔵 **Laravel Server** (`php artisan serve`) - Backend API on port 8000
-   🟣 **Queue Worker** (`php artisan queue:listen --tries=1`) - Background job processing
-   🔴 **Laravel Pail** (`php artisan pail --timeout=0`) - Real-time log monitoring
-   🟠 **Vite Dev Server** (`npm run dev`) - Frontend with hot module replacement

**Manual Setup (Individual Services)**

```bash
# Terminal 1: Start the Laravel server
php artisan serve

# Terminal 2: Start Vite dev server for hot reload
npm run dev

# Terminal 3: Start queue worker (optional, for background jobs)
php artisan queue:listen --tries=1

# Terminal 4: Monitor logs in real-time (optional)
php artisan pail
```

**Development Features:**

-   Hot Module Replacement (HMR) for instant frontend updates
-   Auto-refresh dashboard every 30 seconds
-   Real-time log monitoring with color-coded output
-   Queue worker for background monitoring tasks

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

-   `resources/js/Pages/Dashboard.vue` - Main dashboard with auto-refresh (30s), charts, and real-time feeds
    -   Auto-refresh using Inertia partial reloads with state preservation
    -   Key-based chart re-rendering for stable updates without recursion
    -   Enhanced uptime status calculation (Excellent ≥99.5%, Very Good ≥98%, Good ≥95%, Fair ≥90%)
    -   Computed data processing to prevent Vue proxy issues
    -   Automatic cleanup on unmount to prevent memory leaks
-   `resources/js/Components/Dashboard/Chart.vue` - Chart.js wrapper with dynamic updates
    -   Disabled animations for instant feedback on data changes
    -   Computed data processing for stable chart rendering
    -   Automatic chart instance cleanup
    -   Dark theme optimized configuration
-   `resources/js/Pages/MonitoredSites/` - Monitored sites CRUD interface
    -   `Index.vue` - Sites listing with pagination, search, and bulk actions
    -   `Create.vue` - Add new monitored site with host and environment fields
    -   `Edit.vue` - Edit existing site configuration
    -   `Show.vue` - Site details with monitoring history and statistics
-   `resources/js/Pages/ScheduledTasks/` - Task management interface
    -   `Index.vue` - Tasks listing with enable/disable toggles
    -   `Create.vue` - Add new scheduled task with cron expression
    -   `Edit.vue` - Edit task configuration and JSON options
-   `resources/js/Pages/TelegramActivity/` - Telegram activity management
    -   `Index.vue` - Activity listing with real-time search, flexible pagination (15/25/50/100), and view actions
    -   `Show.vue` - Individual message details with character/word/line count statistics
-   `resources/js/Pages/Users/` - User management interface (Admin only)
    -   `Index.vue` - User listing with bulk operations (activate/deactivate/delete) and CSV export
    -   `Create.vue` - User creation with role assignment
    -   `Edit.vue` - User editing with role management
    -   `Show.vue` - User details and activity history
-   `resources/js/Pages/RoleManagement/` - Role management interface (Admin only)
    -   `Index.vue` - Role listing with permission counts, bulk operations, and CSV export
    -   `Create.vue` - Role creation with permission matrix assignment
    -   `Edit.vue` - Role editing with permission management
    -   `Show.vue` - Role details with permissions list and assigned users
-   `resources/js/Pages/RecentAlerts.vue` - Alert history with severity indicators and filtering
-   `resources/js/Pages/Settings/Index.vue` - Application settings and feature flag toggles
-   `resources/js/Layouts/AuthenticatedLayout.vue` - Main application layout with responsive navigation
    -   Desktop navigation with permission-based visibility
    -   Mobile responsive navigation with animated hamburger menu
    -   Role-based menu item display using SharePermissions middleware
    -   User dropdown with profile, settings, and admin functions
-   `resources/js/Components/Dashboard/` - Reusable dashboard widgets
    -   `SummaryCards.vue` - Summary statistics cards with dynamic data
    -   `Chart.vue` - Reusable Chart.js component
    -   `AlertsFeed.vue` - Recent alerts feed with severity colors
    -   `TelegramPanel.vue` - Telegram activity panel with recent messages
    -   `SystemHealth.vue` - System status table with 24-hour uptime stats

### 🔧 **Core Services**

-   `app/Services/MonitoredSystemServices/UrlMonitorService.php` - Main monitoring logic with HTTP status validation and dual-channel alerting
-   `app/Services/TelegramService.php` - Telegram messaging with MarkdownV2 formatting and activity logging
-   `app/Services/MonitoredSystemServices/UptimeCalculationService.php` - 30-day uptime statistics and cache management
-   `app/Services/SystemServices/TimezoneService.php` - Timezone conversion, formatting utilities, and Blade directives
-   `app/Services/SystemServices/ConfigService.php` - Database-driven feature flags and configuration management
-   `app/Services/EmailProcessedService.php` - Email processing metrics and statistics tracking
-   `app/Services/EmailHandlers/` - Specialized email handlers for different ticket systems (Sasol, Consulteaze)

### 📊 **Models & Database**

-   `app/Models/User.php` - Enhanced user model with Spatie HasRoles trait and role management helpers
-   `app/Models/Role.php` - Custom role model extending Spatie's Role with `isAdmin()` and `canBeDeleted()` methods
-   `app/Models/MonitoredSystem.php` - Monitored sites with relationships, scopes, and computed uptime attributes
-   `app/Models/MonitoredSystemStatusLog.php` - Detailed status change history with timestamps and error messages
-   `app/Models/MonitoredSystemActiveLog.php` - Active/inactive state change tracking
-   `app/Models/ScheduledTask.php` - Database-driven scheduled tasks with JSON options
-   `app/Models/TelegramActivity.php` - Telegram message logging with searchable content
-   `app/Models/Alert.php` - System alerts and notifications with severity levels
-   `app/Models/UptimeLog.php` - Uptime statistics and historical data
-   `app/Models/EmailProcessing.php` - Email processing metrics and hourly statistics
-   `app/Models/Error.php` - Application error tracking and logging
-   `app/Models/Config.php` - Feature flags and configuration with JSON metadata

### 🔐 **Authorization & Policies**

-   `app/Policies/BasePolicy.php` - Abstract base policy with admin bypass in `before()` method
-   `app/Policies/UserPolicy.php` - User management authorization with self-edit permissions
-   `app/Policies/RolePolicy.php` - Role management authorization with admin role protection
-   `app/Policies/MonitoredSystemPolicy.php` - Monitored system authorization with view/manage permissions
-   `app/Policies/ScheduledTaskPolicy.php` - Scheduled task authorization
-   `app/Policies/AlertPolicy.php` - Alert management authorization
-   `app/Policies/ErrorPolicy.php` - Error tracking authorization

### 📧 **Mail & Notifications**

-   `app/Mail/SiteDownAlert.php` - Email alert class for site outages
-   `app/Mail/SiteUpAlert.php` - Email alert class for site recovery
-   `resources/views/emails/site-down-alert.blade.php` - Site down email template
-   `resources/views/emails/site-up-alert.blade.php` - Site recovery email template

### 🗄️ **Database Migrations**

-   `create_users_table.php` - Users with active status and Breeze authentication
-   `create_permission_tables.php` - Spatie Permission package tables (roles, permissions, pivots)
-   `create_monitored_systems_table.php` - Monitored sites with host, environment type, and status tracking
-   `create_monitored_system_status_logs_table.php` - Detailed status change history
-   `create_monitored_system_active_logs_table.php` - Active/inactive state change logging
-   `create_scheduled_tasks_table.php` - Database-driven task scheduling
-   `create_telegram_activity_table.php` - Telegram notification logging
-   `create_alerts_table.php` - System alerts and notifications
-   `create_uptime_logs_table.php` - Uptime tracking data
-   `create_email_processings_table.php` - Email processing metrics
-   `create_errors_table.php` - Application error logging
-   `create_configs_table.php` - Feature flags and configuration storage

### 🗄️ **Database Seeders**

-   `database/seeders/RolePermissionSeeder.php` - Sets up roles and permissions
-   `database/seeders/AdminUserSeeder.php` - Creates default admin user

### 🎯 **Controllers**

-   `app/Http/Controllers/DashboardsController.php` - Dashboard data aggregation, recent alerts, and Telegram activity
-   `app/Http/Controllers/MonitoredSitesController.php` - Complete CRUD for monitored sites with toggle actions
-   `app/Http/Controllers/ScheduledTasksController.php` - Task management interface with enable/disable controls
-   `app/Http/Controllers/RoleController.php` - Complete role CRUD with permission matrix management
-   `app/Http/Controllers/UserManagementController.php` - Complete user CRUD with role assignment and bulk operations
-   `app/Http/Controllers/UserProfileController.php` - User profile and password management
-   `app/Http/Controllers/SettingsController.php` - Application settings and feature flag toggles
-   `app/Http/Controllers/ErrorsController.php` - Error tracking and management
-   `app/Http/Controllers/ProfileController.php` - Laravel Breeze profile controller

### 🔧 **Middleware**

-   `app/Http/Middleware/SharePermissions.php` - Shares user permissions with Inertia frontend for reactive UI
    -   Provides role-based menu visibility (`viewMonitoredSites`, `viewTelegramActivities`, `manageUsers`, etc.)
    -   Integrates with Laravel gates for authorization checks
    -   Enables reactive permission-based UI components in Vue
    -   Automatically shares on every Inertia request

### 🔧 **Console Commands**

-   `app/Console/Commands/MonitorUrls.php` - Primary URL monitoring command for all active sites
-   `app/Console/Commands/MonitorSanralEmail.php` - Email monitoring command (SANRAL specific)
-   `app/Console/Commands/MonitorRASupportEmail.php` - RA support email monitoring command
-   `app/Console/Commands/EnsureAdminPermissions.php` - Admin permission setup and verification
-   `app/Console/Commands/TestAdminAccess.php` - User access and permission testing utility
-   `app/Console/Commands/PolicySummary.php` - Policy and role documentation generator
-   `app/Console/Commands/LoginAsAdmin.php` - Admin login credentials display helper
-   `app/Console/Commands/ResetAdminPassword.php` - Admin password reset utility
-   `app/Console/Commands/SetTimezone.php` - Interactive timezone configuration command
-   `app/Console/Commands/ClearLogFiles.php` - Log file cleanup and maintenance utility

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

## Documentation

The project includes comprehensive documentation for advanced configuration and implementation details:

-   **[Authorization Implementation](./docs/AUTHORIZATION_IMPLEMENTATION.md)** - Detailed guide to the role-based access control system and policy architecture
-   **[Global Config Implementation](./docs/GLOBAL_CONFIG_IMPLEMENTATION.md)** - Feature flag system and database-driven configuration
-   **[Timezone Configuration](./docs/TIMEZONE_CONFIGURATION.md)** - Complete timezone setup and usage guide
-   **[Adding New Settings](./docs/ADDING_NEW_SETTINGS.md)** - How to extend the configuration system
-   **[EmailProcessedService Usage](./docs/EmailProcessedServiceUsage.php)** - Email processing service documentation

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
php artisan db:seed --class=AdminUserSeeder

# 3. Admin account setup
php artisan admin:reset-password --password=YourSecurePassword123
php artisan admin:login-details

# 4. Build frontend
npm run build

# 5. Test the setup
php artisan admin:policy-summary
php artisan monitor:urls

# 6. Start the application
composer dev
```

**Permission Issues:**

```bash
# If permission caching causes issues
php artisan permission:cache-reset
php artisan optimize:clear

# Ensure admin has all permissions
php artisan admin:ensure-permissions

# Test specific user access
php artisan admin:test-access 1
```

### 🛠️ **Development Workflow**

```bash
# Start all development services
composer dev

# This runs concurrently:
# - php artisan serve (Laravel server on port 8000)
# - php artisan queue:listen --tries=1 (Queue worker)
# - php artisan pail --timeout=0 (Real-time logs)
# - npm run dev (Vite dev server with HMR)
```

**Individual Commands (if needed):**

```bash
# Build production assets
npm run build

# Watch for file changes (development)
npm run watch

# Run tests
php artisan test
composer test

# Code formatting
php artisan pint

# Clear all caches
php artisan optimize:clear
php artisan permission:cache-reset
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

**Latest Updates (October 26, 2025):**

#### 🎨 **Frontend Enhancements**

-   ✅ **Auto-Refresh Dashboard**: Dashboard auto-refreshes every 30 seconds without page reload using Inertia partial reloads
-   ✅ **Chart Animation Control**: Disabled chart animations for instant data updates and improved performance
-   ✅ **Key-Based Chart Re-rendering**: Stable chart updates without recursion errors using Vue reactive keys
-   ✅ **Proxy-Safe Data Processing**: Fixed Vue.js proxy issues with computed properties for chart data
-   ✅ **Memory Leak Prevention**: Proper chart cleanup and interval management in component lifecycle
-   ✅ **Enhanced Uptime Status**: Granular uptime status levels (Excellent ≥99.5%, Very Good ≥98%, Good ≥95%, Fair ≥90%)

#### 🔐 **User Management & Authorization**

-   ✅ **Complete User Management**: Full CRUD with role assignment, bulk operations, and CSV export
-   ✅ **Role Management System**: Complete CRUD with permission matrix and admin role protection
-   ✅ **BasePolicy Architecture**: Centralized policy system with admin bypass in `before()` method
-   ✅ **Admin Protection**: Database constraints prevent deletion of last admin user and admin role
-   ✅ **SharePermissions Middleware**: Shares user permissions with Inertia for reactive permission-based UI
-   ✅ **Permission Caching**: Spatie's built-in cache with `permission:cache-reset` command

#### 📱 **Telegram Integration**

-   ✅ **Enhanced Telegram Activity Management**: Search, pagination (15/25/50/100 per page), and detail views
-   ✅ **Real-time Search**: Debounced search through message content with URL state preservation
-   ✅ **Individual Message Details**: Statistics (character/word/line count) and metadata display
-   ✅ **MarkdownV2 Formatting**: Rich formatted messages with comprehensive `escapeMarkdownV2()` method
-   ✅ **Activity Logging**: All messages automatically logged to `telegram_activity` table

#### 🌐 **Monitoring Capabilities**

-   ✅ **Enhanced Monitored Sites**: Host provider and environment type fields (Production/Staging/Development)
-   ✅ **Advanced Monitoring**: 60-second timeouts with intelligent HTTP status detection (200-304 range)
-   ✅ **Error Classification**: Distinguishes 4xx, 5xx, DNS, timeout, and connection errors
-   ✅ **Response Time Tracking**: Microsecond precision stored as milliseconds
-   ✅ **Status Change Alerts**: Smart alerting only when site status changes (up ↔ down)
-   ✅ **30-Day Uptime Calculation**: Rolling uptime percentage with cache optimization

#### ⚙️ **System Configuration**

-   ✅ **Feature Flag System**: Database-driven feature toggles with global PHP helpers (`is_feature_enabled()`, `toggle_app_config()`)
-   ✅ **Timezone Configuration**: Configurable timezone with `php artisan timezone:set` command and Blade directives
-   ✅ **TimezoneService**: Centralized timezone handling with automatic UTC conversion
-   ✅ **Dynamic Task Scheduling**: Database-driven scheduled tasks with web interface management
-   ✅ **Scheduled Task CRUD**: Enable/disable toggles, cron expressions, and JSON options support

#### 🛠️ **Development Tools**

-   ✅ **Admin Commands**: `admin:reset-password`, `admin:test-access`, `admin:policy-summary`, `admin:ensure-permissions`
-   ✅ **Composer Dev Script**: Single command starts Laravel server, queue worker, Pail logs, and Vite dev server
-   ✅ **Laravel Pail**: Real-time log monitoring with `php artisan pail --timeout=0`
-   ✅ **Hot Module Replacement**: Vite 7.0.0 with instant frontend updates

#### 🗄️ **Data Management**

-   ✅ **24-Hour Uptime Tracking**: Enhanced dashboard with hourly uptime statistics
-   ✅ **Status Logging**: Comprehensive logging via `MonitoredSystemStatusLog` and `MonitoredSystemActiveLog`
-   ✅ **CSV Export**: User and role data export with applied filters
-   ✅ **Bulk Operations**: Multi-select for users (activate/deactivate/delete) and roles

#### 📦 **Technology Stack Updates**

-   ✅ **Laravel 12**: Updated to latest Laravel version with PHP 8.2+ support
-   ✅ **Vue.js 3.5.22**: Latest Vue.js with Composition API and improved reactivity
-   ✅ **Inertia.js 2.2.8**: SPA-like experience with partial reloads and state preservation
-   ✅ **Chart.js 4.5.1**: Dynamic imports for performance optimization
-   ✅ **Vite 7.0.0**: Modern build tool with HMR and optimized production builds
-   ✅ **Spatie Permission 6.21**: Enhanced role and permission management

---

Built with ❤️ using Laravel 12, Vue.js 3, and modern web technologies.
