# Adding New Settings to the Monitoring App

This guide explains how to easily add new toggle settings to the application using the existing reusable system.

## Overview

The settings system is designed to be highly extensible with minimal code changes. It uses:
- The `ToggleSwitch` component for each on/off setting
- A dynamic configuration approach in the frontend
- Generic toggle methods in the backend
- A single Config model with all settings

## Steps to Add a New Setting

### 1. Add Database Field

Add the new field to the `configs` table migration or create a new migration:

```php
// In a new migration file
Schema::table('configs', function (Blueprint $table) {
    $table->tinyInteger('your_new_setting')->default(1);
});
```

### 2. Update Config Model

Add the new field to the `$fillable` array in `app/Models/Config.php`:

```php
protected $fillable = [
    'send_monitored_site_email',
    'send_monitored_site_notifications',
    'your_new_setting', // Add this line
];

protected $casts = [
    'send_monitored_site_email' => 'boolean',
    'send_monitored_site_notifications' => 'boolean',
    'your_new_setting' => 'boolean', // Add this line
];
```

### 3. Update Settings Controller

Add the new field to the `toggleGeneric` method's allowed fields in `app/Http/Controllers/SettingsController.php`:

```php
$allowedFields = [
    'send_monitored_site_email' => 'Email notification',
    'send_monitored_site_notifications' => 'Telegram notification',
    'your_new_setting' => 'Your New Setting', // Add this line
];
```

Optionally, create a specific method for the new setting:

```php
public function toggleYourNewSetting()
{
    return $this->toggleSetting('your_new_setting', 'Your new setting');
}
```

### 4. Update Frontend Configuration

In `resources/js/Pages/Settings/Index.vue`, add the new setting to the `settingsConfig` object:

```javascript
const settingsConfig = {
    email: {
        key: 'send_monitored_site_email',
        route: 'settings.toggle-email',
        title: 'Email Notifications',
        description: 'Receive email alerts for monitored site status changes'
    },
    notifications: {
        key: 'send_monitored_site_notifications',
        route: 'settings.toggle-notifications',
        title: 'Telegram Notifications',
        description: 'Receive Telegram alerts for monitored site status changes'
    },
    yourNewSetting: { // Add this object
        key: 'your_new_setting',
        route: 'settings.toggle-generic', // Use generic route or create specific one
        title: 'Your New Setting',
        description: 'Description of what your new setting does'
    }
};
```

### 5. Update Controller's index Method

Add the new field to the config array returned to the frontend in `SettingsController@index`:

```php
return Inertia::render('Settings/Index', [
    'status' => session('status'),
    'config' => [
        'send_monitored_site_email' => $config->send_monitored_site_email,
        'send_monitored_site_notifications' => $config->send_monitored_site_notifications,
        'your_new_setting' => $config->your_new_setting, // Add this line
    ],
]);
```

### 6. Add Route (if using specific method)

If you created a specific toggle method, add a route in `routes/web.php`:

```php
Route::patch('/settings/toggle-your-new-setting', [App\Http\Controllers\SettingsController::class, 'toggleYourNewSetting'])->name('settings.toggle-your-new-setting');
```

### 7. Update Database

Run the migration and update existing records:

```bash
php artisan migrate
php artisan tinker --execute="App\Models\Config::getInstance()->update(['your_new_setting' => true]);"
```

## Using the Generic Route

Instead of creating specific routes and methods, you can use the generic route:

```javascript
// In your frontend configuration
{
    key: 'your_new_setting',
    route: 'settings.toggle-generic',
    title: 'Your New Setting',
    description: 'Description of your setting'
}
```

Then call it with:
```javascript
router.patch(route('settings.toggle-generic', { field: 'your_new_setting' }))
```

## Benefits of This System

1. **Minimal Code Changes**: Most additions only require configuration updates
2. **Consistent UI**: All toggles use the same component with loading states and animations
3. **Type Safety**: The controller validates allowed fields
4. **Optimistic Updates**: UI updates immediately with error rollback
5. **Extensible**: Easy to add new setting types beyond simple boolean toggles

## Advanced Usage

For non-boolean settings or more complex configurations, you can extend the system by:

1. Creating new input components similar to `ToggleSwitch`
2. Adding new setting types to the configuration
3. Extending the generic controller methods
4. Adding validation and type checking

This system provides a solid foundation for any configuration needs while maintaining consistency and code quality.