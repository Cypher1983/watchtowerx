# Adding a New Theme to WatchTowerX

This guide walks through the complete process of adding a new theme to the WatchTowerX application.

## Overview

The theme system uses:

-   **CSS Variables** for dynamic color switching
-   **Tailwind CSS** with safelist to prevent purging
-   **Database Storage** for user preferences
-   **Vue Composables** for reactive state management

## Step-by-Step Guide

### 1. Define Theme Colors in Config

**File**: `config/theme.php`

Add your new theme to the `themes` array:

```php
'themes' => [
    // ... existing themes ...

    'your-theme-name' => [
        'name' => 'Your Theme Display Name',
        'description' => 'Brief description of your theme',
        'colors' => [
            'background' => [
                'primary' => 'linear-gradient(180deg, #color1 0%, #color2 100%)',
                'secondary' => 'rgba(r, g, b, opacity)',
                'card' => 'rgba(r, g, b, opacity)',
            ],
            'text' => [
                'primary' => '#hexcolor',
                'secondary' => '#hexcolor',
                'accent' => '#hexcolor',
            ],
            'border' => '#hexcolor',
        ],
    ],
],
```

**Add to allowed themes array:**

```php
'allowed' => ['dark', 'light', 'grey', 'auto', 'your-theme-name'],
```

---

### 2. Add CSS Variables

**File**: `resources/css/app.css`

Add a new theme class inside the `@layer base` directive:

```css
@layer base {
    /* ... existing themes ... */

    .theme-your-theme-name {
        /* Background colors */
        --bg-primary: linear-gradient(180deg, #color1 0%, #color2 100%);
        --bg-secondary: rgba(r, g, b, opacity);
        --bg-card: rgba(r, g, b, opacity);
        --bg-hover: rgba(r, g, b, opacity);
        --header-bg: #hexcolor;
        --card-bg: #hexcolor;

        /* Text colors */
        --text-primary: #hexcolor;
        --text-secondary: #hexcolor;
        --text-accent: #hexcolor;
        --text-muted: #hexcolor;
        --text-inverse: #hexcolor;

        /* Border colors */
        --border-primary: #hexcolor;
        --border-secondary: #hexcolor;

        /* Status colors */
        --status-success: #hexcolor;
        --status-error: #hexcolor;
        --status-warning: #hexcolor;
        --status-info: #hexcolor;
    }
}
```

**Available CSS Variables:**

| Variable             | Usage                     | Example                 |
| -------------------- | ------------------------- | ----------------------- |
| `--bg-primary`       | Main page background      | Gradient or solid color |
| `--bg-secondary`     | Panel/section background  | Semi-transparent rgba   |
| `--bg-card`          | Card component background | Semi-transparent rgba   |
| `--bg-hover`         | Hover state background    | Low opacity overlay     |
| `--text-primary`     | Main text color           | High contrast color     |
| `--text-secondary`   | Secondary text            | Medium contrast         |
| `--text-accent`      | Links and highlights      | Brand color             |
| `--text-muted`       | Disabled/muted text       | Low contrast            |
| `--border-primary`   | Main borders              | Subtle border color     |
| `--border-secondary` | Divider lines             | Very subtle             |
| `--status-success`   | Success states            | Green variant           |
| `--status-error`     | Error states              | Red variant             |
| `--status-warning`   | Warning states            | Yellow/orange variant   |
| `--status-info`      | Info states               | Blue variant            |

---

### 3. Prevent Tailwind from Purging Theme Class

**File**: `tailwind.config.js`

Add your theme class to the safelist:

```javascript
safelist: [
    'theme-dark',
    'theme-light',
    'theme-grey',
    'theme-your-theme-name',  // Add this line
],
```

**⚠️ CRITICAL**: Without this, Tailwind will remove your theme CSS during the build process!

---

### 4. Add Icon Mapping in ThemeService

**File**: `app/Services/SystemServices/ThemeService.php`

Update the `getThemeIcon()` method to return an icon identifier for your theme:

```php
private static function getThemeIcon(string $theme): string
{
    return match ($theme) {
        'dark' => 'moon',
        'light' => 'sun',
        'grey' => 'squares',
        'your-theme-name' => 'your-icon-name',  // Add this line
        'auto' => 'computer',
        default => 'palette',
    };
}
```

**Available Icon Names:**

-   `moon` - Dark theme
-   `sun` - Light theme
-   `squares` - Grid/neutral themes
-   `computer` - Auto/system theme
-   `palette` - Generic theme icon
-   Or define your own (see Step 5)

---

### 5. Add Icon SVG to Vue Components

#### A. Update `useTheme.js` Composable

**File**: `resources/js/composables/useTheme.js`

Update the icon mapping function:

```javascript
const A = (l) =>
    ({
        dark: "moon",
        light: "sun",
        grey: "squares",
        "your-theme-name": "your-icon-name", // Add this line
        auto: "computer",
    }[l] || "palette");
```

#### B. Add Icon to ThemeSelector Component

**File**: `resources/js/Components/ThemeSelector.vue`

Add the SVG icon in **two places**:

**1. Main Toggle Button** (around line 40):

