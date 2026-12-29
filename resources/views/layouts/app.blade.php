<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $theme['app_name'] ?? 'Relay' }}</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>

    @if(($broadcasting['enabled'] ?? true) && config('broadcasting.connections.reverb.key'))
        <script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.17.1/dist/echo.iife.js"></script>
    @endif

    <style>
        :root {
            --relay-primary: {{ $theme['primary_color'] ?? '#4f46e5' }};
            --relay-sidebar-bg: {{ $theme['sidebar_bg'] ?? '#111827' }};
            --relay-sidebar-text: {{ $theme['sidebar_text'] ?? '#f9fafb' }};
            --relay-accent: {{ $theme['accent_color'] ?? '#6366f1' }};
        }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="h-full bg-slate-50 text-slate-900 antialiased overflow-hidden">
    @yield('content')
</body>
</html>
