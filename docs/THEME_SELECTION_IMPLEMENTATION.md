# Theme Selection System - WatchTowerX

## Overview

The theme selection system provides users with the ability to switch between **Dark**, **Light**, and **Auto** (system preference) themes. The implementation follows WatchTowerX patterns with service-oriented architecture, reactive Vue composables, and database-driven user preferences.

## Architecture Components

### Backend Components

#### 1. Database Layer

-   **Migration**: `2025_11_05_223505_add_theme_preference_to_users_table.php`
    -   Adds `theme_preference` column to `users` table
    -   Default value: `'dark'`
    -   Allowed values: `'dark'`, `'light'`, `'auto'`

#### 2. Configuration

-   **File**: `config/theme.php`
    -   Defines available themes with color palettes
    -   Configurable default theme via `APP_THEME` environment variable
    -   Theme metadata including names, descriptions, and color schemes

#### 3. Service Layer

-   **File**: `app/Services/SystemServices/ThemeService.php`
    -   `getDefaultTheme()`: Returns default theme from config
    -   `getAvailableThemes()`: Returns all theme configurations
    -   `getAllowedThemes()`: Returns list of selectable themes
    -   `getUserTheme(User $user)`: Gets user's current theme
    -   `setUserTheme(User $user, string $theme)`: Updates user's theme
    -   `getThemeOptions()`: Returns formatted options for frontend dropdown
    -   `isValidTheme(string $theme)`: Validates theme selection

#### 4. Controller

-   **File**: `app/Http/Controllers/SettingsController.php`
    -   `updateTheme(Request $request)`: Handles theme update requests
    -   Validation: Ensures theme is in allowed list
    -   Returns success/error messages via Inertia

#### 5. Middleware

-   **File**: `app/Http/Middleware/HandleInertiaRequests.php`
    -   Shares theme data globally with all Inertia pages:
        -   `theme.current`: User's current theme preference
        -   `theme.options`: Available theme options with metadata
        -   `theme.default`: System default theme

#### 6. Model

-   **File**: `app/Models/User.php`
    -   Added `theme_preference` to `$fillable` array

### Frontend Components

#### 1. Vue Composable

-   **File**: `resources/js/composables/useTheme.js`
    -   Reactive theme management with Vue 3 Composition API
    -   System preference detection for 'auto' mode
    -   Methods:
        -   `updateTheme(theme)`: Update user preference
        -   `toggleTheme()`: Switch between dark/light
        -   `setDark()`, `setLight()`, `setAuto()`: Convenience setters
    -   Computed properties:
        -   `currentTheme`: User's selected theme
        -   `resolvedTheme`: Actual theme after resolving 'auto'
        -   `isDark`, `isLight`, `isAuto`: Boolean helpers
        -   `currentThemeIcon`: Icon identifier for current theme
    -   Auto-applies theme to DOM with proper class management

#### 2. Theme Selector Component

-   **File**: `resources/js/Components/ThemeSelector.vue`
    -   Dropdown UI component matching dark theme design
    -   Features:
        -   Icon-based theme selection
        -   Visual feedback for active theme
        -   Loading states during updates
        -   Teleport-based dropdown to avoid z-index issues
        -   Keyboard navigation (Escape to close)
        -   Responsive positioning
    -   Icons: Moon (dark), Sun (light), Computer (auto)

#### 3. Layout Integration

-   **File**: `resources/js/Layouts/AuthenticatedLayout.vue`
    -   Theme selector added to navigation bar
    -   Positioned next to user dropdown menu
    -   Accessible from all authenticated pages

#### 4. Settings Page

-   **File**: `resources/js/Pages/Settings/Index.vue`
    -   Dedicated "Appearance" section
    -   Button group for quick theme switching
    -   Shows current theme and resolved theme (for auto mode)
    -   Inline theme preview

### Styling System

#### 1. Tailwind Configuration

-   **File**: `tailwind.config.js`
    -   Dark mode strategy: `darkMode: 'class'`
    -   Enables class-based theme switching

#### 2. CSS Variables

-   **File**: `resources/css/app.css`
    -   Theme-specific CSS custom properties
    -   Variables defined for:
        -   Background colors (primary, secondary, card, hover)
        -   Text colors (primary, secondary, accent, muted)
        -   Border colors
        -   Status colors (success, error, warning, info)
    -   Utility classes for easy theme variable usage:
        -   `.bg-theme-primary`, `.text-theme-primary`, etc.

#### 3. HTML Root Setup

-   **File**: `resources/views/app.blade.php`
    -   Initial theme classes applied to `<html>` element
    -   Default: `data-theme="dark"` with `theme-dark` and `dark` classes
    -   Theme composable updates these dynamically

### Routes

-   **Route**: `PATCH /settings/theme`
    -   Handler: `SettingsController@updateTheme`
    -   Validation: Theme must be in allowed list
    -   Protected by `auth` middleware

## Usage

### For End Users

