<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $theme['app_name'] ?? 'Relay' }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
                    },
                },
            },
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <script type="module" src="https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js"></script>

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

        .relay-scroll::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .relay-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .relay-scroll::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.14);
            border-radius: 9999px;
        }
        .relay-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.25);
        }

        @keyframes relayFadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .relay-msg-enter {
            animation: relayFadeSlideUp 180ms cubic-bezier(0.16, 1, 0.3, 1) both;
        }
        @keyframes relayFlashRing {
            0% {
                background-color: rgba(251, 191, 36, 0.24);
                box-shadow: inset 0 0 0 2px rgba(251, 191, 36, 0.85);
            }
            70% {
                background-color: rgba(251, 191, 36, 0.14);
                box-shadow: inset 0 0 0 2px rgba(251, 191, 36, 0.55);
            }
            100% {
                background-color: transparent;
                box-shadow: inset 0 0 0 0 rgba(251, 191, 36, 0);
            }
        }
        .relay-msg-highlight {
            animation: relayFlashRing 2400ms cubic-bezier(0.16, 1, 0.3, 1) forwards;
            border-radius: 0.5rem;
        }
        emoji-picker.relay-emoji {
            --background: #1e2025;
            --border-color: rgba(255, 255, 255, 0.1);
            --input-border-color: rgba(255, 255, 255, 0.12);
            --input-font-color: #f4f4f5;
            --input-placeholder-color: #71717a;
            --category-font-color: #a1a1aa;
            --button-hover-background: rgba(255, 255, 255, 0.08);
            --indicator-color: var(--relay-primary);
            --num-columns: 8;
            width: 320px;
            height: 360px;
            border-radius: 12px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
        }
    </style>
</head>
<body class="h-full bg-[#121316] font-sans text-zinc-100 antialiased overflow-hidden selection:bg-indigo-500/30 selection:text-white">
    @yield('content')
</body>
</html>