```vue
<!-- Your theme icon -->
<svg
    v-else-if="currentThemeIcon === 'your-icon-name'"
    class="theme-icon"
    fill="none"
    stroke="currentColor"
    viewBox="0 0 24 24"
>
    <path
        stroke-linecap="round"
        stroke-linejoin="round"
        stroke-width="2"
        d="M... your SVG path data ..."
    />
</svg>
```

**2. Dropdown Menu Options** (around line 160):

```vue
<!-- Your theme icon in dropdown -->
<svg
    v-else-if="option.icon === 'your-icon-name'"
    class="w-5 h-5"
    fill="none"
    stroke="currentColor"
    viewBox="0 0 24 24"
>
    <path
        stroke-linecap="round"
        stroke-linejoin="round"
        stroke-width="2"
        d="M... your SVG path data ..."
    />
</svg>
```

#### C. Add Icon to Settings Page

**File**: `resources/js/Pages/Settings/Index.vue`

Add the icon button in the theme selection section (around line 90):

```vue
<!-- Your theme button -->
<svg
    v-else-if="option.icon === 'your-icon-name'"
    class="w-4 h-4"
    fill="none"
    stroke="currentColor"
    viewBox="0 0 24 24"
>
    <path
        stroke-linecap="round"
        stroke-linejoin="round"
        stroke-width="2"
        d="M... your SVG path data ..."
    />
</svg>
```

**Icon Resources:**

