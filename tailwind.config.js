import defaultTheme from 'tailwindcss/defaultTheme';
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
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                primary: {
                    DEFAULT: '#6ee7b7',
                    light: '#a7f3d0',
                    dark: '#10b981',
                },
            },
        },
    },

    plugins: [forms],
};
