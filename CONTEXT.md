# Standalone Integration-Ready Chat Package — Context & Build Plan

> **How to start in a new Antigravity session inside `orbi-chat`:**
> *"Read `CONTEXT.md` and let's start building Step 1."*

---

## 1. Project Vision & Goal
This repository (`beetleops/orbi-chat`) is a **standalone, generic, integration-ready Laravel chat package** (Slack-style internal messaging).

**Critical Rule — Zero Host Coupling:**
- Do **NOT** hardcode anything specific to Orbi or Workforce OS inside this package.
- This package will be integrated and themed into **two separate products**:
  1. **Orbi** (internal company hub)
  2. **Workforce OS** (enterprise production software)
- All host-specific details (app name, theme colors, route prefix, middleware, User/Department/Role models, admin check, user eligibility check) must be driven by `config/orbi-chat.php` (or clean PHP interfaces/callbacks).
- **No separate login system:** This package assumes the host Laravel app already handles authentication, sessions, and users.

---

## 2. Locked Scope & Decisions for v1
1. **Text-Only Messaging (v1):** No file/video/image attachments in v1. Keep v1 fast, clean, and reliable. *(Attachment storage via configurable private disk / S3 will be a future enhancement.)*
2. **Real-Time Transport:** **Laravel Reverb** (`laravel/reverb` + `laravel-echo` / `pusher-js`) with private WebSocket channel authorization in `routes/channels.php`.
3. **Two Messaging Modes:**
   - **Channels:** `public` or `private`, with granular **Role + Department + Specific Users** permissions (`can_view`, `can_post`) and `admins_only` announcement mode.
   - **1-to-1 Direct Messages:** Private conversations between any two eligible users in the host app.
4. **UI Architecture:**
   - Clean, modern **Slack-style 2-column full-viewport web app** (Blade + Tailwind CSS + Alpine.js).
   - **Themeable:** Use CSS variables / config values (`app_name`, primary/sidebar accent colors) so any host app (Orbi, Workforce OS, etc.) can customize the look without editing package views.
   - **No host sidebar/navbar:** Renders its own standalone full-screen workspace UI (host apps link to it via a sidebar/menu button opening in a new tab).

---

