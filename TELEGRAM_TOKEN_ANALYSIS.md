# WatchTowerX Telegram Token Configuration Analysis & Recommendations

## Overview

This document analyzes the current Telegram token management system in WatchTowerX and provides recommendations for making tokens configurable and more manageable through the admin interface.

## Current Implementation Analysis

### Telegram Token Management

-   **Storage**: Environment variables (`TELEGRAM_SUPPORT_BOT_TOKEN`, `TELEGRAM_SANRAL_BOT_TOKEN`, `TELEGRAM_SASOL_BOT_TOKEN`, etc.)
-   **Configuration**: Set in `config/app.php` via `env()` calls
-   **Usage**: Directly accessed in `TelegramService::sendDefaultMessage()` and various email handlers
-   **Multiple Bots**: Support (primary), Sanral (email processing), Sasol (ticket handling)
-   **Management**: No admin interface - requires code/environment file changes

### Existing Config System

-   `ConfigService` handles boolean feature flags (email notifications, etc.) stored in database
-   `SettingsController` and `Settings/Index.vue` provide UI for toggling these flags
-   Uses caching and metadata for frontend display

## Recommended Solution: Database-Driven Telegram Configurations

### 1. Create TelegramConfig Model

**File**: `app/Models/TelegramConfig.php`

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class TelegramConfig extends Model
{
    protected $fillable = [
        'name',
        'bot_token',
        'chat_id',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    // Encrypt token when setting
    public function setBotTokenAttribute($value)
    {
        $this->attributes['bot_token'] = Crypt::encryptString($value);
    }

    // Decrypt token when getting
    public function getBotTokenAttribute($value)
    {
        return Crypt::decryptString($value);
    }

    // Scope for active configs
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // Get config by name
    public static function getByName(string $name)
    {
        return self::where('name', $name)->active()->first();
    }
}
```

### 2. Database Migration

**Command**: `php artisan make:migration create_telegram_configs_table`

```php
public function up()
{
    Schema::create('telegram_configs', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique(); // 'support', 'sanral', 'sasol'
        $table->text('bot_token'); // Encrypted
        $table->string('chat_id');
        $table->string('description')->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
}
```

### 3. TelegramConfigService

**File**: `app/Services/SystemServices/TelegramConfigService.php`

```php
<?php

namespace App\Services\SystemServices;

use App\Models\TelegramConfig;
use Illuminate\Support\Facades\Cache;

class TelegramConfigService
{
    private const CACHE_KEY = 'telegram_configs';
    private const CACHE_TTL = 3600;

    public static function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return TelegramConfig::active()->get()->keyBy('name')->toArray();
        });
    }

    public static function get(string $name): ?TelegramConfig
    {
        $configs = self::all();
        return $configs[$name] ?? null;
    }

    public static function getToken(string $name): ?string
    {
        $config = self::get($name);
        return $config ? $config['bot_token'] : null;
    }

    public static function getChatId(string $name): ?string
    {
        $config = self::get($name);
        return $config ? $config['chat_id'] : null;
    }

    public static function create(array $data): TelegramConfig
    {
        $config = TelegramConfig::create($data);
        self::clearCache();
        return $config;
    }

    public static function update(string $name, array $data): bool
    {
        $config = TelegramConfig::where('name', $name)->first();
        if (!$config) return false;

        $config->update($data);
        self::clearCache();
        return true;
    }

    public static function delete(string $name): bool
    {
        $deleted = TelegramConfig::where('name', $name)->delete();
        if ($deleted) self::clearCache();
        return $deleted > 0;
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
```

### 4. Update TelegramService

**File**: `app/Services/TelegramService.php`

Key changes:

-   Update `sendDefaultMessage()` to use `TelegramConfigService::getToken('support')`
-   Add `sendMessageByConfig()` method for specific configurations
-   Maintain backward compatibility

### 5. Update Email Handlers

Update all email handlers to use the new service:

-   `SasolNewTicketAssignedHandler.php`
-   `SasolPriorityUpgradedHandler.php`
-   `SasolRequestApprovalHandler.php`
-   `SasolTicketResolvedHandler.php`
-   `SasolSLAWarningHandler.php`
-   `MonitorSanralEmail.php`
-   `ConsulteazeNewTicketOpenedHandler.php`

### 6. Admin UI Integration

**File**: `resources/js/Pages/Settings/Index.vue`

Add Telegram configurations section:

```vue
<div class="border border-white/10 rounded-lg p-4">
    <h4 class="font-medium text-light mb-4">Telegram Configurations</h4>
    <p class="text-muted text-sm mb-6">Manage Telegram bot tokens and chat IDs</p>

    <div class="space-y-4">
        <div v-for="telegramConfig in telegramConfigs" :key="telegramConfig.name"
             class="border border-white/10 rounded p-4">
            <div class="flex items-center justify-between mb-3">
                <h5 class="font-medium">{{ telegramConfig.name }}</h5>
                <ToggleSwitch
                    :is-active="telegramConfig.is_active"
                    @toggle="toggleTelegramConfig(telegramConfig.name)"
                />
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium mb-1">Bot Token</label>
                    <input
                        type="password"
                        :value="telegramConfig.bot_token_masked"
                        @input="updateToken(telegramConfig.name, $event.target.value)"
                        class="w-full px-3 py-2 bg-dark border border-white/10 rounded"
                        placeholder="Enter bot token..."
                    >
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">Chat ID</label>
                    <input
                        type="text"
                        :value="telegramConfig.chat_id"
                        @input="updateChatId(telegramConfig.name, $event.target.value)"
                        class="w-full px-3 py-2 bg-dark border border-white/10 rounded"
                        placeholder="Enter chat ID..."
                    >
                </div>
            </div>

            <p v-if="telegramConfig.description" class="text-xs text-muted mt-2">
                {{ telegramConfig.description }}
            </p>
        </div>
    </div>
</div>
```

### 7. Update SettingsController

**File**: `app/Http/Controllers/SettingsController.php`

Add methods:

-   `getTelegramConfigs()` - Return all configs for frontend
-   `updateTelegramConfig()` - Handle config updates
-   `toggleTelegramConfig()` - Handle active/inactive toggles

### 8. Migration Command

**Command**: `php artisan make:command MigrateTelegramConfigs`

Migrate existing environment variables to database:

```php
public function handle()
{
    $configs = [
        'support' => [
            'bot_token' => config('app.telegram_support_bot_token'),
            'chat_id' => config('app.telegram_support_chat_id'),
            'description' => 'Primary support notifications',
        ],
        'sanral' => [
            'bot_token' => config('app.telegram_sanral_bot_token'),
            'chat_id' => config('app.telegram_sanral_chat_id'),
            'description' => 'Email processing notifications',
        ],
        'sasol' => [
            'bot_token' => config('app.telegram_sasol_bot_token'),
            'chat_id' => config('app.telegram_sasol_chat_id'),
            'description' => 'Ticket handling notifications',
        ],
    ];

    foreach ($configs as $name => $config) {
        if (!empty($config['bot_token']) && !empty($config['chat_id'])) {
            TelegramConfigService::create(array_merge($config, ['name' => $name]));
            $this->info("Migrated {$name} config");
        }
    }
}
```

## Benefits

1. **Manageable**: Admin UI for updating tokens without code changes
2. **Secure**: Tokens encrypted in database using Laravel's Crypt service
3. **Flexible**: Easy to add new bot configurations
4. **Consistent**: Follows existing ConfigService pattern
5. **Backward Compatible**: Can fall back to env vars during transition
6. **Auditable**: Changes logged via standard Laravel auditing if enabled
7. **Cached**: Performance optimized with caching

## Implementation Steps

1. Create the migration and TelegramConfig model
2. Implement TelegramConfigService
3. Update TelegramService and all email handlers
4. Add UI components to settings page
5. Create migration command for existing configs
6. Update routes and permissions
7. Test thoroughly with existing functionality
8. Update documentation

## Security Considerations

-   Tokens are encrypted using Laravel's `Crypt::encryptString()`
-   Access controlled by existing permission system (`update system settings`)
-   Input validation on all forms
-   Password-type inputs for token fields in UI
-   No tokens exposed in logs or responses

## Migration Strategy

1. Deploy code changes
2. Run migration command to import existing env vars
3. Test all Telegram functionality
4. Update environment files to remove old vars (optional)
5. Train administrators on new interface

This solution maintains security while providing the flexibility needed for managing multiple Telegram bots in a production environment.</content>
<parameter name="filePath">c:\htdocs\watchtowerx\TELEGRAM_TOKEN_ANALYSIS.md
