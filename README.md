# Relay

Standalone, portable, integration-ready Slack-style internal messaging package for Laravel applications.

Relay has **no built-in login or user table**—it integrates directly into any host Laravel application using the host's existing authentication, sessions, users, roles, and departments.

## Features
- **Public & Private Channels** with granular Role, Department, and User permissions (`can_view`, `can_post`)
- **Announcement / Read-Only Channels** (`admins_only` or `selected` posting policies)
- **1-to-1 Direct Messages** between eligible users
- **Real-Time Delivery** via Laravel Reverb + Echo (`routes/channels.php` private channel authorization)
- **Themeable Standalone UI** (Slack-style 2-column Blade + Tailwind + Alpine.js workspace)

## Installation

1. Require the package via Composer:
   ```bash
   composer require beetleops/relay
   ```

2. Publish the configuration file:
   ```bash
   php artisan vendor:publish --tag=relay-config
   ```

3. Run the database migrations:
   ```bash
   php artisan migrate
   ```

## Configuration (`config/relay.php`)

Customize how Relay connects to your host application:

```php
return [
    'route_prefix' => env('RELAY_PREFIX', 'relay'),
    'middleware' => ['web', 'auth'],

    'user_model' => App\Models\User::class,
    'department_model' => App\Models\Department::class,
    'role_model' => App\Models\Role::class,

    'can_access' => fn ($user) => ! $user->isGuest() && $user->isApproved(),
    'is_admin' => fn ($user) => $user->isSuperAdmin(),

    'theme' => [
        'app_name' => env('RELAY_NAME', 'Orbi Relay'),
        'primary_color' => '#4f46e5',
        'sidebar_bg' => '#111827',
        'sidebar_text' => '#f9fafb',
        'accent_color' => '#6366f1',
    ],
];
```

## Real-Time Setup (Laravel Reverb)

1. Install and configure `laravel/reverb` in your host Laravel app (`php artisan install:broadcasting`).
2. Ensure `BROADCAST_CONNECTION=reverb` and `REVERB_*` keys are set in `.env`.
3. Start the Reverb server alongside your app:
   ```bash
   php artisan reverb:start
   ```

## Testing

```bash
composer install
vendor/bin/phpunit
```
