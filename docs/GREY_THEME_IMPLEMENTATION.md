# Grey Theme Implementation

## Overview

Added a new "Grey" theme option to the WatchTowerX theme selection system as the fourth theme choice alongside Dark, Light, and Auto.

## Changes Made

### 1. Backend Configuration

**File**: `config/theme.php`

-   Added complete grey theme definition with color palette:
    ```php
    'grey' => [
        'name' => 'Grey',
        'icon' => 'squares',
        'colors' => [
            'background' => '#1a1a1a',
            'surface' => '#2a2a2a',
            'primary' => '#9CA3AF',
            'text' => '#E5E7EB',
            'muted' => '#9CA3AF',
        ],
    ],
    ```

### 2. Service Layer

**File**: `app/Services/SystemServices/ThemeService.php`

-   Updated `getThemeIcon()` method to return 'squares' icon for grey theme
-   Icon mapping: dark→moon, light→sun, grey→squares, auto→computer

### 3. CSS Variables

**File**: `resources/css/app.css`

-   Added comprehensive `.theme-grey` CSS variable set:
    -   Background colors (primary, secondary, tertiary)
    -   Text colors (primary, secondary, muted, inverse)
    -   Border colors (primary, secondary)
    -   Status colors (success, warning, danger, info)
    -   Special colors (header-bg, card-bg, hover)

### 4. Frontend Composable

**File**: `resources/js/composables/useTheme.js`

-   Updated icon map to include grey theme: `grey: 'squares'`
-   Modified `applyTheme()` to remove 'theme-grey' class when switching themes
-   Enhanced theme class management to handle all four themes

### 5. Theme Selector Component

**File**: `resources/js/Components/ThemeSelector.vue`

-   Added squares icon SVG to main toggle button:
    ```vue
    <svg v-else-if="currentThemeIcon === 'squares'" class="size-5" ...>
      <path d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"/>
    </svg>
    ```
-   Added squares icon to dropdown menu options

### 6. Settings Page

**File**: `resources/js/Pages/Settings/Index.vue`

-   Added squares icon to theme button group in Appearance section
-   Positioned between Sun (Light) and Computer (Auto) icons
-   Maintains consistent button styling with other theme options

### 7. App Initialization

**File**: `resources/js/app.js`

-   Updated `applyInitialTheme()` to include 'theme-grey' in classList removal
-   Ensures clean theme switching without leftover classes

## Icon Choice

The **squares** icon was chosen for the Grey theme because:

-   Visually represents a neutral, balanced grid pattern
-   Distinct from moon (dark), sun (light), and computer (auto) icons
-   Communicates the grey theme's professional, minimalist aesthetic

## Color Philosophy

Grey theme provides:

-   **Neutral background**: Less stark than pure dark, less bright than light
-   **Reduced eye strain**: Mid-tone backgrounds for extended use
-   **Professional appearance**: Subtle, modern aesthetic
-   **Balanced contrast**: Softer than dark mode while maintaining readability

## Testing Checklist

-   [x] Build assets successfully (npm run build)
-   [ ] Test theme switching to grey in browser
-   [ ] Verify grey theme persists after page reload
-   [ ] Check all four themes switch correctly (dark/light/grey/auto)
-   [ ] Verify icons display properly in navigation and settings
-   [ ] Test on mobile responsive views
-   [ ] Confirm CSS variables apply correctly to all components

## Usage

Users can now select the Grey theme from:

1. **Theme Selector Dropdown**: Click the theme icon in the navigation bar
2. **Settings Page**: Navigate to Settings → Appearance section

The grey theme will:

-   Apply immediately when selected
-   Persist across sessions in the database (`users.theme_preference`)
-   Sync across all open tabs via Inertia.js shared props

## Architecture Integration

Grey theme follows the established WatchTowerX pattern:

1. **Configuration** (`config/theme.php`) → defines theme metadata
2. **Service Layer** (`ThemeService`) → provides theme options to frontend
3. **Middleware** (`HandleInertiaRequests`) → shares theme data globally
4. **CSS Variables** (`app.css`) → defines theme-specific styles
5. **Vue Composable** (`useTheme.js`) → manages reactive theme state
6. **UI Components** → render theme options with appropriate icons

## Related Documentation

-   Main implementation: `docs/THEME_IMPLEMENTATION.md`
-   Debugging guide: `docs/THEME_DEBUGGING.md`
-   Configuration system: `docs/GLOBAL_CONFIG_IMPLEMENTATION.md`
