# Relay

Relay is a standalone, integration-ready team chat package for Laravel applications. It provides public and private channels, role/department/user permissions, announcement channels, and 1-to-1 direct messages with a full-screen Slack-style UI.

Relay does not include its own login system or user table. It plugs into your existing Laravel application and uses your current authentication, sessions, and users.

## Features

* Public and private channels
* Granular channel permissions by Role, Department, or specific User (view and post control)
* Announcement channels (`admins_only` or `selected` posting policies)
* 1-to-1 Direct Messages with user search
* Unread message counts and read tracking
* Real-time message delivery with Laravel Reverb (with automatic live fallback sync if WebSockets are unavailable)
* Themeable UI driven by `config/relay.php`

## Requirements

Before installing Relay, make sure your Laravel application has:

* PHP 8.3 or higher
* Laravel 12 or 13
* Working user authentication (`auth` middleware and a session-based `User` model with an integer primary key)
* Optional: `Role` and `Department` models if you want role-based or department-based channel permissions
* Optional: Laravel Reverb for instant WebSocket message delivery

## Installation

1. Install the package via Composer:

```bash
composer require abdu1hanan/relay
```

2. Publish the configuration file:

```bash
php artisan vendor:publish --tag=relay-config
```

3. Run the database migrations:

```bash
php artisan migrate
```

## Configuration

Open `config/relay.php` in your application to connect Relay to your users and branding.

### 1. Routes and Middleware

```php
'route_prefix' => env('RELAY_PREFIX', 'relay'),
'middleware' => ['web', 'auth'],
```

Add any extra host middleware you need (for example, `'verified'` or `'account.approved'`).

### 2. Host Models and Columns

Point Relay to your existing models and column names:

```php
'user_model' => App\Models\User::class,
'department_model' => App\Models\Department::class,
'role_model' => App\Models\Role::class,

'user_columns' => [
    'name' => 'name',
    'email' => 'email',
    'avatar' => null,
    'role_id' => 'role_id',
    'department_id' => 'department_id',
],
```

If your app does not use roles or departments, you can leave those models missing or set them to `null` and Relay will skip them safely.

### 3. Access and Admin Rules

Control who can open Relay and who can create, edit, archive, and manage channel permissions:

```php
'can_access' => fn ($user): bool => (bool) $user->is_active,
'is_admin' => fn ($user): bool => (bool) $user->is_admin,
```

Each option accepts `null`, a Closure, or an invokable class name (such as `App\Support\RelayAccess::class`). When `can_access` is `null`, any authenticated user is allowed. When `is_admin` is `null`, no user has admin channel controls.

### 4. Theme and Branding

Customize the workspace name and colors without editing package views:

```php
'theme' => [
    'app_name' => env('RELAY_NAME', 'Relay'),
    'primary_color' => env('RELAY_PRIMARY_COLOR', '#4f46e5'),
    'sidebar_bg' => env('RELAY_SIDEBAR_BG', '#111827'),
    'sidebar_text' => env('RELAY_SIDEBAR_TEXT', '#f9fafb'),
    'accent_color' => env('RELAY_ACCENT_COLOR', '#6366f1'),
],
```

## Real-Time Messaging (Laravel Reverb)

For instant WebSocket delivery:

1. Set up broadcasting in your Laravel app:

```bash
php artisan install:broadcasting
```

2. Ensure `BROADCAST_CONNECTION=reverb` and your `REVERB_*` variables are set in `.env`.
3. Start the Reverb server:

```bash
php artisan reverb:start
```

If Reverb is not running or WebSockets are blocked by browser mixed-content rules, Relay automatically falls back to a 3-second live sync so messages still appear without reloading.

## Linking From Your App

Because Relay renders its own full-screen workspace, link to it from your app navigation (for example in a new tab):

```html
<a href="{{ route('relay.index') }}" target="_blank" rel="noopener">
    Team Chat
</a>
```

## Testing

To run the package test suite locally:

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
