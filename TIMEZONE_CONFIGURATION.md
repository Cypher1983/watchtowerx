# Timezone Configuration

This monitoring application now supports configurable timezone settings to ensure all timestamps are displayed consistently in your preferred timezone.

## Configuration

### 1. Set Timezone via Environment Variable

Add or update the `APP_TIMEZONE` variable in your `.env` file:

```env
APP_TIMEZONE=America/New_York
```

Common timezone examples:
- `UTC` - Coordinated Universal Time
- `America/New_York` - Eastern Time (US & Canada)
- `America/Chicago` - Central Time (US & Canada)
- `America/Los_Angeles` - Pacific Time (US & Canada)
- `Europe/London` - London
- `Africa/Johannesburg` - Johannesburg, Cape Town
- `Asia/Tokyo` - Tokyo

### 2. Set Timezone via Artisan Command

Use the built-in command to set the timezone interactively:

```bash
php artisan timezone:set
```

Or specify the timezone directly:

```bash
php artisan timezone:set America/New_York
```

## Features

### TimezoneService

The `TimezoneService` provides utility methods for timezone handling:

- `TimezoneService::now()` - Get current time in app timezone
- `TimezoneService::formatForDisplay($datetime)` - Format datetime for display
- `TimezoneService::formatForTelegram($datetime)` - Format datetime for Telegram messages
- `TimezoneService::toAppTimezone($datetime)` - Convert UTC to app timezone
- `TimezoneService::toUtc($datetime)` - Convert app timezone to UTC

### Blade Directives

Use these directives in your Blade templates:

```blade
{{-- Display datetime in app timezone --}}
@datetime($model->created_at)

{{-- Display datetime with custom format --}}
@datetimeFormat($model->created_at, 'M d, Y g:i A')

{{-- Display current timezone --}}
Current timezone: @appTimezone
```

### Model Attributes

Models now include formatted timestamp attributes:

```php
// MonitoredSystemStatusLog
$log->checked_at_formatted

// Error model
$error->occurred_at_formatted
```

## What Changed

1. **Configuration**: Added `APP_TIMEZONE` environment variable support
2. **Services**: Created `TimezoneService` for consistent timezone handling
3. **Monitoring**: Updated monitoring alerts to show times in configured timezone
4. **Commands**: Added `timezone:set` command for easy configuration
5. **Models**: Added formatted timestamp attributes
6. **Views**: Added Blade directives for timezone-aware display

## Database Storage

All timestamps are still stored in UTC in the database for consistency. The timezone configuration only affects display and user-facing timestamps.

## Telegram Alerts

Telegram messages now include the configured timezone in timestamp displays:
- "2024-10-19 14:30:15 America/New_York"
- "2024-10-19 19:30:15 UTC"

## After Configuration

After setting a new timezone:
1. Restart your web server/application
2. Restart any queue workers
3. The scheduler will automatically use the new timezone for future tasks