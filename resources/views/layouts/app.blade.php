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
            --relay-primary: {{ $theme['primary_color'] ?? '#18181b' }};
            --relay-sidebar-bg: {{ $theme['sidebar_bg'] ?? '#eef1f7' }};
            --relay-sidebar-text: {{ $theme['sidebar_text'] ?? '#334155' }};
            --relay-accent: {{ $theme['accent_color'] ?? '#4f46e5' }};
        }
        [x-cloak] { display: none !important; }

        .relay-ambient-bg {
            background-color: var(--relay-sidebar-bg);
            background-image:
                radial-gradient(at 0% 0%, rgba(255, 255, 255, 0.28) 0px, transparent 52%),
                radial-gradient(at 100% 0%, rgba(254, 226, 226, 0.22) 0px, transparent 45%),
                radial-gradient(at 100% 100%, rgba(224, 231, 255, 0.22) 0px, transparent 50%),
                radial-gradient(at 0% 100%, rgba(199, 210, 254, 0.25) 0px, transparent 52%);
        }

        .relay-scroll::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .relay-scroll::-webkit-scrollbar-track {
            background: transparent;
        }
        .relay-scroll::-webkit-scrollbar-thumb {
            background: rgba(15, 23, 42, 0.12);
            border-radius: 9999px;
        }
        .relay-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(15, 23, 42, 0.24);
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
            border-radius: 0.75rem;
        }
        .relay-message-body strong {
            color: #0f172a !important;
        }
        .relay-message-body :not(pre) > code {
            background-color: #f1f5f9 !important;
            color: #be123c !important;
            border: 1px solid rgba(203, 213, 225, 0.8);
        }
        emoji-picker.relay-emoji {
            --background: #ffffff;
            --border-color: #e2e8f0;
            --input-border-color: #cbd5e1;
            --input-font-color: #0f172a;
            --input-placeholder-color: #94a3b8;
            --category-font-color: #64748b;
            --button-hover-background: rgba(15, 23, 42, 0.06);
            --indicator-color: var(--relay-accent);
            --num-columns: 8;
            width: 320px;
            height: 360px;
            border-radius: 14px;
            box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(15, 23, 42, 0.08);
        }
    </style>
</head>
<body class="h-full relay-ambient-bg font-sans text-slate-900 antialiased overflow-hidden selection:bg-indigo-500/20 selection:text-slate-900">
    @yield('content')
</body>
</html>