## 3. Current Repo State & Local Test Host
- **Package location:** `e:\BeetlEOPS(Internship)\Work Code\orbi-chat` (own `.git` repo)
- **Already scaffolded:**
  - `composer.json` (`beetleops/orbi-chat`, PSR-4 `BeetleOps\OrbiChat\`, auto-discovers `OrbiChatServiceProvider`)
  - `config/orbi-chat.php`
  - `src/OrbiChatServiceProvider.php`
  - `routes/web.php` & `routes/channels.php`
  - `README.md` & `.gitignore`
- **Live Test Host:**
  - `../HRMS (Development)` (branch `orbi-hub`) already has `beetleops/orbi-chat:@dev` symlinked via Composer (`vendor/beetleops/orbi-chat` -> `../orbi-chat`).
  - Edits made here in `orbi-chat` take effect immediately in the test host (`php artisan serve`, `php artisan migrate`, `php artisan reverb:start`).
  - **Remember:** Keep all code here generic; Orbi-specific theming and side-menu integration will happen in `HRMS (Development)` *after* this package is finished.

---

## 4. Database Schema to Build

Create migration `database/migrations/2026_12_29_000001_create_chat_tables.php`:

1. **`chat_channels`**
   - `id`, `name`, `slug` (unique), `description` (nullable)
   - `visibility` (`public` | `private`)
   - `post_policy` (`all_members` | `admins_only` | `selected`)
   - `created_by` (unsignedBigInteger, FK to host users table)
   - `is_archived` (boolean, default `false`)
   - `timestamps`
2. **`chat_channel_permissions`**
   - `id`, `channel_id` (FK `chat_channels` cascadeOnDelete)
   - `target_type` (`role` | `department` | `user`)
   - `target_id` (unsignedBigInteger)
   - `can_view` (boolean, default `true`)
   - `can_post` (boolean, default `true`)
   - `unique(['channel_id', 'target_type', 'target_id'])`
3. **`chat_channel_reads`**
   - `id`, `channel_id` (FK `chat_channels` cascadeOnDelete), `user_id` (unsignedBigInteger), `last_read_at` (timestamp nullable)
   - `unique(['channel_id', 'user_id'])`
4. **`chat_conversations`** (1-to-1 DMs)
   - `id`, `user_one_id` (unsignedBigInteger), `user_two_id` (unsignedBigInteger) — always stored with `user_one_id < user_two_id`
   - `last_message_at` (timestamp nullable), `timestamps`
   - `unique(['user_one_id', 'user_two_id'])`
5. **`chat_dm_reads`**
   - `id`, `conversation_id` (FK `chat_conversations` cascadeOnDelete), `user_id` (unsignedBigInteger), `last_read_at` (timestamp nullable)
   - `unique(['conversation_id', 'user_id'])`
6. **`chat_messages`**
   - `id`, `channel_id` (nullable FK `chat_channels` cascadeOnDelete), `conversation_id` (nullable FK `chat_conversations` cascadeOnDelete)
   - `sender_id` (unsignedBigInteger)
   - `body` (text)
   - `edited_at` (timestamp nullable), `timestamps`, `softDeletes`

---

## 5. Step-by-Step Build Plan

### Step 1: Config, Contracts & Host-Agnostic Helpers
- Refine `config/orbi-chat.php` so host apps can configure:
  - `route_prefix`, `middleware`
  - `user_model`, `department_model`, `role_model` (and column/relation names if needed, e.g. `role_id`, `department_id`)
  - `can_access` & `is_admin` (supports Closure or invokable class; falls back gracefully)
  - `theme` (`app_name`, `primary_color`, `sidebar_bg`, `accent_color`)
- Build `ChatAccessResolver` (or methods in `ChatService`) that uses config callbacks rather than calling Orbi-specific methods directly.

### Step 2: Migrations, Models & `ChatService`
- Create the migration above and run `php artisan migrate` from the test host.
- Models in `src/Models/`: `ChatChannel`, `ChatChannelPermission`, `ChatChannelRead`, `ChatConversation`, `ChatDmRead`, `ChatMessage`.
- `src/Services/ChatService.php`:
  - `accessibleChannels(User $user)`
  - `canViewChannel(User $user, ChatChannel $channel): bool`
  - `canPostInChannel(User $user, ChatChannel $channel): bool`
  - `getOrCreateConversation(User $a, User $b): ChatConversation`
  - `unreadCounts(User $user)` & `markAsRead(...)`

### Step 3: Real-Time Broadcasting (Laravel Reverb)
- Ensure `laravel/reverb` is installed and configured in the test host (`bootstrap/app.php` with `channels`, `.env` Reverb keys, `laravel-echo` + `pusher-js`).
- Create `src/Events/MessageSent.php` (`ShouldBroadcastNow` or `ShouldBroadcast`) broadcasting to:
  - `PrivateChannel('chat.channel.' . $message->channel_id)`
  - `PrivateChannel('chat.dm.' . $message->conversation_id)`
- Register authorization callbacks in `routes/channels.php`.

### Step 4: Controllers & JSON/Blade Routes
- `src/Http/Controllers/ChatController.php`:
  - `index()` — renders the standalone Slack-style UI
  - `channelMessages(ChatChannel $channel)` / `sendChannelMessage(...)`
  - `dmMessages(ChatConversation $conversation)` / `sendDmMessage(...)` / `startDm(Request $request)`
  - `markRead(...)` / `eligibleUsers()`
- `src/Http/Controllers/ChannelAdminController.php`:
  - `store()`, `update()`, `archive()`, `updatePermissions()` (protected by `is_admin` check)

### Step 5: Standalone Slack-Style UI (`resources/views/`)
- `resources/views/layouts/app.blade.php` — self-contained HTML shell (themeable via CSS variables from `config('orbi-chat.theme')`, Alpine.js + Tailwind, Echo listener).
- `resources/views/index.blade.php` — 2-column Slack layout:
  - **Left sidebar**: Workspace header, **Channels** (`#` public / lock private + unread badge + `+` create button for admins), **Direct Messages** (threads + unread badge + `+ New DM` user search).
  - **Main pane**: Channel/DM header (name, description, admin settings button), scrollable message feed (sender name, avatar/initials, timestamps, auto-scroll), text composer (`Enter` to send, `Shift+Enter` for newline, or read-only banner when `can_post` is false), and Admin Channel Settings modal (visibility, post policy, Role/Dept/User permissions).

### Step 6: Verification & Package Polish
- Write PHPUnit feature tests covering:
  - Public vs private channel access (`403` for unauthorized users)
  - Role, Department, and Specific User permissions
  - `admins_only` / read-only enforcement (`403` on post)
  - 1-to-1 DM canonical creation & third-party isolation (`403`)
- Update `README.md` with clear installation, Reverb setup, and `config/orbi-chat.php` integration instructions for any Laravel app (Orbi, Workforce OS, etc.).

---

## 6. Future Integration Phase (Do NOT Build Yet)
Once this package is complete and tested:
1. **In Orbi (`HRMS (Development)` on branch `orbi-hub`)**:
   - Publish `config/orbi-chat.php`, set Orbi theme/branding, and add **Orbi Chat** to `nav-admin.blade.php` & `nav-super-admin.blade.php` (opening in a new tab).
2. **In Workforce OS**:
   - `composer require beetleops/orbi-chat`, publish config, apply Workforce OS theme/branding, and link it in Workforce OS's navigation.
