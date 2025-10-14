
````markdown

<div align="center">
  <img src="public/images/logo.png" alt="WatchTowerX Logo" width="200">
  
  # WatchTowerX

  **Advanced URL and Service Monitoring System**
  
  Built with Laravel 12
</div>

## Overview

This application monitors the uptime and response time of registered websites or services. It automatically checks each site, logs their status, and sends email alerts if a site goes down. The system is extensible and can be integrated with other notification channels (e.g., Telegram).

## Features

- Monitor multiple websites/services for uptime and response time
- Email alerts when a site goes down (customizable)
- Tracks consecutive failures and downtime history
- Dashboard-ready (API or UI can be added)
- Easily extensible for more notification channels (Telegram, Slack, etc.)

## Tech Stack

- Laravel 12 (PHP 8.2+)
- MySQL or SQLite (default: SQLite for testing)
- Tailwind CSS & Vite for frontend assets
- Email via Laravel's mail system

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
	# Edit .env to set mail and database settings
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

## Usage
-
## Telegram Bot Integration

To receive alerts via Telegram, follow these steps:

1. **Create a Telegram Bot:**
	- Open Telegram and search for `@BotFather`.
	- Send `/newbot` and follow the instructions to create a new bot.
	- Save the API token provided by BotFather.

2. **Get Your Chat ID:**
	- Start a chat with your new bot (send any message).
	- Visit: `https://api.telegram.org/bot<YOUR_BOT_TOKEN>/getUpdates`
	- Look for your message in the JSON response and find the `chat` object. The `id` field is your chat ID.

3. **Configure Environment:**
	- In your `.env` file, add:
	  ```env
	  TELEGRAM_BOT_TOKEN=your_bot_token_here
	  TELEGRAM_CHAT_ID=your_chat_id_here
	  ```
	- Make sure your bot is not set to "privacy mode" if you want it to receive messages from groups.

4. **Test Telegram Integration:**
	- Visit `/telegram-test` route in your app (if enabled) to send a test message.

5. **Enable Telegram Alerts:**
	- Extend the notification logic in `UrlMonitorService` to send Telegram messages using the configured token and chat ID.

For more details, see the [Telegram Bot API documentation](https://core.telegram.org/bots/api).

- Add sites to monitor via the database or by extending the app with a UI/API.
- The monitoring logic is in `app/Services/UrlMonitorService.php`.
- Alerts are sent to the email configured in the service or `.env`.
- Customize the alert email in `resources/views/emails/site-down-alert.blade.php`.

## Running Tests

```bash
php artisan test
```

## Project Structure

- `app/Services/UrlMonitorService.php` - Main monitoring logic
- `app/Models/MonitoredSystem.php` - Eloquent model for monitored systems
- `app/Mail/SiteDownAlert.php` - Email alert class
- `resources/views/emails/site-down-alert.blade.php` - Email template
- `database/migrations/2025_09_23_073359_create_monitored_systems_table.php` - Table structure

## Extending

- Add more notification channels (Telegram, Slack, etc.) by creating new Mail or Notification classes.
- Add a UI or API for site management.

## License

MIT
