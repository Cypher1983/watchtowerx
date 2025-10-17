# WatchTowerX Monitoring Dashboard

<p align="center">
  <img src="public/images/logo.png" alt="WatchTowerX Logo" width="200">
</p>

**Advanced URL and Service Monitoring System with Modern Dashboard**

Built with Laravel + Vue.js + Inertia.js

## Overview

WatchTowerX is a comprehensive monitoring solution that tracks website uptime, email processing, and system health with a modern Vue.js dashboard. The application automatically monitors registered websites, logs their status, and provides real-time alerts through multiple channels including email and Telegram notifications. Features include interactive charts, real-time updates, and a responsive dark-themed interface.

## Features

### 🎯 **Core Monitoring**
- **Multi-Site Monitoring**: Monitor multiple websites/services for uptime and response time
- **Dual Alert System**: Email and Telegram notifications for site status changes
- **Status Tracking**: Tracks consecutive failures, downtime history, and recovery
- **Email Processing Monitoring**: Track email queue processing and performance

### 📊 **Modern Dashboard**
- **Interactive Charts**: Real-time uptime, error counts, and email processing metrics
- **Live Updates**: Real-time timestamp updates and data refreshing
- **Responsive Design**: Mobile-friendly dark-themed interface
- **Activity Feeds**: Recent alerts and Telegram activity panels
- **System Health Table**: At-a-glance status of all monitored systems

### 🔔 **Advanced Notifications**
- **Telegram Integration**: Rich formatted messages with MarkdownV2 support
- **Activity Logging**: All notifications logged to database for audit trails
- **Recovery Notifications**: Automatic alerts when sites come back online
- **Configurable Alerts**: Customizable alert messages with detailed information

### 🛠 **Technical Features**
- **Vue.js Frontend**: Modern reactive components with Inertia.js
- **Authentication**: Laravel Breeze with user management
- **Real-time Charts**: Chart.js integration for data visualization
- **Portal Dropdowns**: Advanced z-index handling for UI components
- **Extensible Architecture**: Easy to add more notification channels

## Tech Stack

### Backend
- **Laravel 11** (PHP 8.2+)
- **MySQL/SQLite** (configurable database)
- **Laravel Mail** system for email notifications
- **Telegram Bot API** integration

### Frontend
- **Vue.js 3** with Composition API
- **Inertia.js** for SPA-like experience
- **Tailwind CSS** for styling
- **Chart.js** for data visualization
- **Vite** for asset bundling

### Development
- **Laravel Breeze** for authentication scaffolding
- **Hot Module Replacement** for development
- **Component-based architecture**

## Getting Started

### Prerequisites

- PHP 8.2+
- Composer
- Node.js 18+ & npm
- MySQL or SQLite database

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
   # Edit .env to set database, mail, and Telegram settings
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

8. **Start the application:**
   ```bash
   php artisan serve
   ```

9. **Visit the dashboard:**
   - Navigate to `http://localhost:8000`
   - Register a new account or login

## Dashboard Features

### 📊 **Main Dashboard**
- **Summary Cards**: Sites count, email processing stats, uptime averages, active alerts
- **Interactive Charts**: 
  - Uptime percentage over 30 days (line chart)
  - Error counts over 14 days (bar chart)
  - Email processing hourly rates (line chart)
- **Real-time Feeds**: Recent alerts and Telegram activity
- **System Health Table**: Live status of all monitored systems
- **Responsive Design**: Works on desktop, tablet, and mobile devices

### 🔍 **Detailed Views**
- **Recent Alerts Page**: Detailed view of system alerts with severity indicators
- **Telegram Activity Page**: Complete history of Telegram notifications
- **Consistent Navigation**: Same header and user controls across all pages

### 🎨 **User Interface**
- **Dark Theme**: Professional dark interface with blue accents
- **Modern Components**: Vue.js components with smooth transitions
- **Portal Dropdowns**: Advanced dropdown positioning to avoid z-index issues
- **Loading States**: Smooth loading indicators and state management

## Configuration

### Environment Variables

Add the following to your `.env` file:

