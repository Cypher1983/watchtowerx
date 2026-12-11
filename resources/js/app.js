import '../css/app.css';
import './bootstrap';

import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

// From the server (config('app.name')), so a build never depends on how the
// build machine's .env is written.
const appName = document.querySelector('meta[name="application-name"]')?.content
    || import.meta.env.VITE_APP_NAME
    || 'WatchTowerX';

// Apply initial theme from localStorage or page props before app mounts
function applyInitialTheme(props) {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;
    
    // Check localStorage first for persisted theme preference
    let theme = null;
    try {
        const stored = localStorage.getItem('watchtowerx_theme_preference');
        theme = stored ? JSON.parse(stored) : null;
    } catch (error) {
        console.warn('Failed to load theme from localStorage:', error);
    }
    
    // Fall back to page props if no localStorage preference
    if (!theme) {
        const themeProps = props?.initialPage?.props?.theme;
        theme = themeProps?.current || themeProps?.default || 'grey';
    }
    
    const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    
    // Resolve auto theme
    const resolvedTheme = theme === 'auto' 
        ? (systemPrefersDark ? 'dark' : 'light') 
        : theme;
    
    // Remove all theme classes
    document.documentElement.classList.remove('theme-dark', 'theme-light', 'theme-grey', 'dark');
    
    // Add current theme classes
    document.documentElement.classList.add(`theme-${resolvedTheme}`);
    document.documentElement.setAttribute('data-theme', resolvedTheme);
    
    // Add dark class for Tailwind
    if (resolvedTheme === 'dark') {
        document.documentElement.classList.add('dark');
    }
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
    setup({ el, App, props, plugin }) {
        // Apply theme before mounting
        applyInitialTheme(props);
        
        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: '#4B5563',
    },
});

// After a failed submit, take keyboard and screen-reader users to the first
// invalid field (InputError marks fields aria-invalid once the errors render),
// instead of leaving focus on the submit button with the problem out of view.
router.on('error', () => {
    setTimeout(() => document.querySelector('[aria-invalid="true"]')?.focus(), 0);
});