1. **Navigation Bar Theme Selector**

    - Click the theme icon in the top navigation bar
    - Select from Dark, Light, or Auto (System) themes
    - Theme applies immediately

2. **Settings Page**
    - Navigate to Settings → Appearance section
    - Click theme buttons to switch
    - View current theme and resolved theme status

### For Developers

#### Using the Theme Composable

```javascript
import { useTheme } from "@/composables/useTheme.js";

const {
    currentTheme, // User's selected theme
    resolvedTheme, // Actual theme (resolves 'auto')
    isDark, // Boolean: is dark theme active
    isLight, // Boolean: is light theme active
    updateTheme, // Function to change theme
    toggleTheme, // Toggle between dark/light
} = useTheme();

// Change theme
await updateTheme("light");

// Toggle theme
toggleTheme();
```

#### Using Theme Service (Backend)

```php
use App\Services\SystemServices\ThemeService;

// Get user's theme
$theme = ThemeService::getUserTheme($user);

// Update theme
ThemeService::setUserTheme($user, 'dark');

// Get available options for dropdown
$options = ThemeService::getThemeOptions();

// Validate theme
if (ThemeService::isValidTheme($input)) {
    // ...
}
```

#### Using CSS Variables

```css
/* In component styles */
.my-component {
    background: var(--bg-card);
    color: var(--text-primary);
    border: 1px solid var(--border-primary);
}

/* Or use utility classes */
<div class="bg-theme-card text-theme-primary border-theme-primary">
    Content
</div>
```

## Theme Definitions

### Dark Theme (Default)

-   **Background**: Dark blue gradient (`#071021` → `#071829`)
-   **Text**: Light colors (`#e6eef6` primary, `#9aa4b2` secondary)
-   **Accent**: Green (`#6ee7b7`)
-   **Optimized for**: Low-light environments

### Light Theme

-   **Background**: Light gray gradient (`#f8fafc` → `#f1f5f9`)
-   **Text**: Dark colors (`#1e293b` primary, `#64748b` secondary)
-   **Accent**: Green (`#059669`)
-   **Optimized for**: Bright environments

### Auto Theme

-   **Behavior**: Matches system preference
-   **Detection**: Uses `prefers-color-scheme` media query
-   **Fallback**: Defaults to dark if system preference unavailable
-   **Dynamic**: Updates automatically when system preference changes

## Persistence

-   User theme preference stored in `users.theme_preference` column
-   Persists across sessions via database
-   Applied on every page load via `HandleInertiaRequests` middleware
-   Updates propagated via Inertia.js without page refresh

## Browser Compatibility

-   Modern browsers with CSS custom properties support
-   `prefers-color-scheme` media query for auto theme
-   Graceful degradation to dark theme for older browsers

## Extending the System

### Adding a New Theme

1. **Update Config** (`config/theme.php`):

```php
'themes' => [
    'custom' => [
        'name' => 'Custom Theme',
        'description' => 'Custom color scheme',
        'colors' => [
            // Define color palette
        ],
    ],
],
'allowed' => ['dark', 'light', 'auto', 'custom'],
```

2. **Update CSS** (`resources/css/app.css`):

```css
.theme-custom {
    --bg-primary: /* ... */ ;
    --text-primary: /* ... */ ;
    /* ... */
}
```

3. **Add Icon** (Optional - update `ThemeService::getThemeIcon()`)

### Customizing Theme Colors

Edit `config/theme.php` to modify color palettes for existing themes. Changes apply immediately after rebuilding assets.

## Testing

### Manual Testing Checklist

-   [ ] Theme persists after logout/login
-   [ ] Theme applies across all pages
-   [ ] Auto theme switches with system preference
-   [ ] Theme selector shows correct active state
-   [ ] Settings page theme buttons work correctly
-   [ ] Mobile responsive design maintained
-   [ ] No console errors during theme switch

### Database Check

```sql
-- Verify theme preference stored correctly
SELECT id, name, email, theme_preference FROM users;
```

## Troubleshooting

### Theme Not Applying

-   Check browser console for JavaScript errors
-   Verify `theme_preference` column exists in database
-   Ensure Vite development server is running
-   Clear browser cache and rebuild assets

### Auto Theme Not Working

-   Check browser supports `prefers-color-scheme`
-   Verify system dark mode is enabled/disabled
-   Inspect `resolvedTheme` value in Vue DevTools

### Styles Not Updating

-   Rebuild Vite assets: `npm run build`
-   Clear Tailwind cache
-   Check CSS variable definitions in `app.css`

## Performance Considerations

-   Theme applied on mount to avoid flash of wrong theme
-   CSS variables provide instant theme switching
-   Database query cached via Inertia shared props
-   Optimistic updates provide immediate UI feedback
-   Minimal re-renders via Vue reactivity system

---

**Implementation Date**: November 5, 2025  
**Version**: 1.0  
**Compatible With**: Laravel 12, Vue 3, Inertia.js, Tailwind CSS 3
