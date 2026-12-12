# WatchTowerX

A comprehensive site and server monitoring platform built with Laravel 12, Vue 3, and Inertia.js. Monitors website availability and server health metrics, dispatches alerts via email and Telegram, and provides dashboards with historical analytics.

---

## Table of Contents

- [Features](#features)
  - [Website Monitoring](#website-monitoring)
  - [BeaconX Agent Monitoring](#beaconx-agent-monitoring)
  - [Alert System](#alert-system)
  - [Maintenance Windows](#maintenance-windows)
  - [Email Mailboxes & Routing](#email-mailboxes--routing)
  - [Dashboard & Analytics](#dashboard--analytics)
  - [Admin](#admin)
- [Tech Stack](#tech-stack)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment Variables](#environment-variables)
- [Key Routes](#key-routes)
- [Data Models](#data-models)
- [Service Layer](#service-layer)
- [Alert Contacts](#alert-contacts)
- [BeaconX Integration](#beaconx-integration)
- [Telegram Setup](#telegram-setup)
  - [1. Create a Bot](#1-create-a-bot)
  - [2. Get a Chat ID](#2-get-a-chat-id)
  - [3. Add the Config in WatchTowerX](#3-add-the-config-in-watchtowerx)
  - [4. Per-site Channel Override](#4-per-site-channel-override)
  - [5. Enable Telegram Notifications](#5-enable-telegram-notifications)
  - [Troubleshooting](#troubleshooting)
- [License](#license)

---

## Features

### Website Monitoring
- Periodic HTTP checks via Laravel scheduler (cron-based)
- Configurable timeout, retry logic (up to 3 attempts), and SSL verification toggle
- Debounced failure detection — marks a site offline only after 2 consecutive failures
- Tracks response times and calculates 30-day uptime percentage

### BeaconX Agent Monitoring
- Receives health metrics from external monitoring agents via a token-authenticated API
- Tracks CPU, RAM, and Disk usage
- Extended system metrics: system uptime, network I/O (rx/tx bytes), and disk I/O (reads/writes)
- Workload metrics: failed jobs, pending jobs, and jobs processed today
- Log file monitoring, database health (driver type), cache health, and active session tracking
- Application performance: average response time
- Security and runtime data passthrough (stored in `meta_data` JSON)
- Resource threshold alerts fire at configurable crossings (default: 50%, 75%, 90%)
- Per-site custom thresholds override global defaults
- Configurable beacon silence threshold — alerts when an agent stops reporting for longer than the set interval
- Heartbeat recovery alerts — notifies when a previously silent agent resumes reporting

### Alert System
- Global alert contacts (system-wide) and per-site alert contacts
- Email alerts for site down, site up, and resource threshold events
- Telegram integration with multiple bot configurations
- Per-site Telegram channel override — assign a specific Telegram config to a site rather than using the global one
- Granular alert toggles: HTTP check alerts and BeaconX threshold alerts can each be enabled/disabled independently
- Alert reminders every 30 minutes for persistent outages
- Active/inactive toggle per contact

### Maintenance Windows
- Schedule planned downtime windows with a start and end time per monitored system
- During an active window, status flips (online → offline) can be suppressed — the system stays marked "Up" in the DB
- Down alerts can be independently suppressed during the window so contacts are not notified for expected outages
- Both suppression options are configurable per site: `maintenance_suppress_status_flips` and `maintenance_suppress_alerts`
- BeaconX heartbeat silence detection also respects the active maintenance window

### Email Mailboxes & Routing
- Manage IMAP mailboxes directly from the UI (Settings → Email Mailboxes)
- Define email routing rules that map inbound messages to monitored systems
- Optional **Disable Link Preview** flag per routing rule to suppress Telegram link previews for forwarded email alerts
- Routing rule list and mailbox list accessible from the Settings tab with improved link styling

### Dashboard & Analytics
- System-wide dashboard: recent alerts and Telegram activity feed
- Per-site detail view with tabbed layout: Overview, Monitoring, BeaconX, and Stats tabs
- Per-site dashboard: uptime chart, incident history, health log trends (CPU/RAM/Disk)
- Error and incident counts per day
- Error log viewer with toggle between table and raw log views
- ISP information tracking

### Admin
- User management with role-based access control (custom `App\Models\Role`)
- Role and permission management
- Global settings: theme, email toggle, notification toggle, URL monitor timeout
- CSV export of monitored sites
- Scheduled task management
- Artisan command to prune old `monitored_system_status_logs` records (`logs:cleanup-status-logs`)

---

## Tech Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 12, PHP 8.2+ |
| Frontend | Vue 3, Inertia.js, Tailwind CSS |
| Database | SQLite (default) or MySQL |
| Auth | Laravel Sanctum |
| Permissions | Spatie Laravel Permission |
| Messaging | Telegram Bot SDK |
| Email Ingestion | Webklex Laravel IMAP |
| Screenshots | Browserless API |
| Build | Vite |
| Charts | Chart.js |
| Queue | Laravel Queue (database driver) |

---

## Requirements

- PHP 8.2+
- Composer
- Node.js 18+
- SQLite or MySQL
- A Browserless account (only if screenshots are enabled)

---

## Installation

```bash
# Clone the repository
git clone <repo-url> watchtowerx
cd watchtowerx

# Install PHP dependencies
composer install

# Install JS dependencies
npm install

# Configure environment
cp .env.example .env
php artisan key:generate

# Run migrations
php artisan migrate

# (Optional) Seed alert contacts
php artisan db:seed --class=AlertContactSeeder

# Build frontend assets
npm run build
```

### Development server

```bash
# Starts Laravel, queue worker, log watcher, and Vite concurrently
composer run dev
```

### Production

```bash
# Vite production build
npm run build

# Start queue worker
php artisan queue:work

# Add to crontab
* * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
```

#### Release version

The sign-in page and the footer show the release the build came from. `npm run build` reads it from git (`git describe --tags`) and writes it to `public/build/version.json`, which deploys with the build; `app_version()` reads it. Tag the release before building:

| Built from | Shows |
|---|---|
| The tagged commit | `v3.0.0.0` |
| 3 commits past the tag | `v3.0.0.0+3` |
| No git, or no build yet | `dev` |

---

## Environment Variables

```env
# App
APP_NAME=WatchTowerX
APP_ENV=production
APP_KEY=           # generated by key:generate
APP_DEBUG=false
APP_URL=https://your-domain.com
APP_TIMEZONE=UTC
APP_THEME=grey

# Database (SQLite default)
DB_CONNECTION=sqlite

# MySQL (alternative)
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_PORT=3306
# DB_DATABASE=watchtowerx
# DB_USERNAME=root
# DB_PASSWORD=

# Mail
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=alerts@your-domain.com
MAIL_FROM_NAME=WatchTowerX

# IMAP (email ingestion)
IMAP_SUPPORT_HOST=
IMAP_SUPPORT_PORT=993
IMAP_SUPPORT_ENCRYPTION=ssl
IMAP_SUPPORT_USERNAME=
IMAP_SUPPORT_PASSWORD=

IMAP_SANRAL_HOST=
IMAP_SANRAL_PORT=993
IMAP_SANRAL_USERNAME=
IMAP_SANRAL_PASSWORD=

# Queue & Cache
QUEUE_CONNECTION=database
CACHE_STORE=database

# Features
TELEGRAM_ALERT_SCREENSHOTS_ENABLED=false

# CORS (for iframe embedding, e.g. Nextcloud)
CORS_ALLOWED_ORIGINS=https://your-nextcloud-domain.com

# Frontend
VITE_APP_NAME=WatchTowerX
```

---

## Key Routes

### Public (token-authenticated)

| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/v1/report` | BeaconX agent health data submission (`X-Beacon-Token` header) |

### Authenticated

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/dashboard` | System-wide dashboard |
| GET/POST | `/monitored-sites` | List / create monitored sites |
| GET/PATCH/DELETE | `/monitored-sites/{id}` | View / update / delete a site |
| GET | `/monitored-sites/{id}/dashboard` | Per-site dashboard |
| PATCH | `/monitored-sites/{id}/toggle-active` | Enable/disable monitoring |
| PATCH | `/monitored-sites/{id}/toggle-cron-monitoring` | Toggle cron-based checks |
| PATCH | `/monitored-sites/{id}/toggle-beaconx-monitoring` | Toggle BeaconX (mutually exclusive with cron) |
| POST | `/monitored-sites/{id}/regenerate-api-token` | Generate a new API token |
| POST/DELETE | `/monitored-sites/{id}/contacts` | Site-level alert contacts |
| GET/POST/PATCH/DELETE | `/settings/contacts` | Global alert contacts |
| GET | `/settings` | Global application settings |
| GET/POST/PUT/DELETE | `/settings/telegram-configs` | Telegram bot configurations |
| GET/POST | `/settings/email-test` | Email test utility (local only) |
| GET/POST/PATCH/DELETE | `/isps` | ISP management |
| GET/POST/PATCH/DELETE | `/scheduled-tasks` | Scheduled task management |
| GET/POST/PATCH | `/users` | User management (admin) |
| GET/POST/PATCH | `/roles` | Role management (admin) |

---

## Data Models

| Model | Key Fields |
|---|---|
| `MonitoredSystem` | name, url, type, status, is_active, is_online, consecutive_failures, uptime_30d, api_token, verify_ssl, enable_cron_monitoring, http_checks_enabled, enable_beaconx_monitoring, beacon_alerts_enabled, beacon_silence_threshold, telegram_config_id, db_type, resource_alert_thresholds, maintenance_starts_at, maintenance_ends_at, maintenance_suppress_alerts, maintenance_suppress_status_flips |
| `AlertContact` | name, email, monitored_system_id (nullable = global), is_active |
| `HealthLog` | monitored_system_id, cpu_usage, ram_usage, disk_usage, meta_data (JSON) |
| `MonitoredSystemStatusLog` | monitored_system_id, status, response_time, status_code, checked_at |
| `Error` | system_id, error_code, error_type, error_message, occurred_at |
| `Isp` | name, code, support_phone, support_email, website |
| `TelegramConfig` | name, bot_token, chat_id, is_active |
| `EmailMailbox` | name, host, port, encryption, username, password, is_active |
| `EmailRoutingRule` | mailbox_id, subject_pattern, monitored_system_id, disable_link_preview, is_active |

---

## Service Layer

**`UrlMonitorService`** — Runs periodic HTTP checks against all active sites with cron monitoring enabled. Handles retry logic, status transitions, uptime calculation, and triggers alert jobs.

**`AlertContactService`** — Resolves recipients for a given site by merging global contacts and site-specific contacts (deduplicated). Used by all alert dispatch jobs.

**`BeaconController`** — Receives health payloads from BeaconX agents, updates system health logs, and fires threshold alerts when CPU/RAM/Disk exceed 50%, 75%, or 90%.

**`ScreenshotService`** — Captures site screenshots through the Browserless API and attaches them to Telegram alerts (when enabled).

**`TelegramService`** — Sends formatted messages to configured Telegram bots.

---

## Alert Contacts

Alert contacts can be **global** (system-wide, applies to all sites) or **site-specific**.

- Manage global contacts at **Settings → Contacts**
- Manage site contacts on the **Edit** page of each monitored site
- Both contact types are merged and deduplicated when alerts are dispatched

---

## BeaconX Integration

External servers report their health metrics by sending a `POST` request to `/v1/report` with the site's API token in the `X-Beacon-Token` header.

```json
{
  "system": {
    "cpu": 45.5,
    "ram": 67.8,
    "disk": 23.4,
    "uptime": 864000,
    "network": { "rx": 1048576, "tx": 524288 },
    "disk_io": { "reads": 120.5, "writes": 45.2 }
  },
  "workload": {
    "failed_jobs": 0,
    "pending_jobs": 2,
    "processed_today": 1450
  },
  "logs": [],
  "sessions": { "active": 12 },
  "database": { "driver": "mysql" },
  "cache": {},
  "performance": { "avg_response_time": 142.3 },
  "security": {},
  "runtime": {}
}
```

**Required fields:** `system.ram`, `system.disk`. All other fields are optional.

**`database.driver`** must be one of: `mysql`, `mariadb`, `pgsql`, `sqlsrv`.

The API token is generated from the site's edit page and can be regenerated at any time. Inactive sites (`is_active = false`) accept the request and return `signal_received` without storing data.

---

## Telegram Setup

WatchTowerX sends alerts to Telegram via the Bot API. You can configure multiple bots (e.g. one per team or per environment) and assign a specific bot to each monitored site.

### 1. Create a Bot

1. Open Telegram and search for **@BotFather**.
2. Send `/newbot` and follow the prompts — provide a display name and a username (must end in `bot`).
3. BotFather replies with your **bot token** in the format:

   ```
   123456789:ABCDefGhIJKlmNoPQRsTUVwxyZ
   ```

   Copy it — you will need it in step 3.

> Keep the token secret. Anyone who holds it can send messages as your bot.

### 2. Get a Chat ID

The chat ID tells the bot where to deliver messages. The method depends on the destination.

#### Private chat or direct message

1. Start a conversation with your bot — send it any message (e.g. `/start`).
2. Open this URL in your browser, replacing `<TOKEN>` with your bot token:

   ```
   https://api.telegram.org/bot<TOKEN>/getUpdates
   ```

3. In the JSON response, find `result[0].message.chat.id`. That integer is your chat ID.

   ```json
   {
     "result": [{
       "message": {
         "chat": { "id": 123456789 }
       }
     }]
   }
   ```

#### Group or channel

1. Add your bot to the group/channel and give it **Send Messages** permission.
2. Send a message in the group (or forward one from the channel).
3. Fetch `getUpdates` as above. Group IDs are negative integers (e.g. `-1001234567890`).

   Alternatively, forward any message from the group to **@userinfobot** — it will echo the chat ID.

#### Supergroup / channel (if getUpdates returns nothing)

Some groups suppress the update feed. Use **@RawDataBot** instead: add it to the group, send `/id`, and it will reply with the chat ID. Remove the bot when done.

### 3. Add the Config in WatchTowerX

1. Navigate to **Settings → Telegram Configurations**.
2. Click **Add Configuration** and fill in:

   | Field | Notes |
   |-------|-------|
   | **Name** | Internal identifier used to route alerts — e.g. `support`, `devops`, `client-a`. The name `support` is the system default. |
   | **Bot Token** | Pasted from BotFather. Stored encrypted at rest (`Crypt::encryptString`). |
   | **Chat ID** | The integer (or negative integer for groups) from step 2. |
   | **Description** | Optional free-text label. |
   | **Active** | Must be enabled for the bot to receive messages. |

3. Save. WatchTowerX will use this config whenever an alert targets that name.

### 4. Per-site Channel Override

By default every alert is routed through the config named `support`. To send a specific site's alerts to a different bot/channel:

1. Open the monitored site's **Edit** page.
2. Under **Telegram Configuration**, select the named config you want.
3. Save — down/up and resource-threshold alerts for that site will now use that config's bot token and chat ID.

If no override is set, the site falls back to `support`.

### 5. Enable Telegram Notifications

Telegram alerts are gated by two feature flags in **Settings → General**:

| Flag | Controls |
|------|----------|
| **Send monitored site notifications** (`send_monitored_site_notifications`) | Down/up alerts and resource threshold alerts |
| **Send monitored site email** (`send_monitored_site_email`) | Email alerts (separate toggle) |

Both can also be toggled at the per-site level:
- **HTTP checks enabled** — enables/disables cron-based HTTP alert dispatch for a site.
- **BeaconX alerts enabled** (`beacon_alerts_enabled`) — enables/disables resource-threshold and heartbeat-silence alerts for a site.

Screenshot attachments are opt-in via the environment variable:

```env
TELEGRAM_ALERT_SCREENSHOTS_ENABLED=true
```

Screenshots are taken by [Browserless](https://www.browserless.io/), so nothing runs a browser on the server. Set its token and endpoint:

```env
BROWSERLESS_TOKEN=your-token
BROWSERLESS_ENDPOINT=https://production-sfo.browserless.io
```

### Troubleshooting

| Symptom | Likely cause |
|---------|-------------|
| `Bot token or chat ID not configured for 'support'` | No active config with the name `support` exists — add one or rename an existing config. |
| `Telegram messaging is disabled` | The `telegram_disabled` config flag is `true` — toggle it off in Settings. |
| `400 Bad Request: chat not found` | The bot has never been started by the user, or has been removed from the group. Re-add the bot and send a message before retrying. |
| `403 Forbidden: bot was kicked` | The bot was removed from the group. Re-add and grant Send Messages permission. |
| Messages arrive but contain `\` escapes | Dynamic content was not passed through `escapeMarkdownV2()`. All user-supplied strings must be escaped before interpolation into a MarkdownV2 message. |
| `getUpdates` returns an empty result array | The bot has already consumed its updates. Send another test message to the bot/group, then re-fetch. |

---

## License

Proprietary — all rights reserved.