```env
# Application
APP_NAME="WatchTowerX"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://localhost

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
- Overview of all monitoring data
- Interactive charts and real-time feeds
- Quick access to detailed views

### 🚨 **Recent Alerts** (`/recent-alerts`)  
- Detailed alert history with severity levels
- Color-coded indicators (Critical, Warning, Info)
- Searchable and filterable alert list

### 📱 **Telegram Activity** (`/telegram-activity`)
- Complete history of Telegram notifications
- Message timestamps and content
- Activity patterns and frequency analysis

### 👤 **User Profile** (`/profile`)
- Account settings and preferences
- Password and profile management
- Notification preferences


## Scheduled Task Configuration

You can manage scheduled tasks (Artisan commands) from the database and frontend. The system uses the `scheduled_tasks` table to store task name, command, cron expression, and options (like without overlapping, run in background, append output to log, etc). This allows you to edit schedules without code changes.

### Seeder Example

To seed default scheduled tasks, use:

```php
php artisan db:seed --class=ScheduledTaskSeeder
```

This will populate the `scheduled_tasks` table with common monitoring and log cleanup tasks. You can edit or add tasks via the database or a frontend UI.

### Dynamic Scheduling

The application reads enabled tasks from the `scheduled_tasks` table and schedules them at runtime. You can change the schedule, enable/disable tasks, or add new ones without modifying code.

**Table columns:**
- `task_name`: Human-friendly name
- `command`: Artisan command (e.g. `monitor:urls`)
- `cron_expression`: Standard cron string (e.g. `*/5 * * * *`)
- `is_enabled`: true/false
- `options`: JSON for extra options (e.g. withoutOverlapping, runInBackground, appendOutputTo)

---

## Usage

### 🖥️ **Dashboard Usage**

1. **Login to the Dashboard:**
   - Navigate to your application URL
   - Register a new account or login with existing credentials
   - Access the main dashboard at `/dashboard`

2. **Monitor System Health:**
   - View real-time uptime statistics and charts
   - Check recent alerts and system status
   - Monitor email processing performance

3. **Navigate Between Views:**
   - Click "View Recent Alerts" to see detailed alert history
   - Click "View Telegram Activity" to review notification history
   - Use the back buttons to return to the main dashboard

### 🔧 **Adding Sites to Monitor**

Add sites directly to the database or use the `UrlMonitorService`:

```php
use App\Services\UrlMonitorService;

$monitor = new UrlMonitorService();
$site = $monitor->addSite('My Website', 'https://example.com', 'Website', 'Production site');
```

### ⚡ **Running Monitoring**

The monitoring can be run manually or scheduled:

```bash
# Run monitoring for all active sites
php artisan monitor:urls