-   [Heroicons](https://heroicons.com/) - Free SVG icons by Tailwind creators
-   [Feather Icons](https://feathericons.com/) - Simple, clean icons
-   [Lucide](https://lucide.dev/) - Extended Heroicons set

---

### 6. Update JavaScript Theme Application

**File**: `resources/js/composables/useTheme.js`

Update the `applyTheme()` function to remove your new theme class:

```javascript
const applyTheme = (theme) => {
    if (typeof document === "undefined") return;

    // Remove all theme classes
    document.documentElement.classList.remove(
        "theme-dark",
        "theme-light",
        "theme-grey",
        "theme-your-theme-name" // Add this line
    );

    // Add current theme class
    document.documentElement.classList.add(`theme-${theme}`);
    // ... rest of function
};
```

**File**: `resources/js/app.js`

Also update the `applyInitialTheme()` function:

```javascript
function applyInitialTheme(themePref) {
    if (!themePref || typeof document === "undefined") return;

    // Remove all existing theme classes
    document.documentElement.classList.remove(
        "theme-dark",
        "theme-light",
        "theme-grey",
        "theme-your-theme-name" // Add this line
    );
    // ... rest of function
}
```

---

### 7. Build Assets

Compile the CSS and JavaScript:

```bash
npm run build
```

For development with hot reload:

```bash
npm run dev
```

---

### 8. Clear Caches

Clear Laravel caches to load new config:

```bash
php artisan config:clear
php artisan cache:clear
php artisan view:clear
```

---

### 9. Test Your Theme

1. **Refresh browser** with hard reload (`Ctrl + Shift + R` or `Ctrl + F5`)
2. **Navigate to Settings** → Appearance
3. **You should see** your new theme button with its icon
4. **Click the button** to activate your theme
5. **Verify colors** match your CSS variables

---

## Color Selection Tips

### Creating a Cohesive Theme

1. **Choose a base color** for your primary background
2. **Select complementary colors** for text (ensure contrast ratio ≥ 4.5:1)
3. **Use opacity** for layering effects (cards, overlays)
4. **Test with status colors** to ensure they're visible

### Color Contrast Tools

-   [WebAIM Contrast Checker](https://webaim.org/resources/contrastchecker/)
-   [Coolors](https://coolors.co/) - Color palette generator
-   [Adobe Color](https://color.adobe.com/) - Color wheel tool

### Example Color Palettes

**Dark Blue Theme:**

```css
--bg-primary: linear-gradient(180deg, #1a1f36 0%, #141824 100%);
--text-primary: #e4e7ec;
--text-accent: #4c9aff;
--border-primary: #2d3748;
```

**Warm Theme:**

```css
--bg-primary: linear-gradient(180deg, #2d2416 0%, #1f1810 100%);
--text-primary: #f4e8d8;
--text-accent: #ff9d5c;
--border-primary: #3d3020;
```

**Purple Theme:**

```css
--bg-primary: linear-gradient(180deg, #1e1b2e 0%, #161422 100%);
--text-primary: #e0dded;
--text-accent: #a78bfa;
--border-primary: #2d2640;
```

---

## Troubleshooting

### Theme Not Appearing

**Issue**: New theme doesn't show up in the UI

**Solutions**:

1. ✅ Check `config/theme.php` - theme added to both `themes` and `allowed` arrays
2. ✅ Verify `tailwind.config.js` - theme class in safelist
3. ✅ Run `npm run build` to compile assets
4. ✅ Run `php artisan config:clear` to reload config
5. ✅ Hard refresh browser (`Ctrl + Shift + R`)

---

### Theme Colors Not Applying

**Issue**: Theme selector works but colors don't change

**Solutions**:

1. ✅ Check `resources/css/app.css` - CSS variables defined in `@layer base`
2. ✅ Verify class name matches: `theme-your-theme-name` everywhere
3. ✅ Clear browser cache completely
4. ✅ Inspect element - check if CSS variables are set on `<html>` element
5. ✅ Look for CSS specificity conflicts

---

### Icon Not Showing

**Issue**: Theme works but icon is missing or wrong

**Solutions**:

1. ✅ Check `ThemeService.php` - icon name returned in `getThemeIcon()`
2. ✅ Verify icon name matches in all Vue components
3. ✅ Check SVG path data is valid
4. ✅ Ensure `v-else-if` order is correct (most specific first)
5. ✅ Rebuild assets: `npm run build`

---

### Tailwind Purging Theme CSS

**Issue**: Build succeeds but theme CSS missing in production

**Solution**: Add theme class to `safelist` in `tailwind.config.js`

```javascript
safelist: [
    'theme-dark',
    'theme-light',
    'theme-grey',
    'theme-your-new-theme',  // Critical!
],
```

---

## File Checklist

When adding a new theme, you should modify these files:

-   [ ] `config/theme.php` - Theme definition and allowed array
-   [ ] `resources/css/app.css` - CSS variables
-   [ ] `tailwind.config.js` - Safelist entry
-   [ ] `app/Services/SystemServices/ThemeService.php` - Icon mapping
-   [ ] `resources/js/composables/useTheme.js` - Icon map and class removal
-   [ ] `resources/js/Components/ThemeSelector.vue` - Icon SVG (2 places)
-   [ ] `resources/js/Pages/Settings/Index.vue` - Icon SVG
-   [ ] `resources/js/app.js` - Class removal in applyInitialTheme

---

## Example: Adding "Midnight" Theme

Here's a complete example of adding a dark blue "Midnight" theme:

### 1. Config (`config/theme.php`)

```php
'midnight' => [
    'name' => 'Midnight',
    'description' => 'Deep blue night theme',
    'colors' => [
        'background' => [
            'primary' => 'linear-gradient(180deg, #0a1628 0%, #05111f 100%)',
            'secondary' => 'rgba(10, 22, 40, 0.95)',
            'card' => 'rgba(15, 28, 48, 0.9)',
        ],
        'text' => [
            'primary' => '#d4e3f4',
            'secondary' => '#7a90a8',
            'accent' => '#4c9aff',
        ],
        'border' => '#1e3a5f',
    ],
],

'allowed' => ['dark', 'light', 'grey', 'auto', 'midnight'],
```

### 2. CSS (`resources/css/app.css`)

```css
.theme-midnight {
    --bg-primary: linear-gradient(180deg, #0a1628 0%, #05111f 100%);
    --bg-secondary: rgba(10, 22, 40, 0.95);
    --bg-card: rgba(15, 28, 48, 0.9);
    --bg-hover: rgba(76, 154, 255, 0.1);
    --text-primary: #d4e3f4;
    --text-secondary: #7a90a8;
    --text-accent: #4c9aff;
    --text-muted: #5a6f88;
    --border-primary: #1e3a5f;
    --border-secondary: #142840;
    --status-success: #3dd68c;
    --status-error: #ff6b6b;
    --status-warning: #ffaa00;
    --status-info: #4c9aff;
}
```

### 3. Tailwind (`tailwind.config.js`)

```javascript
safelist: [
    'theme-dark',
    'theme-light',
    'theme-grey',
    'theme-midnight',
],
```

### 4. Service (`ThemeService.php`)

```php
return match ($theme) {
    'dark' => 'moon',
    'light' => 'sun',
    'grey' => 'squares',
    'midnight' => 'moon',  // Reuse moon icon
    'auto' => 'computer',
    default => 'palette',
};
```

### 5. Build and Test

```bash
npm run build
php artisan config:clear
# Hard refresh browser
```

---

## Related Documentation

-   [Theme Implementation Guide](./THEME_IMPLEMENTATION.md)
-   [Theme Debugging Guide](./THEME_DEBUGGING.md)
-   [Grey Theme Implementation](./GREY_THEME_IMPLEMENTATION.md)
-   [Global Config System](./GLOBAL_CONFIG_IMPLEMENTATION.md)

---

## Best Practices

✅ **Use semantic names** - "Ocean", "Forest" instead of "Blue", "Green"

✅ **Maintain contrast ratios** - Ensure text is readable (WCAG AA: 4.5:1 minimum)

✅ **Test with status colors** - Verify success/error/warning colors are distinguishable

✅ **Use opacity for depth** - Semi-transparent overlays create visual hierarchy

✅ **Keep it simple** - Don't create too many similar themes

✅ **Document your colors** - Add comments explaining color choices

✅ **Test on multiple screens** - Colors look different on various displays

✅ **Consider accessibility** - Some users are colorblind or visually impaired

---

## Questions?

If you encounter issues not covered in this guide, check:

1. Browser console for JavaScript errors
2. Network tab for 404s on CSS files
3. `storage/logs/laravel.log` for server errors
4. Element inspector to verify CSS variable values
