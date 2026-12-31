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
    'can_invite' => null,

    /*
    |--------------------------------------------------------------------------
    | Presence, Profile & Notification Settings
    |--------------------------------------------------------------------------
    */
    'presence' => [
        'away_after_seconds' => (int) env('RELAY_AWAY_AFTER', 300),
        'offline_after_seconds' => (int) env('RELAY_OFFLINE_AFTER', 90),
        'heartbeat_interval_seconds' => 25,
    ],

    'profile' => [
        'avatar_disk' => env('RELAY_AVATAR_DISK', 'local'),
        'sync_to_user_model' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Workspace & Multi-Tenant Switching
    |--------------------------------------------------------------------------
    | Host apps with multi-tenant workspaces/organizations can configure
    | workspaces_resolver and switch_workspace_handler callbacks.
    */
    'workspace' => [
        'name' => env('RELAY_WORKSPACE_NAME', null),
        'domain' => env('RELAY_WORKSPACE_DOMAIN', null),
        'workspaces_resolver' => null,
        'switch_workspace_handler' => null,
    ],

    'invite_handler' => null,
    'logout_url' => env('RELAY_LOGOUT_URL', null),
    'logout_redirect' => env('RELAY_LOGOUT_REDIRECT', '/'),

    /*
    |--------------------------------------------------------------------------
    | Code Channels & Workspace App Shortcuts
    |--------------------------------------------------------------------------
    | - code_channels.can_create: null allows any authenticated Relay user who
    |   can view the origin message; pass a Closure or invokable class to restrict.
    | - apps.actions: list of registered app-action descriptors (id, app_name,
    |   label, description, icon, requires_input, input_placeholder, can_use, handler).
    | - apps.handler: fallback global handler invoked as fn($user, $message, $action, $payload).
    */
    'code_channels' => [
        'can_create' => null,
        'default_visibility' => 'public',
    ],

    'apps' => [
        'actions' => [],
        'handler' => null,
    ],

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
    | (e.g. "Team Relay", "Company Chat") without editing package views.
    */
    'theme' => [
        'app_name' => env('RELAY_NAME', 'Relay'),
        'primary_color' => env('RELAY_PRIMARY_COLOR', '#18181b'),
        'sidebar_bg' => env('RELAY_SIDEBAR_BG', '#eef1f7'),
        'sidebar_text' => env('RELAY_SIDEBAR_TEXT', '#334155'),
        'accent_color' => env('RELAY_ACCENT_COLOR', '#4f46e5'),
    ],
];
