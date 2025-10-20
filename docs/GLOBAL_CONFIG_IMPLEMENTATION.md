# Global Configuration Access in Inertia

This document describes how application configurations are made globally accessible throughout the Inertia frontend and backend.

## Overview

The implementation provides:
1. **Global config sharing** through Inertia middleware
2. **Config service** for backend management
3. **Vue composable** for frontend access
4. **Helper functions** for easy backend access
5. **Cached configuration** for performance

## Backend Implementation

### 1. ConfigService (`app/Services/ConfigService.php`)

A service class that provides:
- `ConfigService::all()` - Get all config values
- `ConfigService::get($key, $default)` - Get specific config value
- `ConfigService::set($key, $value)` - Set config value
- `ConfigService::toggle($key)` - Toggle boolean config
- `ConfigService::getMetadata()` - Get config metadata for frontend
- Automatic caching with cache invalidation

### 2. Global Middleware Integration

**HandleInertiaRequests** (`app/Http/Middleware/HandleInertiaRequests.php`):
```php
public function share(Request $request): array
{
    return [
        ...parent::share($request),
        'auth' => ['user' => $request->user()],
        'appConfig' => ConfigService::all(),        // Global config values
        'configMeta' => ConfigService::getMetadata(),  // Config metadata
    ];
}
```

### 3. Helper Functions (`app/Helpers/config_helpers.php`)

Global helper functions:
```php
// Get all configs or specific config value
$configs = app_config();                    // All configs
$value = app_config('key', 'default');     // Specific config

// Check if feature is enabled
$enabled = is_feature_enabled('send_monitored_site_email');

// Toggle config value
$success = toggle_app_config('send_monitored_site_email');
```

### 4. Updated SettingsController

Simplified controller that leverages global config sharing:
- Configs no longer need to be passed explicitly to Inertia::render()
- Uses ConfigService for all config operations
- Supports bulk updates and reset to defaults

## Frontend Implementation

### 1. Vue Composable (`resources/js/composables/useAppConfig.js`)

Provides reactive access to global configs:
```javascript
import { useAppConfig } from '@/composables/useAppConfig.js';

const {
    config,              // All config values
    configMeta,          // Config metadata
    getConfig,           // Get specific config
    isEnabled,           // Check if boolean config is enabled
    getConfigsByCategory, // Get configs by category
    emailNotifications,  // Computed: email notifications enabled
    telegramNotifications // Computed: telegram notifications enabled
} = useAppConfig();
```

### 2. Updated Settings Component

Uses the composable for:
- Dynamic settings generation from metadata
- Reactive config state management
- Optimistic updates with error rollback

## Usage Examples

### Backend Usage

#### In Controllers:
```php
use App\Services\ConfigService;

// Get config values
$emailEnabled = ConfigService::get('send_monitored_site_email');
$allConfigs = ConfigService::all();

// Or use helpers
$emailEnabled = app_config('send_monitored_site_email', false);
$telegramEnabled = is_feature_enabled('send_monitored_site_notifications');
```

#### In Models/Services:
```php
// Check if email notifications are enabled
if (is_feature_enabled('send_monitored_site_email')) {
    // Send email notification
}
```

### Frontend Usage

#### In Vue Components:
```javascript
<template>
    <div v-if="emailNotifications">
        Email notifications are enabled
    </div>
    <button @click="handleAction" :disabled="!isEnabled('some_feature')">
        Action
    </button>
</template>

<script setup>
import { useAppConfig } from '@/composables/useAppConfig.js';

const { emailNotifications, isEnabled } = useAppConfig();

const handleAction = () => {
    if (isEnabled('some_feature')) {
        // Perform action
    }
};
</script>
```

#### Dynamic Settings:
The Settings component automatically generates UI elements based on config metadata, making it easy to add new settings without frontend changes.

## Adding New Configurations

### 1. Backend (Model & Database)
1. Add new field to `Config` model's `$fillable` array
2. Add database migration if needed
3. Update default values in `Config::getInstance()`

### 2. Backend (Service)
Add metadata in `ConfigService::getMetadata()`:
```php
'new_setting_key' => [
    'title' => 'New Setting Title',
    'description' => 'Description of what this setting does',
    'type' => 'boolean',
    'category' => 'notifications'
],
```

### 3. Frontend (Routes)
Add route mapping in Settings component:
```javascript
const settingsRoutes = {
    'new_setting_key': 'settings.toggle-new-setting',
    // existing routes...
};
```

### 4. Backend (Controller)
Add toggle method in SettingsController (or use generic toggle method).

## Benefits

1. **Centralized Configuration**: All config access goes through consistent APIs
2. **Performance**: Configs are cached and shared globally
3. **Reactivity**: Frontend automatically updates when configs change
4. **Type Safety**: Metadata provides structure and validation
5. **Extensibility**: Easy to add new configurations
6. **Consistency**: Same patterns for all configuration access
7. **DRY Principle**: No need to pass configs manually to each component

## Cache Management

- Configs are cached for 1 hour by default
- Cache is automatically invalidated when configs are updated
- Use `ConfigService::clearCache()` to manually clear cache
- Use `ConfigService::refresh()` to refresh cached data

## Performance Considerations

1. **Minimal Database Queries**: Single query loads all configs, then cached
2. **Global Sharing**: Configs shared once per request through middleware
3. **Selective Updates**: Only changed configs trigger cache invalidation
4. **Computed Properties**: Frontend uses computed properties for reactive updates