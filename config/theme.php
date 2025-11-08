<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Theme
    |--------------------------------------------------------------------------
    |
    | This option controls the default theme that will be used for users
    | who haven't set a preference. Available options: 'dark', 'light', 'grey', 'auto'
    |
    */
    'default' => env('APP_THEME', 'grey'),

    /*
    |--------------------------------------------------------------------------
    | Available Themes
    |--------------------------------------------------------------------------
    |
    | Define all available themes with their configuration.
    | Each theme includes color palettes and styling information.
    |
    */
    'themes' => [
        'dark' => [
            'name' => 'Dark Theme',
            'description' => 'Dark mode optimized for low-light environments',
            'colors' => [
                'background' => [
                    'primary' => 'linear-gradient(180deg, #071021 0%, #071829 100%)',
                    'secondary' => 'rgba(11, 18, 32, 0.95)',
                    'card' => 'rgba(11, 18, 32, 0.8)',
                ],
                'text' => [
                    'primary' => '#e6eef6',
                    'secondary' => '#9aa4b2',
                    'accent' => '#6ee7b7',
                ],
                'border' => 'rgba(255, 255, 255, 0.1)',
            ],
        ],

        'light' => [
            'name' => 'Light Theme',
            'description' => 'Light mode optimized for bright environments',
            'colors' => [
                'background' => [
                    'primary' => 'linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%)',
                    'secondary' => 'rgba(255, 255, 255, 0.95)',
                    'card' => 'rgba(255, 255, 255, 0.9)',
                ],
                'text' => [
                    'primary' => '#1e293b',
                    'secondary' => '#64748b',
                    'accent' => '#059669',
                ],
                'border' => 'rgba(0, 0, 0, 0.1)',
            ],
        ],

        'grey' => [
            'name' => 'Grey Theme',
            'description' => 'GitHub dimmed dark theme - warmer grey tones',
            'colors' => [
                'background' => [
                    'primary' => 'linear-gradient(180deg, #22272e 0%, #1c2128 100%)',
                    'secondary' => 'rgba(34, 39, 46, 0.95)',
                    'card' => 'rgba(42, 48, 55, 0.9)',
                ],
                'text' => [
                    'primary' => '#adbac7',
                    'secondary' => '#768390',
                    'accent' => '#539bf5',
                ],
                'border' => '#444c56',
            ],
        ],

        'auto' => [
            'name' => 'Auto (System)',
            'description' => 'Automatically match your system theme preference',
            'colors' => null, // Uses system preference
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowed Themes
    |--------------------------------------------------------------------------
    |
    | List of theme keys that users can select from.
    |
    */
    'allowed' => ['dark', 'light', 'grey', 'auto'],
];
