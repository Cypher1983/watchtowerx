import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    darkMode: 'class', // Enable class-based dark mode

    safelist: [
        'theme-dark',
        'theme-light',
        'theme-grey',
        // Theme utility classes
        'bg-theme-primary',
        'bg-theme-secondary',
        'bg-theme-card',
        'text-theme-primary',
        'text-theme-secondary',
        'text-theme-accent',
        'border-theme-primary',
        'border-theme-secondary',
        // Status color utilities
        'text-status-success',
        'text-status-error',
        'text-status-warning',
        'text-status-info',
        'bg-status-success',
        'bg-status-error',
        'bg-status-warning',
        'bg-status-info',
    ],

    theme: {
        extend: {
            fontFamily: {
                // Tailwind's default sans stack, inlined so the config has no tailwindcss imports.
                sans: [
                    'Figtree',
                    'ui-sans-serif', 'system-ui', 'sans-serif',
                    '"Apple Color Emoji"', '"Segoe UI Emoji"', '"Segoe UI Symbol"', '"Noto Color Emoji"',
                ],
            },
            colors: {
                // Theme tokens, so text-primary, bg-primary/20 and friends follow the
                // theme. In the dark theme they resolve to the old fixed values.
                primary: {
                    DEFAULT: 'var(--text-accent)',
                    light: 'var(--link-hover)',
                    dark: 'var(--status-success)',
                },
                status: {
                    success: 'var(--status-success)',
                    error:   'var(--status-error)',
                    warning: 'var(--status-warning)',
                    info:    'var(--status-info)',
                },
                theme: {
                    primary:   'var(--text-primary)',
                    secondary: 'var(--text-secondary)',
                    accent:    'var(--text-accent)',
                    muted:     'var(--text-muted)',
                },
            },
        },
    },

    plugins: [forms],
};
