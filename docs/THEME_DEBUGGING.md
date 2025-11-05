## Theme System Debugging Guide

### Quick Checks

1. **Check if theme is saved in database:**

```bash
php artisan tinker --execute="echo App\Models\User::first()->theme_preference;"
```

2. **Check if ThemeService works:**

```bash
php artisan tinker --execute="echo json_encode(App\Services\SystemServices\ThemeService::getThemeOptions());"
```

3. **Verify migration ran:**

```bash
php artisan migrate:status | grep theme
```

### Browser Console Debugging

Open browser console (F12) and check:

1. **Check if theme data is available:**

```javascript
console.log($page.props.theme);
// Should show: { current: 'dark', options: [...], default: 'dark' }
```

2. **Check HTML classes:**

```javascript
console.log(document.documentElement.classList);
// Should include: 'theme-dark' or 'theme-light' and possibly 'dark'
console.log(document.documentElement.getAttribute("data-theme"));
// Should show: 'dark' or 'light'
```

3. **Check CSS variables:**

```javascript
const styles = getComputedStyle(document.documentElement);
console.log("Background:", styles.getPropertyValue("--bg-primary"));
console.log("Text:", styles.getPropertyValue("--text-primary"));
```

4. **Test theme switching manually:**

```javascript
// Change to light theme
document.documentElement.classList.remove("theme-dark", "dark");
document.documentElement.classList.add("theme-light");
document.documentElement.setAttribute("data-theme", "light");

// Change back to dark theme
document.documentElement.classList.remove("theme-light");
document.documentElement.classList.add("theme-dark", "dark");
document.documentElement.setAttribute("data-theme", "dark");
```

### Common Issues & Solutions

#### Issue: Theme selector button appears but nothing happens when clicked

**Solution:** Check browser console for errors. The route might not be registered.

Verify route exists:

```bash
php artisan route:list | grep theme
```

Should show:

```
PATCH settings.update-theme | settings/theme
```

#### Issue: Theme changes but doesn't persist

**Solution:** Check if database column exists:

```bash
php artisan tinker --execute="Schema::hasColumn('users', 'theme_preference');"
```

If false, run migration:

```bash
php artisan migrate
```

#### Issue: Visual theme doesn't change

**Solution 1:** Make sure assets are rebuilt:

```bash
npm run build
# or for development:
npm run dev
```

**Solution 2:** Clear browser cache (Ctrl+Shift+R or Cmd+Shift+R)

**Solution 3:** Check if components are using CSS variables. Update hardcoded colors to use:

```css
color: var(--text-primary);
background: var(--bg-primary);
border-color: var(--border-primary);
```

#### Issue: Auto theme doesn't work

**Solution:** Check browser console:

```javascript
window.matchMedia("(prefers-color-scheme: dark)").matches;
// Should return true if system is in dark mode
```

### Manual Testing Steps

1. **Login to the application**
2. **Open Settings page** (Settings menu → Settings)
3. **Click theme buttons** in Appearance section
4. **Verify changes:**

    - Background should change (dark ↔ light)
    - Text colors should change
    - Navigation bar should change
    - All UI elements should adapt

5. **Test theme selector** in navigation bar:

    - Click the moon/sun icon
    - Select different theme from dropdown
    - Verify theme changes immediately

6. **Test persistence:**

    - Change theme
    - Logout
    - Login again
    - Theme should be what you last selected

7. **Test auto theme:**
    - Select "Auto (System)" theme
    - Change OS theme (Windows: Settings → Personalization → Colors)
    - App should follow system theme

### Files to Check

**Backend:**

-   `config/theme.php` - Theme configuration
-   `app/Services/SystemServices/ThemeService.php` - Service methods
-   `app/Http/Controllers/SettingsController.php` - updateTheme method
-   `app/Http/Middleware/HandleInertiaRequests.php` - Theme data sharing
-   `routes/web.php` - Theme update route

**Frontend:**

-   `resources/js/composables/useTheme.js` - Theme composable
-   `resources/js/Components/ThemeSelector.vue` - Theme selector dropdown
-   `resources/js/app.js` - Initial theme application
-   `resources/css/app.css` - CSS variables
-   `resources/js/Layouts/AuthenticatedLayout.vue` - Uses CSS variables

**Database:**

-   `database/migrations/*_add_theme_preference_to_users_table.php`
-   Check users table has `theme_preference` column

### Advanced Debugging

**Enable Vue DevTools:**

1. Install Vue DevTools browser extension
2. Open DevTools → Vue tab
3. Find any component using `useTheme`
4. Inspect reactive state: `currentTheme`, `resolvedTheme`, etc.

**Network Tab:**

1. Open Network tab in browser DevTools
2. Filter by "Fetch/XHR"
3. Click a theme button
4. Look for PATCH request to `/settings/theme`
5. Check request payload and response

**Laravel Logs:**

```bash
tail -f storage/logs/laravel.log
```

Watch for errors when clicking theme buttons.

### Expected Behavior

**Dark Theme:**

-   Dark blue gradient background
-   Light text (#e6eef6)
-   Green accents (#6ee7b7)

**Light Theme:**

-   Light gray gradient background
-   Dark text (#1e293b)
-   Green accents (#059669)

**Auto Theme:**

-   Follows system preference
-   Updates when system preference changes
-   Shows resolved theme in settings
