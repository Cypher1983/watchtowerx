<p align="center">
  <img src="public/images/logo.png" alt="WatchTowerX Logo" width="200">
</p>

**Advanced URL and Service Monitoring System**

Built with Laravel

## Overview

This application monitors the uptime and response time of registered websites or services. It automatically checks each site, logs their status, and sends both email and Telegram alerts when sites go down or come back online. The system includes comprehensive logging and is designed to be easily extensible.

## Features

- **Multi-Site Monitoring**: Monitor multiple websites/services for uptime and response time
- **Dual Alert System**: Email and Telegram notifications for site status changes
- **Status Tracking**: Tracks consecutive failures, downtime history, and recovery
- **Activity Logging**: All Telegram messages are logged to database for audit trails
- **Configurable Alerts**: Customizable alert messages with detailed site information
- **Recovery Notifications**: Automatic alerts when sites come back online
- **Extensible Architecture**: Easy to add more notification channels (Slack, Discord, etc.)

## Tech Stack

- Laravel (PHP 8.2+)
- MySQL or SQLite (configurable)
- Tailwind CSS & Vite for frontend assets
- Laravel Mail system for email notifications
- Telegram Bot API integration
- Activity logging with database persistence

## Getting Started

### Prerequisites

- PHP 8.2+
- Composer
- Node.js & npm (for frontend assets)

### Installation

1. **Clone the repository:**
	```bash
	git clone <your-repo-url>
	cd watchtowerx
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
	# Edit .env to set mail, database, and Telegram settings
	```
5. **Generate app key:**
	```bash
	php artisan key:generate
	```
6. **Run migrations:**
	```bash
	php artisan migrate
	```
7. **(Optional) Build frontend assets:**
	```bash
	npm run build
	```
8. **Start the application:**
	```bash
	php artisan serve
	```

## Configuration

### Environment Variables

Add the following to your `.env` file:

```env
# Email Configuration
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-email
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls

# Telegram Configuration
TELEGRAM_SUPPORT_BOT_TOKEN=your_bot_token_here
TELEGRAM_SUPPORT_CHAT_ID=your_chat_id_here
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

### Adding Sites to Monitor

Add sites directly to the database or use the `UrlMonitorService`:

```php
use App\Services\UrlMonitorService;

$monitor = new UrlMonitorService();
$site = $monitor->addSite('My Website', 'https://example.com', 'Website', 'Production site');
```

### Running Monitoring

The monitoring can be run manually or scheduled:

```bash
# Run monitoring for all active sites
php artisan monitor:urls
```

### Telegram Features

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

### Core Services
- `app/Services/UrlMonitorService.php` - Main monitoring logic and site status handling
- `app/Services/TelegramService.php` - Telegram messaging and activity logging

### Models
- `app/Models/MonitoredSystem.php` - Eloquent model for monitored systems
- `app/Models/TelegramActivity.php` - Telegram message logging model

### Mail & Notifications
- `app/Mail/SiteDownAlert.php` - Email alert class for site outages
- `app/Mail/SiteUpAlert.php` - Email alert class for site recovery
- `resources/views/emails/site-down-alert.blade.php` - Site down email template
- `resources/views/emails/site-up-alert.blade.php` - Site recovery email template

### Database
- `database/migrations/2025_09_23_073359_create_monitored_systems_table.php` - Monitored systems table
- `database/migrations/2025_10_14_230010_create_telegram_activity_table.php` - Telegram activity logging table

### Commands
- `app/Console/Commands/MonitorUrls.php` - Artisan command for running monitoring

## API Reference

### TelegramService Methods

```php
// Send message with custom bot and chat
$telegramService->sendMessage($botToken, $chatId, $message, $parseMode);

// Send message using default configuration  
$telegramService->sendDefaultMessage($message);

// Escape text for MarkdownV2
$escaped = $telegramService->escapeMarkdownV2($text);

// Get recent activity
$activities = $telegramService->getRecentActivity(50);
```

### UrlMonitorService Methods

```php
// Monitor all active sites
$results = $urlMonitor->monitorAllSites();

// Monitor specific site
$result = $urlMonitor->monitorSite($site);

// Add new site to monitor
$site = $urlMonitor->addSite($name, $url, $type, $notes);
```

## Extending

### Adding New Notification Channels

1. Create a new service class (e.g., `SlackService`, `DiscordService`)
2. Implement similar methods to `TelegramService`
3. Integrate into `UrlMonitorService` alert methods
4. Add configuration variables to `.env`

### Custom Alert Logic

- Modify `handleSiteOnline()` and `handleSiteOffline()` methods in `UrlMonitorService`
- Customize message templates in the service classes
- Add new fields to `MonitoredSystem` model if needed

## License

MIT
