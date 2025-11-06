import '../css/app.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Apply initial theme from page props before app mounts
function applyInitialTheme(props) {
    if (typeof window === 'undefined' || typeof document === 'undefined') return;
    
    const theme = props?.initialPage?.props?.theme?.current || 'dark';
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
    title: (title) => `${title} - ${appName}`,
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
