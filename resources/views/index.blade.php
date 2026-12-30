@extends('relay::layouts.app')

@section('content')
<div
    x-data="relayApp()"
    x-init="init()"
    class="flex h-screen w-screen overflow-hidden"
>
    <!-- Mobile sidebar backdrop -->
    <div
        x-show="sidebarOpen"
        x-cloak
        @click="sidebarOpen = false"
        class="fixed inset-0 z-20 bg-black/50 lg:hidden"
    ></div>

    <!-- Left Sidebar -->
    <aside
        :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
        style="background-color: var(--relay-sidebar-bg); color: var(--relay-sidebar-text);"
        class="fixed inset-y-0 left-0 z-30 flex w-72 flex-col transition-transform duration-200 lg:static lg:shrink-0"
    >
        <!-- Workspace Header -->
        <div class="flex h-14 items-center justify-between border-b border-white/10 px-4">
            <div class="flex items-center gap-2.5 min-w-0">
                <div
                    style="background-color: var(--relay-primary);"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-sm font-bold text-white shadow-sm"
                >
                    {{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}
                </div>
                <span class="truncate text-base font-semibold tracking-tight">
                    {{ $theme['app_name'] ?? 'Relay' }}
                </span>
            </div>
            <button
                @click="sidebarOpen = false"
                class="rounded p-1 text-white/60 hover:bg-white/10 hover:text-white lg:hidden"
                aria-label="Close sidebar"
            >
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <!-- Channels & DMs List -->
        <div class="flex-1 overflow-y-auto px-3 py-4 space-y-6">
            <!-- Channels Section -->
            <div>
                <div class="mb-1.5 flex items-center justify-between px-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-white/50">Channels</span>
                    <template x-if="currentUser.is_admin">
                        <button
                            @click="openCreateChannelModal()"
                            class="rounded p-0.5 text-white/60 hover:bg-white/10 hover:text-white"
                            title="Create Channel"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                            </svg>
                        </button>
                    </template>
                </div>

                <div class="space-y-0.5">
                    <template x-for="channel in channels" :key="'ch-' + channel.id">
                        <button
                            @click="selectChannel(channel)"
                            :class="activeType === 'channel' && activeId === channel.id ? 'bg-white/15 text-white font-medium' : 'text-white/75 hover:bg-white/10 hover:text-white'"
                            class="flex w-full items-center justify-between rounded-md px-2.5 py-1.5 text-left text-sm transition"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <template x-if="channel.visibility === 'private'">
                                    <svg class="h-3.5 w-3.5 shrink-0 opacity-75" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                    </svg>
                                </template>
                                <template x-if="channel.visibility !== 'private'">
                                    <span class="shrink-0 font-mono text-sm opacity-75">#</span>
                                </template>
                                <span class="truncate" x-text="channel.name"></span>
                            </span>
                            <span
                                x-show="channel.unread_count > 0"
                                style="background-color: var(--relay-accent);"
                                class="ml-2 shrink-0 rounded-full px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white"
                                x-text="channel.unread_count"
                            ></span>
                        </button>
                    </template>

                    <div x-show="channels.length === 0" class="px-2.5 py-2 text-xs text-white/40">
                        No channels available
                    </div>
                </div>
            </div>

            <!-- Direct Messages Section -->
            <div>
                <div class="mb-1.5 flex items-center justify-between px-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-white/50">Direct Messages</span>
                    <button
                        @click="openNewDmModal()"
                        class="rounded p-0.5 text-white/60 hover:bg-white/10 hover:text-white"
                        title="New Direct Message"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                    </button>
                </div>

                <div class="space-y-0.5">
                    <template x-for="dm in conversations" :key="'dm-' + dm.id">
                        <button
                            @click="selectDm(dm)"
                            :class="activeType === 'dm' && activeId === dm.id ? 'bg-white/15 text-white font-medium' : 'text-white/75 hover:bg-white/10 hover:text-white'"
                            class="flex w-full items-center justify-between rounded-md px-2.5 py-1.5 text-left text-sm transition"
                        >
                            <span class="flex items-center gap-2 min-w-0">
                                <span
                                    class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white/15 text-[10px] font-semibold text-white"
                                    x-text="dm.other_user.initials"
                                ></span>
                                <span class="truncate" x-text="dm.other_user.name"></span>
                            </span>
                            <span
                                x-show="dm.unread_count > 0"
                                style="background-color: var(--relay-accent);"
                                class="ml-2 shrink-0 rounded-full px-1.5 py-0.5 text-[11px] font-semibold leading-none text-white"
                                x-text="dm.unread_count"
                            ></span>
                        </button>
                    </template>

                    <div x-show="conversations.length === 0" class="px-2.5 py-2 text-xs text-white/40">
                        No conversations yet
                    </div>
                </div>
            </div>
        </div>

        <!-- Current User Footer -->
        <div class="flex items-center gap-2.5 border-t border-white/10 px-4 py-3">
            <div
                style="background-color: var(--relay-primary);"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                x-text="currentUser.initials"
            ></div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium" x-text="currentUser.name"></p>
                <p class="truncate text-xs text-white/50" x-text="currentUser.is_admin ? 'Admin' : 'Member'"></p>
            </div>
        </div>
    </aside>

    <!-- Main Chat Area -->
    <main class="flex flex-1 flex-col bg-white min-w-0">
        <!-- Top Header -->
        <header class="flex h-14 shrink-0 items-center justify-between border-b border-slate-200 px-4 lg:px-6">
            <div class="flex items-center gap-3 min-w-0">
                <button
                    @click="sidebarOpen = true"
                    class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 lg:hidden"
                    aria-label="Open sidebar"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                <template x-if="activeItem">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h1 class="truncate text-base font-semibold text-slate-900" x-text="activeTitle()"></h1>
                            <template x-if="activeType === 'channel' && activeItem.post_policy === 'admins_only'">
                                <span class="rounded bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                    Announcements
                                </span>
                            </template>
                        </div>
                        <p
                            x-show="activeType === 'channel' && activeItem.description"
                            class="truncate text-xs text-slate-500"
                            x-text="activeItem.description"
                        ></p>
                    </div>
                </template>

                <template x-if="!activeItem">
                    <h1 class="text-base font-semibold text-slate-900">{{ $theme['app_name'] ?? 'Relay' }}</h1>
                </template>
            </div>

            <div class="flex items-center gap-2">
                <template x-if="currentUser.is_admin && activeType === 'channel' && activeItem">
                    <button
                        @click="openEditChannelModal(activeItem)"
                        class="inline-flex items-center gap-1.5 rounded-md border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <svg class="h-4 w-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Channel Settings
                    </button>
                </template>
            </div>
        </header>

        <!-- Empty State -->
        <div x-show="!activeItem" class="flex flex-1 flex-col items-center justify-center p-8 text-center">
            <div
                style="background-color: var(--relay-primary);"
                class="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl text-2xl font-bold text-white shadow"
            >
                {{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}
            </div>
            <h2 class="text-lg font-semibold text-slate-900">Welcome to {{ $theme['app_name'] ?? 'Relay' }}</h2>
            <p class="mt-1 max-w-sm text-sm text-slate-500">
                Select a channel or start a direct message from the sidebar to begin chatting.
            </p>
        </div>

        <!-- Message Feed -->
        <div
            x-show="activeItem"
            x-ref="messageFeed"
            class="flex-1 overflow-y-auto px-4 py-4 lg:px-6 space-y-4"
        >
            <div x-show="loadingMessages" class="py-8 text-center text-sm text-slate-400">
                Loading messages...
            </div>

            <div x-show="!loadingMessages && messages.length === 0" class="py-12 text-center text-sm text-slate-400">
                No messages yet. Say hello!
            </div>

            <template x-for="msg in messages" :key="'msg-' + msg.id">
                <div class="group flex items-start gap-3">
                    <div
                        style="background-color: var(--relay-primary);"
                        class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-xs font-semibold text-white"
                        x-text="msg.sender.initials"
                    ></div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline gap-2">
                            <span class="text-sm font-semibold text-slate-900" x-text="msg.sender.name"></span>
                            <span class="text-xs text-slate-400" x-text="msg.created_at_human"></span>
                        </div>
                        <div class="mt-0.5 whitespace-pre-wrap break-words text-sm leading-relaxed text-slate-700" x-text="msg.body"></div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Message Composer -->
        <div x-show="activeItem" class="shrink-0 border-t border-slate-200 bg-white px-4 py-3 lg:px-6">
            <template x-if="activeType === 'channel' && activeItem && !activeItem.can_post">
                <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-center text-sm text-slate-500">
                    This channel is read-only. Only authorized posters can send messages here.
                </div>
            </template>

            <template x-if="activeType === 'dm' || (activeType === 'channel' && activeItem && activeItem.can_post)">
                <form @submit.prevent="sendMessage()" class="flex items-end gap-2">
                    <textarea
                        x-model="draft"
                        @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                        rows="1"
                        placeholder="Write a message... (Enter to send, Shift+Enter for new line)"
                        class="max-h-40 min-h-[42px] flex-1 resize-none rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm text-slate-900 placeholder-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                    ></textarea>
                    <button
                        type="submit"
                        :disabled="sending || !draft.trim()"
                        style="background-color: var(--relay-primary);"
                        class="inline-flex h-[42px] shrink-0 items-center justify-center rounded-lg px-4 text-sm font-medium text-white shadow-sm transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Send
                    </button>
                </form>
            </template>
        </div>
    </main>

    <!-- New DM Modal -->
    <div
        x-show="showNewDmModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
        <div @click.away="showNewDmModal = false" class="w-full max-w-md rounded-xl bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                <h3 class="text-base font-semibold text-slate-900">New Direct Message</h3>
                <button @click="showNewDmModal = false" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="p-5">
                <input
                    type="text"
                    x-model="userSearch"
                    @input.debounce.250ms="searchUsers()"
                    placeholder="Search people by name or email..."
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                />
                <div class="mt-3 max-h-64 divide-y divide-slate-100 overflow-y-auto">
                    <template x-for="u in userResults" :key="'u-' + u.id">
                        <button
                            @click="startDmWith(u)"
                            class="flex w-full items-center gap-3 px-2 py-2.5 text-left hover:bg-slate-50 rounded-md"
                        >
                            <span
                                style="background-color: var(--relay-primary);"
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                                x-text="u.initials"
                            ></span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900" x-text="u.name"></p>
                                <p class="truncate text-xs text-slate-500" x-text="u.email || ''"></p>
                            </div>
                        </button>
                    </template>
                    <div x-show="userResults.length === 0" class="py-6 text-center text-xs text-slate-400">
                        No matching users found.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create / Edit Channel Modal (Admin) -->
    <div
        x-show="showChannelModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
    >
        <div @click.away="showChannelModal = false" class="w-full max-w-lg rounded-xl bg-white shadow-xl max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                <h3 class="text-base font-semibold text-slate-900" x-text="channelForm.id ? 'Channel Settings' : 'Create Channel'"></h3>
                <button @click="showChannelModal = false" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form @submit.prevent="saveChannel()" class="flex-1 overflow-y-auto p-5 space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Name</label>
                    <input
                        type="text"
                        required
                        x-model="channelForm.name"
                        placeholder="e.g. announcements, engineering"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Description</label>
                    <input
                        type="text"
                        x-model="channelForm.description"
                        placeholder="What is this channel about?"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Visibility</label>
                        <select x-model="channelForm.visibility" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="public">Public (Everyone)</option>
                            <option value="private">Private (Permissions)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-600">Who Can Post</label>
                        <select x-model="channelForm.post_policy" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="all_members">All Members</option>
                            <option value="admins_only">Admins Only</option>
                            <option value="selected">Selected Permissions</option>
                        </select>
                    </div>
                </div>

                <!-- Granular Permissions -->
                <div x-show="channelForm.visibility === 'private' || channelForm.post_policy === 'selected'" class="border-t border-slate-200 pt-4">
                    <div class="flex items-center justify-between mb-2">
                        <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">Access &amp; Posting Permissions</span>
                        <button type="button" @click="addPermissionRow()" class="text-xs font-medium text-indigo-600 hover:underline">
                            + Add Rule
                        </button>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(perm, idx) in channelForm.permissions" :key="'perm-' + idx">
                            <div class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 p-2">
                                <select x-model="perm.target_type" class="rounded border border-slate-300 bg-white px-2 py-1 text-xs">
                                    <option value="role">Role</option>
                                    <option value="department">Department</option>
                                    <option value="user">User</option>
                                </select>

                                <select x-model.number="perm.target_id" class="flex-1 rounded border border-slate-300 bg-white px-2 py-1 text-xs">
                                    <option value="">Select...</option>
                                    <template x-if="perm.target_type === 'role'">
                                        <template x-for="r in roles" :key="'r-' + r.id">
                                            <option :value="r.id" x-text="r.name"></option>
                                        </template>
                                    </template>
                                    <template x-if="perm.target_type === 'department'">
                                        <template x-for="d in departments" :key="'d-' + d.id">
                                            <option :value="d.id" x-text="d.name"></option>
                                        </template>
                                    </template>
                                    <template x-if="perm.target_type === 'user'">
                                        <template x-for="u in allUsers" :key="'au-' + u.id">
                                            <option :value="u.id" x-text="u.name"></option>
                                        </template>
                                    </template>
                                </select>

                                <label class="flex items-center gap-1 text-xs text-slate-700">
                                    <input type="checkbox" x-model="perm.can_view" /> View
                                </label>
                                <label class="flex items-center gap-1 text-xs text-slate-700">
                                    <input type="checkbox" x-model="perm.can_post" /> Post
                                </label>

                                <button type="button" @click="channelForm.permissions.splice(idx, 1)" class="text-xs text-red-500 hover:text-red-700">
                                    &times;
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-200 pt-4">
                    <button
                        x-show="channelForm.id"
                        type="button"
                        @click="archiveChannel(channelForm.id)"
                        class="text-xs font-medium text-red-600 hover:underline"
                    >
                        Archive Channel
                    </button>
                    <div class="ml-auto flex items-center gap-2">
                        <button type="button" @click="showChannelModal = false" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            style="background-color: var(--relay-primary);"
                            class="rounded-lg px-4 py-2 text-sm font-medium text-white hover:opacity-90"
                        >
                            Save
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function relayApp() {
    const initial = @json($bootstrap);
    const roles = @json($roles);
    const departments = @json($departments);
    const baseUrl = @json(rtrim(route('relay.index'), '/'));
    const broadcastConfig = @json($broadcasting);
    const reverbKey = @json(config('broadcasting.connections.reverb.key'));
    const reverbHost = @json(config('broadcasting.connections.reverb.options.host'));
    const reverbPort = @json(config('broadcasting.connections.reverb.options.port'));
    const reverbScheme = @json(config('broadcasting.connections.reverb.options.scheme'));

    return {
        currentUser: initial.current_user,
        channels: initial.channels || [],
        conversations: initial.conversations || [],
        roles: roles || [],
        departments: departments || [],
        allUsers: [],
        sidebarOpen: false,

        activeType: null, // 'channel' | 'dm'
        activeId: null,
        activeItem: null,
        messages: [],
        loadingMessages: false,
        draft: '',
        sending: false,

        showNewDmModal: false,
        userSearch: '',
        userResults: [],

        showChannelModal: false,
        channelForm: {
            id: null,
            name: '',
            description: '',
            visibility: 'public',
            post_policy: 'all_members',
            permissions: [],
        },

        echo: null,
        echoConnected: false,
        subscribedChannels: new Set(),

        init() {
            this.initEcho();

            if (this.channels.length > 0) {
                this.selectChannel(this.channels[0]);
            } else if (this.conversations.length > 0) {
                this.selectDm(this.conversations[0]);
            }

            this.subscribeAll();
            this.startLiveSync();
        },

        initEcho() {
            if (!broadcastConfig.enabled || !reverbKey || typeof Echo === 'undefined' || typeof Pusher === 'undefined') {
                return;
            }

            const useTLS = (reverbScheme || 'https') === 'https';
            if (window.location.protocol === 'https:' && !useTLS) {
                console.warn('[Relay] Page is HTTPS but REVERB_SCHEME is http. Browser may block ws:// mixed content; using fallback live sync.');
            }

            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            window.Pusher = Pusher;
            this.echo = new Echo({
                broadcaster: 'reverb',
                key: reverbKey,
                wsHost: reverbHost || window.location.hostname,
                wsPort: reverbPort || 8080,
                wssPort: reverbPort || 443,
                forceTLS: useTLS,
                enabledTransports: ['ws', 'wss'],
                authEndpoint: '/broadcasting/auth',
                auth: {
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                },
            });

            if (this.echo?.connector?.pusher?.connection) {
                this.echo.connector.pusher.connection.bind('state_change', (states) => {
                    this.echoConnected = states.current === 'connected';
                });
            }
        },

        startLiveSync() {
            setInterval(async () => {
                if (document.hidden) return;

                try {
                    const data = await this.fetchJson(`${baseUrl}/bootstrap`, {}, true);
                    this.mergeBootstrap(data);

                    if (!this.echoConnected && this.activeItem) {
                        await this.silentRefreshActiveMessages();
                    }
                } catch (_) {
                    // Ignore transient polling errors
                }
            }, 3000);
        },

        mergeBootstrap(data) {
            if (Array.isArray(data.channels)) {
                this.channels = data.channels;
                if (this.activeType === 'channel') {
                    const found = this.channels.find((c) => c.id === this.activeId);
                    if (found) this.activeItem = found;
                }
            }
            if (Array.isArray(data.conversations)) {
                this.conversations = data.conversations;
                if (this.activeType === 'dm') {
                    const found = this.conversations.find((d) => d.id === this.activeId);
                    if (found) this.activeItem = found;
                }
            }
            this.subscribeAll();
        },

        async silentRefreshActiveMessages() {
            if (!this.activeItem) return;
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages`
                : `${baseUrl}/dms/${this.activeId}/messages`;
            const data = await this.fetchJson(url, {}, true);
            const incoming = data.messages || [];
            if (incoming.length === 0) return;

            const existingIds = new Set(this.messages.map((m) => m.id));
            let added = false;
            for (const msg of incoming) {
                if (!existingIds.has(msg.id)) {
                    this.messages.push(msg);
                    added = true;
                }
            }
            if (added) {
                this.scrollToBottom();
            }
        },

        subscribeAll() {
            if (!this.echo) return;
            const prefix = broadcastConfig.channel_prefix || 'relay';

            this.channels.forEach((ch) => {
                const name = `${prefix}.channel.${ch.id}`;
                if (this.subscribedChannels.has(name)) return;
                this.subscribedChannels.add(name);
                this.echo.private(name).listen('.message.sent', (e) => {
                    this.handleIncomingMessage('channel', ch.id, e.message);
                });
            });

            this.conversations.forEach((dm) => {
                const name = `${prefix}.dm.${dm.id}`;
                if (this.subscribedChannels.has(name)) return;
                this.subscribedChannels.add(name);
                this.echo.private(name).listen('.message.sent', (e) => {
                    this.handleIncomingMessage('dm', dm.id, e.message);
                });
            });
        },

        handleIncomingMessage(type, targetId, message) {
            if (this.activeType === type && this.activeId === targetId) {
                if (!this.messages.some((m) => m.id === message.id)) {
                    this.messages.push(message);
                    this.scrollToBottom();
                }
                const readUrl = type === 'channel'
                    ? `${baseUrl}/channels/${targetId}/read`
                    : `${baseUrl}/dms/${targetId}/read`;
                this.fetchJson(readUrl, { method: 'POST' });
            } else {
                const list = type === 'channel' ? this.channels : this.conversations;
                const item = list.find((i) => i.id === targetId);
                if (item) {
                    item.unread_count = (item.unread_count || 0) + 1;
                }
            }
        },

        activeTitle() {
            if (!this.activeItem) return '';
            if (this.activeType === 'channel') {
                return (this.activeItem.visibility === 'private' ? '' : '# ') + this.activeItem.name;
            }
            return this.activeItem.other_user?.name || 'Direct Message';
        },

        async selectChannel(channel) {
            this.activeType = 'channel';
            this.activeId = channel.id;
            this.activeItem = channel;
            this.sidebarOpen = false;
            channel.unread_count = 0;

            await this.loadMessages(`${baseUrl}/channels/${channel.id}/messages`);
        },

        async selectDm(dm) {
            this.activeType = 'dm';
            this.activeId = dm.id;
            this.activeItem = dm;
            this.sidebarOpen = false;
            dm.unread_count = 0;

            await this.loadMessages(`${baseUrl}/dms/${dm.id}/messages`);
        },

        async loadMessages(url) {
            this.loadingMessages = true;
            this.messages = [];
            try {
                const data = await this.fetchJson(url);
                this.messages = data.messages || [];
                if (this.activeType === 'channel' && typeof data.can_post === 'boolean') {
                    this.activeItem.can_post = data.can_post;
                }
                this.scrollToBottom();
            } finally {
                this.loadingMessages = false;
            }
        },

        async sendMessage() {
            const body = this.draft.trim();
            if (!body || !this.activeItem || this.sending) return;

            this.sending = true;
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages`
                : `${baseUrl}/dms/${this.activeId}/messages`;

            try {
                const data = await this.fetchJson(url, {
                    method: 'POST',
                    body: JSON.stringify({ body }),
                });
                if (data.message && !this.messages.some((m) => m.id === data.message.id)) {
                    this.messages.push(data.message);
                }
                this.draft = '';
                this.scrollToBottom();
            } finally {
                this.sending = false;
            }
        },

        async openNewDmModal() {
            this.showNewDmModal = true;
            this.userSearch = '';
            await this.searchUsers();
        },

        async searchUsers() {
            const q = encodeURIComponent(this.userSearch || '');
            const data = await this.fetchJson(`${baseUrl}/users?q=${q}`);
            this.userResults = data.users || [];
        },

        async startDmWith(user) {
            const data = await this.fetchJson(`${baseUrl}/dms`, {
                method: 'POST',
                body: JSON.stringify({ user_id: user.id }),
            });
            this.showNewDmModal = false;

            let dm = this.conversations.find((c) => c.id === data.conversation.id);
            if (!dm) {
                dm = data.conversation;
                this.conversations.unshift(dm);
                this.subscribeAll();
            }
            await this.selectDm(dm);
        },

        async openCreateChannelModal() {
            await this.ensureAllUsersLoaded();
            this.channelForm = {
                id: null,
                name: '',
                description: '',
                visibility: 'public',
                post_policy: 'all_members',
                permissions: [],
            };
            this.showChannelModal = true;
        },

        async openEditChannelModal(channel) {
            await this.ensureAllUsersLoaded();
            this.channelForm = {
                id: channel.id,
                name: channel.name,
                description: channel.description || '',
                visibility: channel.visibility,
                post_policy: channel.post_policy,
                permissions: JSON.parse(JSON.stringify(channel.permissions || [])),
            };
            this.showChannelModal = true;
        },

        async ensureAllUsersLoaded() {
            if (this.allUsers.length > 0) return;
            const data = await this.fetchJson(`${baseUrl}/users`);
            this.allUsers = data.users || [];
        },

        addPermissionRow() {
            this.channelForm.permissions.push({
                target_type: 'role',
                target_id: '',
                can_view: true,
                can_post: true,
            });
        },

        async saveChannel() {
            const isEdit = Boolean(this.channelForm.id);
            const payload = {
                name: this.channelForm.name,
                description: this.channelForm.description,
                visibility: this.channelForm.visibility,
                post_policy: this.channelForm.post_policy,
                permissions: this.channelForm.permissions.filter((p) => p.target_id),
            };

            if (isEdit) {
                await this.fetchJson(`${baseUrl}/admin/channels/${this.channelForm.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify(payload),
                });
                const updated = await this.fetchJson(`${baseUrl}/admin/channels/${this.channelForm.id}/permissions`, {
                    method: 'PUT',
                    body: JSON.stringify({ permissions: payload.permissions }),
                });
                const idx = this.channels.findIndex((c) => c.id === updated.channel.id);
                if (idx !== -1) {
                    this.channels[idx] = updated.channel;
                    if (this.activeType === 'channel' && this.activeId === updated.channel.id) {
                        this.activeItem = updated.channel;
                    }
                }
            } else {
                const created = await this.fetchJson(`${baseUrl}/admin/channels`, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                this.channels.push(created.channel);
                this.subscribeAll();
                await this.selectChannel(created.channel);
            }

            this.showChannelModal = false;
        },

        async archiveChannel(channelId) {
            await this.fetchJson(`${baseUrl}/admin/channels/${channelId}/archive`, {
                method: 'POST',
            });
            this.channels = this.channels.filter((c) => c.id !== channelId);
            if (this.activeType === 'channel' && this.activeId === channelId) {
                this.activeItem = null;
                this.activeId = null;
                this.activeType = null;
                this.messages = [];
            }
            this.showChannelModal = false;
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const el = this.$refs.messageFeed;
                if (el) {
                    el.scrollTop = el.scrollHeight;
                }
            });
        },

        async fetchJson(url, options = {}, silent = false) {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf || '',
                    ...(options.headers || {}),
                },
                ...options,
            });
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                if (!silent) {
                    alert(err.message || `Request failed (${res.status})`);
                }
                throw new Error(err.message || 'Request failed');
            }
            return res.json();
        },
    };
}
</script>
@endsection