# Monitor specific email processing
php artisan monitor:sanral-email
```

### 📊 **Chart Data**

The dashboard generates sample chart data for demonstration. In production, connect to your actual data sources:

- **Uptime Data**: Last 30 days of uptime percentages
- **Error Data**: Last 14 days of error counts  
- **Email Data**: Last 24 hours of email processing rates

### 🔔 **Telegram Features**

- **Down Alerts**: Immediate notifications when sites go offline
- **Recovery Alerts**: Notifications when sites come back online  
- **Detailed Information**: Response times, status codes, failure counts
- **Activity Logging**: All messages logged to `telegram_activity` table
- **MarkdownV2 Formatting**: Rich formatted messages with links

## Running Tests

```bash
php artisan test
```

## Project Structure

### 🎨 **Frontend Architecture**
- `resources/js/Pages/Dashboard.vue` - Main dashboard with charts and feeds
- `resources/js/Pages/TelegramActivity.vue` - Telegram activity history page
- `resources/js/Pages/RecentAlerts.vue` - Alert history with severity indicators
- `resources/js/Layouts/AuthenticatedLayout.vue` - Main application layout
- `resources/js/Components/Dashboard/` - Reusable dashboard components
  - `SummaryCards.vue` - Summary statistics cards
  - `Chart.vue` - Chart.js wrapper component
  - `AlertsFeed.vue` - Recent alerts feed
  - `TelegramPanel.vue` - Telegram activity panel
  - `SystemHealth.vue` - System status table

### 🔧 **Core Services**
- `app/Services/UrlMonitorService.php` - Main monitoring logic and site status handling
- `app/Services/TelegramService.php` - Telegram messaging and activity logging

### 📊 **Models & Database**
- `app/Models/MonitoredSystem.php` - Eloquent model for monitored systems
- `app/Models/TelegramActivity.php` - Telegram message logging model
- `app/Models/Alert.php` - System alerts and notifications
- `app/Models/UptimeLog.php` - Uptime statistics and history
- `app/Models/EmailProcessing.php` - Email processing metrics
- `app/Models/Error.php` - Error tracking and logging

### 📧 **Mail & Notifications**
- `app/Mail/SiteDownAlert.php` - Email alert class for site outages
- `app/Mail/SiteUpAlert.php` - Email alert class for site recovery
- `resources/views/emails/site-down-alert.blade.php` - Site down email template
- `resources/views/emails/site-up-alert.blade.php` - Site recovery email template

### 🗄️ **Database Migrations**
- `create_monitored_systems_table.php` - Monitored systems configuration
- `create_telegram_activity_table.php` - Telegram activity logging
- `create_alerts_table.php` - System alerts and notifications
- `create_uptime_logs_table.php` - Uptime tracking data
- `create_email_processings_table.php` - Email processing metrics

### ⚡ **Commands & Jobs**
- `app/Console/Commands/MonitorUrls.php` - Artisan command for URL monitoring
- `app/Console/Commands/MonitorSanralEmail.php` - Email monitoring command

### 🎯 **Controllers**
- `app/Http/Controllers/DashboardsController.php` - Dashboard data and views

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

### 📊 **Dashboard Controller**

```php
// Get dashboard data
$dashboardController = new DashboardsController();
$data = $dashboardController->index(); // Returns Inertia response

// Get recent alerts
$alerts = $dashboardController->recentalerts();

// Get Telegram activity
$activity = $dashboardController->telegramactivity();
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
    value: [String, Number]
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

- Use Tailwind CSS utility classes
- Follow the dark theme color scheme:
  - Background: `#071021` to `#071829` (gradient)
  - Cards: `#0b1220`
  - Text: `#e6eef6` (primary), `#9aa4b2` (muted)
  - Accent: `#6ee7b7` (green), `#3b82f6` (blue)
- Use consistent spacing: 12px, 16px, 20px
- Border radius: 12px for cards, 8px for buttons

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
    line: 'line',
    bar: 'bar',
    doughnut: 'doughnut', // Add new type
    // ... other types
};
</script>
```

### 🔧 **Custom Alert Logic**

- Modify `handleSiteOnline()` and `handleSiteOffline()` methods in `UrlMonitorService`
- Customize message templates in the service classes
- Add new fields to `MonitoredSystem` model if needed
- Create new alert types in the `Alert` model

### 🌐 **Adding New Monitoring Types**

1. Extend `MonitoredSystem` model with new type
2. Add monitoring logic to `UrlMonitorService`
3. Create specific alert templates
4. Update dashboard to display new metrics

## Troubleshooting

### 🐛 **Common Issues**

**Dropdown Z-Index Problems:**
- The app uses portal-based dropdowns via Vue's `<Teleport>`
- If dropdowns appear behind content, check for new stacking contexts

**Chart Not Rendering:**
- Ensure Chart.js is properly imported
- Check console for JavaScript errors
- Verify chart data format matches Chart.js requirements

**Hot Reload Not Working:**
- Stop and restart `npm run dev`
- Check that Vite dev server is running on correct port
- Clear browser cache

**Authentication Issues:**
- Run `php artisan migrate` to ensure user tables exist
- Check `.env` for correct `APP_KEY`
- Clear application cache: `php artisan cache:clear`

### 📝 **Logs and Debugging**

```bash
# Laravel logs
tail -f storage/logs/laravel.log

# Check for JavaScript errors in browser console
# Enable Vue.js devtools for component inspection

# Database queries (enable in .env)
DB_LOG_QUERIES=true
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

Built with ❤️ using Laravel, Vue.js, and modern web technologies.
