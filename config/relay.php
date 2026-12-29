<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Route & Middleware Configuration
    |--------------------------------------------------------------------------
    | Customize the URL prefix and middleware stack applied to all Relay routes.
    | Host applications handle authentication and sessions; Relay assumes an
    | authenticated user is present via the configured middleware.
    */
    'route_prefix' => env('RELAY_PREFIX', 'relay'),

    'middleware' => ['web', 'auth'],

    /*
    |--------------------------------------------------------------------------
    | Host Application Models & Column Mapping
    |--------------------------------------------------------------------------
    | Allows Relay to integrate seamlessly with any Laravel app's existing
    | users, departments, and roles without duplicating or syncing tables.
    */
    'user_model' => 'App\\Models\\User',
    'department_model' => 'App\\Models\\Department',
    'role_model' => 'App\\Models\\Role',

    'user_columns' => [
        'name' => 'name',
        'email' => 'email',
        'avatar' => null,
        'role_id' => 'role_id',
        'department_id' => 'department_id',
    ],

    'department_columns' => [
        'name' => 'name',
    ],

    'role_columns' => [
        'name' => 'name',
    ],

    /*
    |--------------------------------------------------------------------------
    | Access & Admin Callbacks
    |--------------------------------------------------------------------------
    | Define which users can access Relay and which users have channel
    | management privileges (create/edit/archive channels, manage permissions).
    |
    | Each option accepts:
    | - null (can_access allows any authenticated user; is_admin returns false)
    | - a Closure: fn ($user): bool => ...
    | - an invokable class name: App\Support\RelayAccess::class
    */
    'can_access' => null,
    'is_admin' => null,

    /*
    |--------------------------------------------------------------------------
    | Real-Time Broadcasting (Laravel Reverb / Echo)
    |--------------------------------------------------------------------------
    */
    'broadcasting' => [
        'enabled' => env('RELAY_BROADCASTING', true),
        'channel_prefix' => 'relay',
    ],

    /*
    |--------------------------------------------------------------------------
    | Theme & Branding
    |--------------------------------------------------------------------------
    | Host apps can override these values to match their product branding
    | (e.g. "Orbi Relay", "Workforce OS Relay") without editing package views.
    */
    'theme' => [
        'app_name' => env('RELAY_NAME', 'Relay'),
        'primary_color' => env('RELAY_PRIMARY_COLOR', '#4f46e5'),
        'sidebar_bg' => env('RELAY_SIDEBAR_BG', '#111827'),
        'sidebar_text' => env('RELAY_SIDEBAR_TEXT', '#f9fafb'),
        'accent_color' => env('RELAY_ACCENT_COLOR', '#6366f1'),
    ],
];
