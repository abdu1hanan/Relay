@extends('relay::layouts.app')

@section('content')
<div
    x-data="relayApp()"
    x-init="init()"
    @keydown.escape.window="closeAllMenus()"
    @keydown.window="handleGlobalKeydown($event)"
    style="background-color: var(--relay-sidebar-bg);"
    class="relay-ambient-bg flex h-screen w-screen flex-col overflow-hidden text-slate-900 select-none"
>
    <!-- Non-blocking Toast Banner -->
    <div
        x-show="toastMessage"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        role="status"
        aria-live="polite"
        :class="toastType === 'error' ? 'border-red-200 bg-red-50 text-red-800' : 'border-slate-200/90 bg-white text-slate-800'"
        class="fixed bottom-5 right-5 z-[70] flex items-center gap-2.5 rounded-2xl border px-4 py-2.5 text-xs font-medium shadow-xl shadow-slate-900/10"
    >
        <span x-text="toastMessage"></span>
        <button type="button" @click="toastMessage = ''" class="text-slate-400 hover:text-slate-700" aria-label="Dismiss notification">&times;</button>
    </div>

    <!-- Global Search Command Palette Overlay (Ctrl+K) -->
    <div
        x-show="searchFocused"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        @click.self="closeGlobalSearch()"
        class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/25 px-4 pt-16 backdrop-blur-[2px]"
    >
        <div
            class="relative w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xl shadow-slate-900/15"
            @click.away="closeGlobalSearch()"
        >
            <div class="relative flex items-center border-b border-slate-100 px-4">
                <svg class="pointer-events-none h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input
                    x-ref="globalSearchInput"
                    type="text"
                    x-model="globalSearchQuery"
                    @focus="openGlobalSearch()"
                    @input="onGlobalSearchInput()"
                    @keydown="handleGlobalSearchKeydown($event)"
                    aria-label="Search messages, threads, and pins"
                    aria-controls="relay-global-search-panel"
                    :aria-expanded="Boolean(searchFocused)"
                    placeholder="Search {{ $theme['app_name'] ?? 'Relay' }} — messages, threads, pins, from:, in:, after:, before:..."
                    class="h-12 w-full bg-transparent pl-3 pr-20 text-sm text-slate-900 placeholder-slate-400 focus:outline-none"
                />
                <div class="absolute right-3 top-1/2 flex -translate-y-1/2 items-center gap-1.5">
                    <button
                        x-show="globalSearchQuery.length > 0 || hasActiveSearchFilters()"
                        x-cloak
                        type="button"
                        @click="resetSearchFilters(true)"
                        class="rounded-md px-1.5 py-0.5 text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Clear search"
                        title="Clear search and filters"
                    >&times;</button>
                    <kbd class="rounded-md border border-slate-200 bg-slate-50 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">ESC</kbd>
                </div>
            </div>

            <!-- Global Search Dropdown Panel -->
            <div
                id="relay-global-search-panel"
                role="region"
                aria-label="Global search results"
                class="overflow-hidden bg-white"
            >
                <!-- Scope Tabs -->
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-2">
                    <div class="flex items-center gap-1" role="tablist" aria-label="Search scope">
                        <template x-for="tab in [{ key: 'all', label: 'All' }, { key: 'messages', label: 'Messages' }, { key: 'threads', label: 'Threads' }, { key: 'pinned', label: 'Pinned' }]" :key="'ss-' + tab.key">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="searchScope === tab.key"
                                @click="searchScope = tab.key; runGlobalSearch({ page: 1 })"
                                :class="searchScope === tab.key ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                                x-text="tab.label"
                            ></button>
                        </template>
                    </div>
                    <button
                        x-show="hasActiveSearchFilters()"
                        x-cloak
                        type="button"
                        @click="resetSearchFilters(false)"
                        class="text-[11px] font-medium text-indigo-600 transition hover:text-indigo-700"
                    >
                        Reset filters
                    </button>
                </div>

                <!-- Structured Filter Bar -->
                <div class="grid grid-cols-2 gap-2 border-b border-slate-100 bg-slate-50/70 px-4 py-2.5 sm:grid-cols-4">
                    <div>
                        <label class="mb-0.5 block text-[9px] font-semibold uppercase tracking-wide text-slate-400">From</label>
                        <select
                            x-model="searchFilters.fromUserId"
                            @change="runGlobalSearch({ page: 1 })"
                            aria-label="Filter by sender"
                            class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-700 focus:border-slate-400 focus:outline-none"
                        >
                            <option value="">Anyone</option>
                            <template x-for="u in globalSearchSenders()" :key="'sf-u-' + u.id">
                                <option :value="String(u.id)" x-text="u.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="mb-0.5 block text-[9px] font-semibold uppercase tracking-wide text-slate-400">In</label>
                        <select
                            x-model="searchFilters.inTarget"
                            @change="runGlobalSearch({ page: 1 })"
                            aria-label="Filter by channel or DM"
                            class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-700 focus:border-slate-400 focus:outline-none"
                        >
                            <option value="">Everywhere</option>
                            <template x-for="ch in channels" :key="'sf-ch-' + ch.id">
                                <option :value="'channel:' + ch.id" x-text="'#' + ch.name"></option>
                            </template>
                            <template x-for="dm in conversations" :key="'sf-dm-' + dm.id">
                                <option :value="'dm:' + dm.id" x-text="dmTitle(dm)"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="mb-0.5 block text-[9px] font-semibold uppercase tracking-wide text-slate-400">After</label>
                        <input
                            type="date"
                            x-model="searchFilters.afterDate"
                            @change="runGlobalSearch({ page: 1 })"
                            aria-label="Filter messages after date"
                            class="w-full rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[11px] text-slate-700 focus:border-slate-400 focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="mb-0.5 block text-[9px] font-semibold uppercase tracking-wide text-slate-400">Before</label>
                        <input
                            type="date"
                            x-model="searchFilters.beforeDate"
                            @change="runGlobalSearch({ page: 1 })"
                            aria-label="Filter messages before date"
                            class="w-full rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[11px] text-slate-700 focus:border-slate-400 focus:outline-none"
                        />
                    </div>
                </div>

                <!-- Results Scroll Container -->
                <div class="relay-scroll max-h-80 overflow-y-auto p-2 space-y-1">
                    <!-- Quick Jump Channels & DMs -->
                    <template x-if="globalSearchQuery.trim().length > 0 && !hasStructuredOperatorsOnly()">
                        <div>
                            <template x-for="(ch, cIdx) in globalMatchingChannels()" :key="'qs-ch-' + ch.id">
                                <button
                                    type="button"
                                    @click="selectChannel(ch); closeGlobalSearch(); globalSearchQuery = '';"
                                    :class="searchActiveIndex === cIdx ? 'bg-slate-100 text-slate-900' : 'text-slate-700 hover:bg-slate-50'"
                                    class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-xs transition"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <span class="font-mono text-slate-400" x-text="ch.visibility === 'private' ? '🔒' : '#'"></span>
                                        <span class="truncate font-medium" x-text="ch.name"></span>
                                    </span>
                                    <span class="shrink-0 text-[10px] text-slate-400">Channel</span>
                                </button>
                            </template>
                            <template x-for="(dm, dIdx) in globalMatchingConversations()" :key="'qs-dm-' + dm.id">
                                <button
                                    type="button"
                                    @click="selectDm(dm); closeGlobalSearch(); globalSearchQuery = '';"
                                    :class="searchActiveIndex === (globalMatchingChannels().length + dIdx) ? 'bg-slate-100 text-slate-900' : 'text-slate-700 hover:bg-slate-50'"
                                    class="flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-xs transition"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <template x-if="dm.is_group">
                                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[9px] font-bold text-indigo-700" x-text="dm.participant_count"></span>
                                        </template>
                                        <template x-if="!dm.is_group">
                                            <span
                                                :style="`background-color: ${avatarColor(dm.other_user?.id || dm.id)}`"
                                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[9px] font-bold text-white"
                                                x-text="dm.other_user?.initials || '?'"
                                            ></span>
                                        </template>
                                        <span class="truncate font-medium" x-text="dmTitle(dm)"></span>
                                    </span>
                                    <span class="shrink-0 text-[10px] text-slate-400" x-text="dm.is_group ? (dm.participant_count + ' members') : 'Direct Message'"></span>
                                </button>
                            </template>
                        </div>
                    </template>

                    <!-- Message / Thread / Pin Search Hits -->
                    <template x-if="searchResults.length > 0">
                        <div class="pt-1">
                            <p class="px-3 pb-1 text-[10px] font-semibold uppercase tracking-wide text-slate-400" x-text="`Messages (${searchTotal})`"></p>
                            <template x-for="(res, rIdx) in searchResults" :key="'gs-msg-' + res.id">
                                <button
                                    type="button"
                                    @click="openSearchResult(res)"
                                    :class="searchActiveIndex === (globalQuickJumpCount() + rIdx) ? 'bg-slate-100 border-slate-200' : 'border-transparent hover:bg-slate-50'"
                                    class="flex w-full items-start gap-2.5 rounded-xl border px-3 py-2 text-left transition"
                                >
                                    <span
                                        :style="`background-color: ${avatarColor(res.sender_id)}`"
                                        class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold text-white"
                                        x-text="res.sender?.initials || '?'"
                                    ></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                            <span class="font-semibold text-slate-900" x-text="res.sender?.name || 'User'"></span>
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600" x-text="res.context_label || 'Chat'"></span>
                                            <span x-show="res.parent_id" class="rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] text-indigo-600">Thread reply</span>
                                            <span x-show="res.is_pinned" class="rounded-md bg-amber-50 px-1.5 py-0.5 text-[10px] text-amber-700">Pinned</span>
                                            <span class="ml-auto shrink-0 text-[10px] text-slate-400" x-text="formatLocalDateLabel(res.created_at) + ' · ' + formatLocalTime(res.created_at)"></span>
                                        </div>
                                        <p x-show="res.parent_preview" class="mt-0.5 truncate text-[10px] text-slate-400" x-text="'In thread: ' + res.parent_preview"></p>
                                        <p class="mt-0.5 line-clamp-2 break-words text-xs text-slate-600" x-text="formatSearchExcerpt(res)"></p>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </template>

                    <div x-show="loadingSearch" class="px-3 py-4 text-center text-xs text-slate-400">
                        Searching messages...
                    </div>
                    <p x-show="searchError" class="px-3 py-2 text-center text-xs text-red-600" x-text="searchError"></p>
                    <div
                        x-show="!loadingSearch && !searchError && searchResults.length === 0 && globalQuickJumpCount() === 0"
                        class="px-3 py-6 text-center text-xs text-slate-400"
                    >
                        Type to search messages, channels, threads, or use filters above
                    </div>

                    <div x-show="searchHasMore && !loadingSearch" class="flex justify-center pt-1 pb-1">
                        <button
                            type="button"
                            @click="loadMoreSearchResults()"
                            class="rounded-xl border border-slate-200 px-3 py-1 text-[11px] font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            Load more results
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Workspace Body -->
    <div class="flex flex-1 overflow-hidden p-2.5 gap-2.5">
        <!-- Far-Left Icon Rail -->
        <nav
            style="color: var(--relay-sidebar-text);"
            class="hidden w-14 shrink-0 flex-col items-center justify-between py-2 sm:flex"
            aria-label="Workspace navigation"
        >
            <div class="flex flex-col items-center gap-3">
                <!-- Top-Left Workspace Icon Menu -->
                <div class="relative" @click.away="showWorkspaceMenu = false">
                    <button
                        type="button"
                        @click="toggleWorkspaceMenu()"
                        aria-haspopup="menu"
                        :aria-expanded="showWorkspaceMenu"
                        aria-label="Workspace menu"
                        style="background-color: var(--relay-primary);"
                        class="relative flex h-10 w-10 items-center justify-center rounded-2xl text-sm font-bold text-white shadow-md shadow-slate-900/10 ring-2 ring-white transition-transform duration-150 hover:scale-105 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900"
                        :title="workspace.name || '{{ $theme['app_name'] ?? 'Relay' }}'"
                    >
                        <span x-text="workspace.initials || '{{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}'"></span>
                    </button>

                    <!-- Workspace Popover Menu -->
                    <div
                        x-show="showWorkspaceMenu"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 -translate-x-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-x-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        role="menu"
                        aria-label="Workspace switcher and details"
                        class="absolute left-12 top-0 z-50 w-72 overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-xl shadow-slate-900/10"
                    >
                        <div class="border-b border-slate-100 p-3.5">
                            <div class="flex items-center gap-3">
                                <div
                                    style="background-color: var(--relay-primary);"
                                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-sm font-bold text-white shadow-xs"
                                    x-text="workspace.initials || 'R'"
                                ></div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5">
                                        <p class="truncate text-sm font-bold text-slate-900" x-text="workspace.name"></p>
                                        <span class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-600" x-text="workspace.role_label || 'Member'"></span>
                                    </div>
                                    <p x-show="workspace.domain" class="truncate text-[11px] text-slate-400" x-text="workspace.domain"></p>
                                    <p class="mt-0.5 text-[11px] text-slate-500">
                                        <span x-text="workspace.member_count || 0"></span> members &middot;
                                        <span class="font-medium text-emerald-600" x-text="(workspace.online_count || 0) + ' online'"></span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Multi-Tenant Workspace Switcher -->
                        <template x-if="workspaces.length > 1">
                            <div class="border-b border-slate-100 p-1.5">
                                <p class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Switch workspace</p>
                                <template x-for="ws in workspaces" :key="'ws-' + ws.id">
                                    <button
                                        type="button"
                                        role="menuitem"
                                        @click="switchWorkspace(ws)"
                                        :class="ws.is_current ? 'bg-slate-100 text-slate-900' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                                        class="flex w-full items-center justify-between gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs transition"
                                    >
                                        <span class="flex items-center gap-2.5 min-w-0">
                                            <span
                                                :style="`background-color: ${avatarColor(ws.id)}`"
                                                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-[10px] font-bold text-white"
                                                x-text="ws.initials"
                                            ></span>
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium" x-text="ws.name"></span>
                                                <span x-show="ws.domain" class="block truncate text-[10px] text-slate-400" x-text="ws.domain"></span>
                                            </span>
                                        </span>
                                        <svg x-show="ws.is_current" class="h-4 w-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    </button>
                                </template>
                            </div>
                        </template>

                        <!-- Single-Org State -->
                        <template x-if="workspaces.length <= 1">
                            <div class="border-b border-slate-100 px-3.5 py-2.5">
                                <div class="flex items-center justify-between text-[11px]">
                                    <span class="text-slate-500">Organization</span>
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700">Single workspace</span>
                                </div>
                            </div>
                        </template>

                        <div class="p-1.5 space-y-0.5">
                            <button
                                type="button"
                                role="menuitem"
                                @click="showWorkspaceMenu = false; openBrowseChannelsModal()"
                                class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                                <span>Browse channels</span>
                            </button>
                            <button
                                x-show="currentUser.can_invite"
                                type="button"
                                role="menuitem"
                                @click="showWorkspaceMenu = false; openInviteModal()"
                                class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                                </svg>
                                <span x-text="'Invite people to ' + (workspace.name || 'Relay')"></span>
                            </button>
                            <button
                                x-show="currentUser.is_admin"
                                type="button"
                                role="menuitem"
                                @click="showWorkspaceMenu = false; openCreateChannelModal()"
                                class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 20l4-16m2 16l4-16M6 9h14M4 15h14"/>
                                </svg>
                                <span>Create a channel</span>
                            </button>
                            <hr class="my-1 border-slate-100" />
                            <button
                                type="button"
                                role="menuitem"
                                @click="showWorkspaceMenu = false; openSettingsPage('general')"
                                class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <span>Preferences &amp; settings</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Home Tab -->
                <button
                    type="button"
                    @click="railTab = 'home'"
                    class="group flex flex-col items-center gap-0.5"
                    title="Workspace Home"
                >
                    <div
                        :class="railTab === 'home' ? 'bg-white/90 text-slate-900 shadow-sm ring-1 ring-black/[0.06]' : 'opacity-75 group-hover:bg-white/25 group-hover:opacity-100'"
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95"
                    >
                        <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6h-6v6H4a1 1 0 01-1-1v-9.5z"/>
                        </svg>
                    </div>
                    <span :class="railTab === 'home' ? 'font-semibold opacity-100' : 'opacity-70 group-hover:opacity-100'" class="text-[10px]">Home</span>
                </button>

                <!-- DMs Tab -->
                <button
                    type="button"
                    @click="railTab = 'dms'"
                    class="group flex flex-col items-center gap-0.5"
                    title="Direct Messages"
                >
                    <div
                        :class="railTab === 'dms' ? 'bg-white/90 text-slate-900 shadow-sm ring-1 ring-black/[0.06]' : 'opacity-75 group-hover:bg-white/25 group-hover:opacity-100'"
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95"
                    >
                        <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 8h10M7 12h6m-8 8l3.5-3H19a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v9a2 2 0 002 2h0v3z"/>
                        </svg>
                    </div>
                    <span :class="railTab === 'dms' ? 'font-semibold opacity-100' : 'opacity-70 group-hover:opacity-100'" class="text-[10px]">DMs</span>
                </button>

                <!-- Quick-Create "+" Menu -->
                <div class="relative pt-1" @click.away="showQuickCreateMenu = false">
                    <button
                        type="button"
                        @click="toggleQuickCreateMenu()"
                        aria-haspopup="menu"
                        :aria-expanded="showQuickCreateMenu"
                        aria-label="Quick create menu"
                        :class="showQuickCreateMenu ? 'bg-slate-900 text-white shadow-sm' : 'bg-white/30 ring-1 ring-black/[0.06] opacity-85 hover:bg-white/90 hover:text-slate-900 hover:opacity-100'"
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900"
                        title="Create"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                        </svg>
                    </button>

                    <div
                        x-show="showQuickCreateMenu"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 -translate-x-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-x-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        role="menu"
                        aria-label="Quick create actions"
                        class="absolute left-12 top-0 z-50 w-64 overflow-hidden rounded-2xl border border-slate-200/90 bg-white p-1.5 shadow-xl shadow-slate-900/10"
                    >
                        <p class="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Create</p>

                        <!-- Create channel -->
                        <button
                            type="button"
                            role="menuitem"
                            :disabled="!currentUser.is_admin"
                            @click="quickCreateChannel()"
                            :class="currentUser.is_admin ? 'text-slate-700 hover:bg-slate-100 hover:text-slate-900' : 'cursor-not-allowed text-slate-400 opacity-60'"
                            class="flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left transition"
                        >
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-100 font-mono text-xs text-slate-600">#</span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2 text-xs font-medium">
                                    <span>Create channel</span>
                                    <span x-show="!currentUser.is_admin" class="rounded bg-slate-100 px-1.5 py-0.2 text-[9px] text-slate-500">Admin</span>
                                </span>
                                <span class="block text-[11px] text-slate-400">Public or private conversation</span>
                            </span>
                        </button>

                        <!-- Start DM / Group chat -->
                        <button
                            type="button"
                            role="menuitem"
                            @click="quickStartDmOrGroup()"
                            class="flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs font-medium">Start DM / Group chat</span>
                                <span class="block text-[11px] text-slate-400">Message one person, group, or dept</span>
                            </span>
                        </button>

                        <!-- Browse channels -->
                        <button
                            type="button"
                            role="menuitem"
                            @click="showQuickCreateMenu = false; openBrowseChannelsModal()"
                            class="flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                        >
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs font-medium">Browse channels</span>
                                <span class="block text-[11px] text-slate-400">Join public or private channels</span>
                            </span>
                        </button>

                        <!-- Invite member -->
                        <button
                            type="button"
                            role="menuitem"
                            :disabled="!currentUser.can_invite"
                            @click="quickInviteMember()"
                            :class="currentUser.can_invite ? 'text-slate-700 hover:bg-slate-100 hover:text-slate-900' : 'cursor-not-allowed text-slate-400 opacity-60'"
                            class="flex w-full items-start gap-2.5 rounded-xl px-2.5 py-2 text-left transition"
                        >
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2 text-xs font-medium">
                                    <span>Invite member</span>
                                    <span x-show="!currentUser.can_invite" class="rounded bg-slate-100 px-1.5 py-0.2 text-[9px] text-slate-500">Admin</span>
                                </span>
                                <span class="block text-[11px] text-slate-400" x-text="'Add to ' + (workspace.name || 'Relay')"></span>
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex flex-col items-center gap-3">
                <!-- Rail Settings Trigger -->
                <button
                    type="button"
                    @click="openSettingsPage('general')"
                    aria-label="Open settings"
                    title="Settings &amp; themes"
                    :class="showSettingsModal ? 'bg-white/90 text-slate-900 shadow-sm ring-1 ring-black/[0.06]' : 'opacity-75 hover:bg-white/25 hover:opacity-100'"
                    class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900"
                >
                    <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    </svg>
                </button>

                <!-- Bottom-Left Current User Profile Avatar Popover -->
                <div class="relative" @click.away="showProfileMenu = false">
                    <button
                        type="button"
                        @click="toggleProfileMenu()"
                        aria-haspopup="menu"
                        :aria-expanded="showProfileMenu"
                        aria-label="Open profile menu"
                        class="relative block rounded-full transition hover:opacity-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-900"
                        :title="currentUser.name + ' (' + presenceLabel(currentUser.id) + ')'"
                    >
                        <template x-if="currentUser.avatar">
                            <img :src="currentUser.avatar" :alt="currentUser.name" class="h-9 w-9 rounded-full object-cover ring-2 ring-white shadow-sm" />
                        </template>
                        <template x-if="!currentUser.avatar">
                            <div
                                :style="`background-color: ${avatarColor(currentUser.id)}`"
                                class="flex h-9 w-9 items-center justify-center rounded-full text-xs font-semibold text-white ring-2 ring-white shadow-sm"
                                x-text="currentUser.initials"
                            ></div>
                        </template>
                        <span
                            x-show="userStatusEmoji(currentUser.id)"
                            class="absolute -top-1.5 -right-1.5 flex h-4 w-4 items-center justify-center rounded-full border border-slate-200 bg-white text-[10px] shadow-xs"
                            x-text="userStatusEmoji(currentUser.id)"
                        ></span>
                        <span
                            :class="presenceDotClass(currentUser.id, 'border-white')"
                            class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2"
                        ></span>
                    </button>

                    <!-- Profile Popover -->
                    <div
                        x-show="showProfileMenu"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        role="menu"
                        aria-label="Profile and status"
                        class="absolute bottom-0 left-12 z-50 w-76 min-w-[18rem] overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-xl shadow-slate-900/10"
                    >
                        <!-- User Identity -->
                        <div class="border-b border-slate-100 p-3.5">
                            <div class="flex items-center gap-3">
                                <div class="relative shrink-0">
                                    <template x-if="currentUser.avatar">
                                        <img :src="currentUser.avatar" :alt="currentUser.name" class="h-11 w-11 rounded-full object-cover ring-1 ring-slate-200" />
                                    </template>
                                    <template x-if="!currentUser.avatar">
                                        <div
                                            :style="`background-color: ${avatarColor(currentUser.id)}`"
                                            class="flex h-11 w-11 items-center justify-center rounded-full text-sm font-bold text-white"
                                            x-text="currentUser.initials"
                                        ></div>
                                    </template>
                                    <span
                                        :class="presenceDotClass(currentUser.id, 'border-white')"
                                        class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2"
                                    ></span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-bold text-slate-900" x-text="currentUser.name"></p>
                                    <p class="truncate text-[11px] text-slate-400" x-text="currentUser.email || ''"></p>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-slate-500">
                                        <span class="capitalize" x-text="presenceLabel(currentUser.id)"></span>
                                        <span x-show="isNotificationsPaused(currentUser.id)" class="rounded bg-amber-50 px-1.5 py-0.2 text-[10px] font-medium text-amber-700">Paused</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Current Custom Status Pill / Trigger -->
                            <div class="mt-3 flex items-center gap-1.5">
                                <button
                                    type="button"
                                    role="menuitem"
                                    @click="openStatusModal()"
                                    class="flex flex-1 items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-left text-xs text-slate-600 transition hover:border-slate-300 hover:text-slate-900"
                                >
                                    <span x-text="userStatusEmoji(currentUser.id) || '🙂'"></span>
                                    <span class="truncate" x-text="userStatusText(currentUser.id) || 'Update your status'"></span>
                                </button>
                                <button
                                    x-show="userStatusText(currentUser.id) || userStatusEmoji(currentUser.id)"
                                    type="button"
                                    @click="clearCustomStatus()"
                                    class="rounded-xl border border-slate-200 bg-slate-50 px-2 py-1.5 text-xs text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                    title="Clear status"
                                    aria-label="Clear custom status"
                                >
                                    &times;
                                </button>
                            </div>
                        </div>

                        <!-- Availability & Notifications -->
                        <div class="border-b border-slate-100 p-1.5 space-y-0.5">
                            <button
                                type="button"
                                role="menuitem"
                                @click="toggleAvailability()"
                                class="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <span x-text="userPresence(currentUser.id) === 'away' ? 'Set yourself as active' : 'Set yourself as away'"></span>
                                <span
                                    :class="userPresence(currentUser.id) === 'away' ? 'bg-emerald-400' : 'border-2 border-slate-400 bg-transparent'"
                                    class="h-2.5 w-2.5 rounded-full"
                                ></span>
                            </button>

                            <button
                                type="button"
                                role="menuitem"
                                @click="setAvailability(userPresence(currentUser.id) === 'dnd' ? 'active' : 'dnd')"
                                class="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <span x-text="userPresence(currentUser.id) === 'dnd' ? 'Turn off Do Not Disturb' : 'Set Do Not Disturb'"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-rose-500"></span>
                            </button>

                            <!-- Pause Notifications -->
                            <div>
                                <button
                                    type="button"
                                    role="menuitem"
                                    @click="showNotificationPauseOptions = !showNotificationPauseOptions"
                                    class="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                                >
                                    <span x-text="isNotificationsPaused(currentUser.id) ? 'Notifications paused' : 'Pause notifications'"></span>
                                    <svg :class="showNotificationPauseOptions ? 'rotate-180' : ''" class="h-3.5 w-3.5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>

                                <div x-show="showNotificationPauseOptions" x-cloak class="mt-0.5 space-y-0.5 rounded-xl bg-slate-50 p-1">
                                    <button
                                        x-show="isNotificationsPaused(currentUser.id)"
                                        type="button"
                                        role="menuitem"
                                        @click="pauseNotifications('resume')"
                                        class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] font-medium text-emerald-600 transition hover:bg-slate-100"
                                    >
                                        Resume notifications
                                    </button>
                                    <button type="button" role="menuitem" @click="pauseNotifications('30m')" class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] text-slate-600 transition hover:bg-slate-100">For 30 minutes</button>
                                    <button type="button" role="menuitem" @click="pauseNotifications('1h')" class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] text-slate-600 transition hover:bg-slate-100">For 1 hour</button>
                                    <button type="button" role="menuitem" @click="pauseNotifications('2h')" class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] text-slate-600 transition hover:bg-slate-100">For 2 hours</button>
                                    <button type="button" role="menuitem" @click="pauseNotifications('tomorrow')" class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] text-slate-600 transition hover:bg-slate-100">Until tomorrow (9:00 AM)</button>
                                </div>
                            </div>
                        </div>

                        <!-- View / Edit Profile & Sign Out -->
                        <div class="p-1.5 space-y-0.5">
                            <button
                                type="button"
                                role="menuitem"
                                @click="openProfileModal()"
                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                </svg>
                                <span>View &amp; edit profile</span>
                            </button>
                            <button
                                type="button"
                                role="menuitem"
                                @click="showProfileMenu = false; openSettingsPage('theme')"
                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-2 text-left text-xs text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                            >
                                <svg class="h-3.5 w-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/>
                                </svg>
                                <span>Preferences &amp; themes</span>
                            </button>
                            <button
                                type="button"
                                role="menuitem"
                                @click="signOut()"
                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-2 text-left text-xs text-red-600 transition hover:bg-red-50 hover:text-red-700"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                </svg>
                                <span x-text="'Sign out of ' + (workspace.name || 'Relay')"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Mobile Sidebar Backdrop -->
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity.duration.200ms
            @click="sidebarOpen = false"
            class="fixed inset-0 z-20 bg-slate-900/30 backdrop-blur-[2px] lg:hidden"
        ></div>

        <!-- Floating Panels Container -->
        <div class="flex flex-1 overflow-hidden gap-2.5">
            <!-- Channel & DM Sidebar -->
            <aside
                :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0', railTab === 'dms' ? 'w-80' : 'w-64']"
                class="fixed inset-y-2 left-2 z-30 flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white/95 backdrop-blur-md shadow-[0_2px_12px_-4px_rgba(15,23,42,0.06)] transition-all duration-200 ease-out lg:static lg:shrink-0"
            >
                <!-- Home Sidebar View -->
                <div x-show="railTab === 'home'" class="flex flex-1 flex-col overflow-hidden">
                <!-- Sidebar Header -->
                <div class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 px-4">
                    <button
                        type="button"
                        @click.stop="toggleWorkspaceMenu()"
                        class="hidden sm:flex items-center gap-1.5 min-w-0 rounded-lg px-1.5 py-1 -ml-1.5 text-left transition hover:bg-slate-100/80"
                    >
                        <span class="truncate text-[15px] font-bold tracking-tight text-slate-900" x-text="workspace.name || '{{ $theme['app_name'] ?? 'Relay' }}'"></span>
                        <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                    <span class="truncate text-[15px] font-bold tracking-tight text-slate-900 sm:hidden" x-text="workspace.name || '{{ $theme['app_name'] ?? 'Relay' }}'"></span>
                    <div class="flex items-center gap-0.5">
                        <button
                            type="button"
                            @click.stop="openGlobalSearch(); $nextTick(() => $refs.globalSearchInput?.focus?.())"
                            class="rounded-lg p-1.5 text-slate-400 transition duration-150 hover:bg-slate-100 hover:text-slate-700 active:scale-95"
                            title="Search (Ctrl+K)"
                            aria-label="Open global search"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.85" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </button>
                        <template x-if="currentUser.is_admin">
                            <button
                                @click="openCreateChannelModal()"
                                class="rounded-lg p-1.5 text-slate-400 transition duration-150 hover:bg-slate-100 hover:text-slate-700 active:scale-95"
                                title="Create Channel"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.85" d="M12 4v16m8-8H4"/>
                                </svg>
                            </button>
                        </template>
                        <button
                            @click="openNewMessageView()"
                            :class="composingNew ? 'bg-slate-900 text-white' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'"
                            class="rounded-lg p-1.5 transition duration-150 active:scale-95"
                            title="New message"
                        >
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.85" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Find a conversation -->
                <div class="px-3 pt-3 pb-1.5">
                    <input
                        type="text"
                        x-model="sidebarFilter"
                        placeholder="Filter channels & people..."
                        class="w-full rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 transition duration-150 focus:border-slate-300 focus:bg-white focus:outline-none"
                    />
                </div>

                <!-- Scrollable Lists -->
                <div class="relay-scroll flex-1 overflow-y-auto px-2.5 py-2 space-y-4">
                    <!-- Drafts & sent (separated with hr) -->
                    <div>
                        <button
                            @click="openDraftsView()"
                            :class="viewingDrafts ? 'bg-slate-900/[0.06] text-slate-900 font-semibold' : 'text-slate-600 hover:bg-slate-100/70 hover:text-slate-900'"
                            class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-[13px] transition-all duration-150 active:scale-[0.99]"
                        >
                            <span class="flex items-center gap-2.5">
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                <span>Drafts &amp; sent</span>
                            </span>
                            <span
                                x-show="(drafts.length + scheduled.length) > 0"
                                class="flex items-center gap-1 rounded-full bg-slate-100 px-1.5 py-0.5 text-[10.5px] font-semibold text-slate-600"
                            >
                                <span x-text="drafts.length + scheduled.length"></span>
                            </span>
                        </button>
                        <button
                            type="button"
                            @click="openSavedView()"
                            :class="viewingSaved ? 'bg-slate-900/[0.06] text-slate-900 font-semibold' : 'text-slate-600 hover:bg-slate-100/70 hover:text-slate-900'"
                            class="mt-0.5 flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-[13px] transition-all duration-150 active:scale-[0.99]"
                        >
                            <span class="flex items-center gap-2.5">
                                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
                                </svg>
                                <span>Saved items</span>
                            </span>
                            <span
                                x-show="savedMessageIds.length > 0"
                                class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10.5px] font-semibold tabular-nums text-slate-600"
                                x-text="savedMessageIds.length"
                            ></span>
                        </button>
                        <hr class="mt-3 border-slate-100" />
                    </div>

                    <!-- Channels -->
                    <div x-show="railTab === 'home'" x-transition.opacity.duration.150ms>
                        <div class="group mb-1 flex items-center justify-between rounded-lg px-2 py-1 transition hover:bg-slate-50">
                            <button
                                @click="channelsExpanded = !channelsExpanded"
                                class="flex flex-1 items-center gap-1.5 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition group-hover:text-slate-600"
                            >
                                <span class="relative flex h-3.5 w-3.5 items-center justify-center">
                                    <span class="font-mono text-[11px] transition-opacity duration-150 group-hover:opacity-0">#</span>
                                    <svg
                                        :class="channelsExpanded ? 'rotate-0' : '-rotate-90'"
                                        class="absolute h-3 w-3 opacity-0 transition-all duration-150 group-hover:opacity-100"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </span>
                                <span>Channels</span>
                            </button>
                            <div class="flex items-center gap-0.5">
                                <button
                                    type="button"
                                    @click.stop="openBrowseChannelsModal()"
                                    class="rounded-md p-0.5 text-slate-400 opacity-0 transition duration-150 hover:bg-slate-200/70 hover:text-slate-700 group-hover:opacity-100"
                                    title="Browse channels"
                                    aria-label="Browse channels"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </button>
                                <template x-if="currentUser.is_admin">
                                    <button
                                        @click.stop="openCreateChannelModal()"
                                        class="rounded-md p-0.5 text-slate-400 opacity-0 transition duration-150 hover:bg-slate-200/70 hover:text-slate-700 group-hover:opacity-100"
                                        title="Create channel"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                        </svg>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div x-show="channelsExpanded" x-transition.opacity.duration.150ms class="space-y-0.5">
                            <template x-for="channel in filteredChannels()" :key="'ch-' + channel.id">
                                <button
                                    @click="selectChannel(channel)"
                                    :class="!composingNew && activeType === 'channel' && activeId === channel.id
                                        ? 'bg-slate-900/[0.06] text-slate-900 font-semibold'
                                        : (channel.unread_count > 0 ? 'text-slate-900 font-semibold hover:bg-slate-100/70' : 'text-slate-600 hover:bg-slate-100/70 hover:text-slate-900')"
                                    class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-[13px] transition-all duration-150 active:scale-[0.99]"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <template x-if="channel.visibility === 'private'">
                                            <svg class="h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                            </svg>
                                        </template>
                                        <template x-if="channel.visibility !== 'private'">
                                            <span class="w-3.5 shrink-0 text-center font-mono text-[13px] text-slate-400">#</span>
                                        </template>
                                        <span class="truncate" x-text="channel.name"></span>
                                    </span>
                                    <span class="ml-2 flex shrink-0 items-center gap-1.5">
                                        <svg
                                            x-show="channel.notification_level === 'muted'"
                                            class="h-3 w-3 shrink-0 text-slate-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Muted"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/>
                                        </svg>
                                        <svg
                                            x-show="hasDraftFor('channel', channel.id)"
                                            class="h-3 w-3 text-slate-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Has draft"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                        <template x-if="channel.unread_count > 0">
                                            <span
                                                :style="channel.notification_level === 'muted' ? {} : { backgroundColor: 'var(--relay-accent)' }"
                                                :class="channel.notification_level === 'muted' ? 'bg-slate-200 text-slate-500' : 'text-white'"
                                                class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none"
                                                x-text="channel.unread_count"
                                            ></span>
                                        </template>
                                    </span>
                                </button>
                            </template>

                            <button
                                type="button"
                                @click="openBrowseChannelsModal()"
                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[12.5px] text-slate-400 transition duration-150 hover:bg-slate-100/70 hover:text-slate-700"
                            >
                                <span class="flex h-4 w-4 items-center justify-center rounded-md bg-slate-100 text-[10px] text-slate-500">
                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                </span>
                                <span>Browse channels</span>
                            </button>

                            <template x-if="currentUser.is_admin">
                                <button
                                    @click="openCreateChannelModal()"
                                    class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[12.5px] text-slate-400 transition duration-150 hover:bg-slate-100/70 hover:text-slate-700"
                                >
                                    <span class="flex h-4 w-4 items-center justify-center rounded-md bg-slate-100 text-xs text-slate-500">+</span>
                                    <span>Add channel</span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Direct Messages -->
                    <div>
                        <div class="group mb-1 flex items-center justify-between rounded-lg px-2 py-1 transition hover:bg-slate-50">
                            <button
                                @click="dmsExpanded = !dmsExpanded"
                                class="flex flex-1 items-center gap-1.5 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400 transition group-hover:text-slate-600"
                            >
                                <span class="relative flex h-3.5 w-3.5 items-center justify-center">
                                    <svg class="h-3.5 w-3.5 transition-opacity duration-150 group-hover:opacity-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                    </svg>
                                    <svg
                                        :class="dmsExpanded ? 'rotate-0' : '-rotate-90'"
                                        class="absolute h-3 w-3 opacity-0 transition-all duration-150 group-hover:opacity-100"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </span>
                                <span>Direct messages</span>
                            </button>
                            <button
                                @click.stop="openNewMessageView()"
                                class="rounded-md p-0.5 text-slate-400 opacity-0 transition duration-150 hover:bg-slate-200/70 hover:text-slate-700 group-hover:opacity-100"
                                title="New direct message"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                </svg>
                            </button>
                        </div>

                        <div x-show="dmsExpanded" x-transition.opacity.duration.150ms class="space-y-0.5">
                            <template x-for="dm in filteredConversations()" :key="'dm-' + dm.id">
                                <button
                                    @click="selectDm(dm)"
                                    :class="!composingNew && activeType === 'dm' && activeId === dm.id
                                        ? 'bg-slate-900/[0.06] text-slate-900 font-semibold'
                                        : (dm.unread_count > 0 ? 'text-slate-900 font-semibold hover:bg-slate-100/70' : 'text-slate-600 hover:bg-slate-100/70 hover:text-slate-900')"
                                    class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-[13px] transition-all duration-150 active:scale-[0.99]"
                                >
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <span class="relative shrink-0">
                                            <template x-if="dm.is_group">
                                                <span class="relative block h-5 w-5">
                                                    <span
                                                        :style="`background-color: ${avatarColor(groupAvatarMembers(dm)[0]?.id || dm.id)}`"
                                                        class="absolute left-0 top-0 flex h-3.5 w-3.5 items-center justify-center overflow-hidden rounded-full text-[8px] font-bold text-white ring-1 ring-white"
                                                    >
                                                        <template x-if="groupAvatarMembers(dm)[0]?.avatar">
                                                            <img :src="groupAvatarMembers(dm)[0].avatar" :alt="groupAvatarMembers(dm)[0].name" class="h-full w-full object-cover" />
                                                        </template>
                                                        <template x-if="!groupAvatarMembers(dm)[0]?.avatar">
                                                            <span x-text="groupAvatarMembers(dm)[0]?.initials || 'G'"></span>
                                                        </template>
                                                    </span>
                                                    <span
                                                        :style="`background-color: ${avatarColor(groupAvatarMembers(dm)[1]?.id || (dm.id + 3))}`"
                                                        class="absolute bottom-0 right-0 flex h-3.5 w-3.5 items-center justify-center overflow-hidden rounded-full text-[8px] font-bold text-white ring-1 ring-white"
                                                    >
                                                        <template x-if="groupAvatarMembers(dm)[1]?.avatar">
                                                            <img :src="groupAvatarMembers(dm)[1].avatar" :alt="groupAvatarMembers(dm)[1].name" class="h-full w-full object-cover" />
                                                        </template>
                                                        <template x-if="!groupAvatarMembers(dm)[1]?.avatar">
                                                            <span x-text="groupAvatarMembers(dm)[1]?.initials || dm.participant_count"></span>
                                                        </template>
                                                    </span>
                                                </span>
                                            </template>
                                            <template x-if="!dm.is_group">
                                                <span class="block">
                                                    <template x-if="dm.other_user.avatar">
                                                        <img :src="dm.other_user.avatar" :alt="dm.other_user.name" class="h-5 w-5 rounded-full object-cover" />
                                                    </template>
                                                    <template x-if="!dm.other_user.avatar">
                                                        <span
                                                            :style="`background-color: ${avatarColor(dm.other_user.id)}`"
                                                            class="flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-semibold text-white"
                                                            x-text="dm.other_user.initials"
                                                        ></span>
                                                    </template>
                                                    <span
                                                        :class="presenceDotClass(dm.other_user.id, 'border-white')"
                                                        class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"
                                                    ></span>
                                                </span>
                                            </template>
                                        </span>
                                        <span class="truncate" x-text="dmTitle(dm)"></span>
                                        <span x-show="dm.is_group" class="shrink-0 rounded-full bg-slate-100 px-1.5 py-0.2 text-[9px] font-medium tabular-nums text-slate-600" x-text="dm.participant_count"></span>
                                        <span x-show="!dm.is_group && userStatusEmoji(dm.other_user.id)" class="shrink-0 text-xs" x-text="userStatusEmoji(dm.other_user.id)" :title="userStatusText(dm.other_user.id)"></span>
                                    </span>
                                    <span class="ml-2 flex shrink-0 items-center gap-1.5">
                                        <svg
                                            x-show="dm.notification_level === 'muted'"
                                            class="h-3 w-3 shrink-0 text-slate-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Muted"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/>
                                        </svg>
                                        <svg
                                            x-show="hasDraftFor('dm', dm.id)"
                                            class="h-3 w-3 text-slate-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Has draft"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                        <template x-if="dm.unread_count > 0">
                                            <span
                                                :style="dm.notification_level === 'muted' ? {} : { backgroundColor: 'var(--relay-accent)' }"
                                                :class="dm.notification_level === 'muted' ? 'bg-slate-200 text-slate-500' : 'text-white'"
                                                class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none"
                                                x-text="dm.unread_count"
                                            ></span>
                                        </template>
                                    </span>
                                </button>
                            </template>

                            <button
                                @click="openNewMessageView()"
                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-[12.5px] text-slate-400 transition duration-150 hover:bg-slate-100/70 hover:text-slate-700"
                            >
                                <span class="flex h-4 w-4 items-center justify-center rounded-md bg-slate-100 text-xs text-slate-500">+</span>
                                <span>New message</span>
                            </button>
                        </div>
                    </div>
                </div>
                </div>

                <!-- Dedicated DMs Inbox View (railTab === 'dms') -->
                <div x-show="railTab === 'dms'" x-cloak class="flex flex-1 flex-col overflow-hidden">
                    <div class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 px-4">
                        <span class="text-[15px] font-bold tracking-tight text-slate-900">Direct messages</span>
                        <div class="flex items-center gap-2.5">
                            <label class="flex cursor-pointer items-center gap-1.5 text-xs text-slate-500">
                                <span>Unreads</span>
                                <button
                                    type="button"
                                    @click="dmUnreadsOnly = !dmUnreadsOnly"
                                    :class="dmUnreadsOnly ? 'bg-emerald-600' : 'bg-slate-200'"
                                    class="relative inline-flex h-4 w-7 items-center rounded-full transition-colors duration-150"
                                >
                                    <span
                                        :class="dmUnreadsOnly ? 'translate-x-3.5' : 'translate-x-0.5'"
                                        class="inline-block h-3 w-3 transform rounded-full bg-white shadow-xs transition-transform duration-150"
                                    ></span>
                                </button>
                            </label>
                            <button
                                @click="openNewMessageView()"
                                class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                title="New direct message"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.85" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="px-3 pt-3 pb-2">
                        <input
                            type="text"
                            x-model="dmFilter"
                            placeholder="Find a DM..."
                            class="w-full rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-1.5 text-xs text-slate-800 placeholder-slate-400 transition focus:border-slate-300 focus:bg-white focus:outline-none"
                        />
                    </div>

                    <div class="relay-scroll flex-1 divide-y divide-slate-100 overflow-y-auto">
                        <template x-for="dm in dmsInboxList()" :key="'inbox-dm-' + dm.id">
                            <button
                                @click="selectDm(dm)"
                                :class="!composingNew && !viewingDrafts && activeType === 'dm' && activeId === dm.id ? 'bg-slate-100/80' : 'hover:bg-slate-50'"
                                class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors duration-150"
                            >
                                <div class="relative mt-0.5 shrink-0">
                                    <template x-if="dm.is_group">
                                        <div class="relative h-9 w-9">
                                            <div
                                                :style="`background-color: ${avatarColor(groupAvatarMembers(dm)[0]?.id || dm.id)}`"
                                                class="absolute left-0 top-0 flex h-6 w-6 items-center justify-center overflow-hidden rounded-full text-[10px] font-bold text-white ring-2 ring-white"
                                            >
                                                <template x-if="groupAvatarMembers(dm)[0]?.avatar">
                                                    <img :src="groupAvatarMembers(dm)[0].avatar" :alt="groupAvatarMembers(dm)[0].name" class="h-full w-full object-cover" />
                                                </template>
                                                <template x-if="!groupAvatarMembers(dm)[0]?.avatar">
                                                    <span x-text="groupAvatarMembers(dm)[0]?.initials || 'G'"></span>
                                                </template>
                                            </div>
                                            <div
                                                :style="`background-color: ${avatarColor(groupAvatarMembers(dm)[1]?.id || (dm.id + 3))}`"
                                                class="absolute bottom-0 right-0 flex h-6 w-6 items-center justify-center overflow-hidden rounded-full text-[10px] font-bold text-white ring-2 ring-white"
                                            >
                                                <template x-if="groupAvatarMembers(dm)[1]?.avatar">
                                                    <img :src="groupAvatarMembers(dm)[1].avatar" :alt="groupAvatarMembers(dm)[1].name" class="h-full w-full object-cover" />
                                                </template>
                                                <template x-if="!groupAvatarMembers(dm)[1]?.avatar">
                                                    <span x-text="groupAvatarMembers(dm)[1]?.initials || dm.participant_count"></span>
                                                </template>
                                            </div>
                                            <span class="absolute -top-1 -right-1 flex h-4 min-w-[16px] items-center justify-center rounded-full bg-slate-800 px-1 text-[9px] font-bold text-white ring-1 ring-white" x-text="dm.participant_count"></span>
                                        </div>
                                    </template>
                                    <template x-if="!dm.is_group">
                                        <div>
                                            <template x-if="dm.other_user.avatar">
                                                <img :src="dm.other_user.avatar" :alt="dm.other_user.name" class="h-9 w-9 rounded-full object-cover" />
                                            </template>
                                            <template x-if="!dm.other_user.avatar">
                                                <div
                                                    :style="`background-color: ${avatarColor(dm.other_user.id)}`"
                                                    class="flex h-9 w-9 items-center justify-center rounded-full text-xs font-semibold text-white"
                                                    x-text="dm.other_user.initials"
                                                ></div>
                                            </template>
                                            <span
                                                :class="presenceDotClass(dm.other_user.id, 'border-white')"
                                                class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"
                                            ></span>
                                        </div>
                                    </template>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="flex items-center gap-1.5 min-w-0">
                                            <span class="truncate text-[13.5px] font-semibold text-slate-900" x-text="dmTitle(dm)"></span>
                                            <span x-show="!dm.is_group && userStatusEmoji(dm.other_user.id)" class="shrink-0 text-xs" x-text="userStatusEmoji(dm.other_user.id)"></span>
                                        </span>
                                        <span class="shrink-0 text-[11px] text-slate-400" x-text="formatLocalShortDateOrTime(dm.last_message?.created_at)"></span>
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between gap-2">
                                        <p class="truncate text-xs text-slate-500">
                                            <template x-if="dm.last_message">
                                                <span>
                                                    <span x-show="dm.last_message.sender_id === currentUser.id" class="text-slate-400">You: </span>
                                                    <span x-text="dm.last_message.body"></span>
                                                </span>
                                            </template>
                                            <template x-if="!dm.last_message">
                                                <span class="italic text-slate-400">No messages yet</span>
                                            </template>
                                        </p>
                                        <span
                                            x-show="dm.unread_count > 0"
                                            x-cloak
                                            style="background-color: var(--relay-accent);"
                                            class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none text-white"
                                            x-text="dm.unread_count"
                                        ></span>
                                    </div>
                                </div>
                            </button>
                        </template>

                        <div x-show="dmsInboxList().length === 0" class="px-4 py-12 text-center text-xs text-slate-400">
                            No direct messages found.
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Main Chat Canvas -->
            <main class="flex flex-1 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_2px_12px_-4px_rgba(15,23,42,0.06)] min-w-0">
                <!-- Due Reminders Banner -->
                <div
                    x-show="dueReminders.length > 0"
                    x-cloak
                    role="region"
                    aria-label="Due message reminders"
                    class="shrink-0 border-b border-amber-200 bg-amber-50/80 px-5 py-2 space-y-1.5"
                >
                    <template x-for="rem in dueReminders" :key="'due-rem-' + rem.id">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2 min-w-0 flex-1">
                                <span class="rounded-md bg-amber-200/70 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900">Reminder</span>
                                <span class="font-semibold text-slate-900" x-text="rem.sender_name"></span>
                                <span class="truncate text-slate-600" x-text="rem.message_body"></span>
                            </div>
                            <div class="flex shrink-0 items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="jumpToReminderMessage(rem)"
                                    class="rounded-lg border border-amber-300 bg-white px-2.5 py-0.5 text-[11px] font-medium text-slate-800 transition hover:bg-amber-100/50"
                                >View</button>
                                <button
                                    type="button"
                                    @click="dismissReminder(rem)"
                                    class="rounded-lg px-2 py-0.5 text-[11px] text-slate-500 transition hover:bg-amber-200/40 hover:text-slate-800"
                                >Dismiss</button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Saved Items Full-Pane View (Pure Bookmarking) -->
                <template x-if="viewingSaved">
                    <div class="flex flex-1 flex-col overflow-hidden" x-transition.opacity.duration.150ms>
                        <header class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 px-4 lg:px-6">
                            <div class="flex items-center gap-2">
                                <button type="button" @click="sidebarOpen = !sidebarOpen" class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 lg:hidden" aria-label="Toggle sidebar">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                                </button>
                                <h1 class="text-[15px] font-bold text-slate-900">Saved items</h1>
                            </div>
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600" x-text="savedItems.length + ' bookmarked'"></span>
                        </header>
                        <div class="relay-scroll flex-1 overflow-y-auto p-6 space-y-3">
                            <div x-show="loadingSaved" class="py-12 text-center text-xs text-slate-400">
                                Loading saved messages...
                            </div>
                            <div x-show="!loadingSaved && savedItems.length === 0" class="py-16 text-center text-xs text-slate-400">
                                No saved messages yet. Bookmark a message from the &#8942; menu or press Ctrl+Shift+S.
                            </div>
                            <template x-for="bm in savedItems" :key="'saved-' + bm.id">
                                <div class="group rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 transition hover:border-slate-300 hover:bg-white hover:shadow-xs">
                                    <div class="flex items-start justify-between gap-3">
                                        <button
                                            type="button"
                                            @click="jumpToSentMessage(bm)"
                                            class="min-w-0 flex-1 text-left focus:outline-none"
                                        >
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-xs font-semibold text-slate-900" x-text="bm.sender?.name || 'User'"></span>
                                                <span class="text-[11px] text-slate-500" x-text="draftTargetLabel(bm)"></span>
                                                <span class="text-[11px] text-slate-400" x-text="formatLocalDateLabel(bm.created_at) + ' · ' + formatLocalTime(bm.created_at)"></span>
                                                <span class="ml-auto text-[11px] font-medium text-indigo-600 opacity-0 transition group-hover:opacity-100">Jump to message →</span>
                                            </div>
                                            <p class="mt-1.5 line-clamp-3 whitespace-pre-wrap break-words text-sm text-slate-700" x-text="bm.body || (bm.forward_metadata?.body || '')"></p>
                                        </button>
                                        <button
                                            type="button"
                                            @click.stop="toggleSaveMessage(bm)"
                                            class="shrink-0 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-500 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                                            aria-label="Remove bookmark"
                                        >Remove</button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- Drafts & Sent Full-Pane View -->
                <template x-if="!viewingSaved && viewingDrafts">
                    <div class="flex flex-1 flex-col overflow-hidden" x-transition.opacity.duration.150ms>
                        <header class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 px-4 lg:px-6">
                            <div class="flex items-center gap-2">
                                <button type="button" @click="sidebarOpen = !sidebarOpen" class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 lg:hidden" aria-label="Toggle sidebar">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                                </button>
                                <h1 class="text-[15px] font-bold text-slate-900">Drafts &amp; sent</h1>
                            </div>
                            <button
                                @click="openNewMessageView()"
                                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-2xs transition hover:bg-slate-50 hover:text-slate-900"
                            >
                                New message
                            </button>
                        </header>

                        <!-- Tabs: Drafts | Scheduled | Sent -->
                        <div class="flex shrink-0 items-center gap-6 border-b border-slate-100 px-6">
                            <button
                                @click="draftsTab = 'drafts'"
                                :class="draftsTab === 'drafts' ? 'border-slate-900 text-slate-900 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Drafts <span class="ml-1 rounded-full bg-slate-100 px-1.5 py-0.2 text-[10px] text-slate-500" x-text="drafts.length"></span>
                            </button>
                            <button
                                @click="draftsTab = 'scheduled'"
                                :class="draftsTab === 'scheduled' ? 'border-slate-900 text-slate-900 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Scheduled <span class="ml-1 rounded-full bg-slate-100 px-1.5 py-0.2 text-[10px] text-slate-500" x-text="scheduled.length"></span>
                            </button>
                            <button
                                @click="draftsTab = 'sent'"
                                :class="draftsTab === 'sent' ? 'border-slate-900 text-slate-900 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-800'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Sent
                            </button>
                        </div>

                        <div class="relay-scroll flex-1 overflow-y-auto p-6 space-y-3">
                            <!-- Drafts List -->
                            <template x-if="draftsTab === 'drafts'">
                                <div class="space-y-2.5">
                                    <div x-show="drafts.length === 0" class="py-16 text-center text-xs text-slate-400">
                                        No saved drafts yet.
                                    </div>
                                    <template x-for="d in drafts" :key="'dr-' + d.id">
                                        <div class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 transition hover:border-slate-300 hover:bg-white">
                                            <div class="min-w-0 flex-1 cursor-pointer" @click="openDraftInThread(d)">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-xs font-semibold text-slate-900" x-text="draftTargetLabel(d)"></span>
                                                    <span class="text-[11px] text-slate-400" x-text="formatLocalTime(d.updated_at)"></span>
                                                </div>
                                                <p class="mt-1 truncate text-sm text-slate-600" x-text="d.body"></p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <button @click="openDraftInThread(d)" class="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Edit</button>
                                                <button @click="sendDraftItemNow(d)" style="background-color: var(--relay-primary);" class="rounded-xl px-2.5 py-1 text-xs font-medium text-white hover:opacity-90">Send</button>
                                                <button @click="deleteDraftItem(d)" class="rounded-xl px-2 py-1 text-xs text-slate-400 hover:bg-red-50 hover:text-red-600">Delete</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <!-- Scheduled List -->
                            <template x-if="draftsTab === 'scheduled'">
                                <div class="space-y-2.5">
                                    <div x-show="scheduled.length === 0" class="py-16 text-center text-xs text-slate-400">
                                        No scheduled messages. Use the dropdown next to Send to schedule one.
                                    </div>
                                    <template x-for="s in scheduled" :key="'sc-' + s.id">
                                        <div
                                            :class="isScheduledFailed(s) ? 'border-red-200 bg-red-50/50' : 'border-slate-200/80 bg-slate-50/50 hover:border-slate-300 hover:bg-white'"
                                            class="rounded-2xl border p-4 transition"
                                        >
                                            <div class="flex flex-wrap items-start justify-between gap-3">
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <button
                                                            type="button"
                                                            @click="openScheduledThread(s)"
                                                            class="text-xs font-semibold text-slate-900 hover:underline focus:outline-none"
                                                            x-text="draftTargetLabel(s)"
                                                        ></button>
                                                        <template x-if="isScheduledFailed(s)">
                                                            <span class="rounded-md bg-red-100 px-1.5 py-0.5 text-[10px] font-medium text-red-700">Failed to send</span>
                                                        </template>
                                                        <span
                                                            class="rounded-md px-1.5 py-0.5 text-[10px] font-medium"
                                                            :class="isScheduledFailed(s) ? 'bg-slate-100 text-slate-500' : 'bg-indigo-50 text-indigo-700'"
                                                            x-text="'Scheduled: ' + formatScheduledDateTime(s.scheduled_at)"
                                                        ></span>
                                                    </div>

                                                    <p x-show="isScheduledFailed(s) && s.failure_reason" class="mt-1.5 text-xs text-red-600" x-text="s.failure_reason"></p>

                                                    <template x-if="editingScheduledId !== s.id">
                                                        <p class="mt-1.5 whitespace-pre-wrap break-words text-sm text-slate-700" x-text="s.body"></p>
                                                    </template>

                                                    <template x-if="editingScheduledId === s.id">
                                                        <div class="mt-2 rounded-xl border border-slate-200 bg-white p-2.5 shadow-xs">
                                                            <textarea
                                                                x-model="editingScheduledBody"
                                                                @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); saveEditScheduledItem(s); }"
                                                                @keydown.escape="cancelEditScheduledItem()"
                                                                rows="2"
                                                                aria-label="Edit scheduled message"
                                                                class="w-full resize-none bg-transparent text-sm text-slate-900 focus:outline-none"
                                                            ></textarea>
                                                            <p x-show="editingScheduledError" class="mt-1 text-xs text-red-600" x-text="editingScheduledError"></p>
                                                            <div class="mt-2 flex items-center justify-end gap-2">
                                                                <button
                                                                    type="button"
                                                                    @click="cancelEditScheduledItem()"
                                                                    class="rounded-xl border border-slate-200 px-2.5 py-1 text-xs text-slate-600 hover:bg-slate-50"
                                                                >Cancel</button>
                                                                <button
                                                                    type="button"
                                                                    :disabled="isScheduledBusy(s.id)"
                                                                    @click="saveEditScheduledItem(s)"
                                                                    style="background-color: var(--relay-primary);"
                                                                    class="rounded-xl px-2.5 py-1 text-xs font-medium text-white hover:opacity-90 disabled:opacity-50"
                                                                    x-text="savingScheduledIds[s.id] ? 'Saving...' : 'Save'"
                                                                ></button>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>

                                                <div x-show="editingScheduledId !== s.id" class="flex shrink-0 flex-wrap items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="startEditScheduledItem(s)"
                                                        class="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                                    >Edit</button>

                                                    <div
                                                        class="relative"
                                                        @click.away="if (activeRescheduleMenuId === 'tab-' + s.id) activeRescheduleMenuId = null"
                                                    >
                                                        <button
                                                            type="button"
                                                            :disabled="isScheduledBusy(s.id)"
                                                            @click="activeRescheduleMenuId = (activeRescheduleMenuId === 'tab-' + s.id ? null : 'tab-' + s.id)"
                                                            class="rounded-xl border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
                                                        >Reschedule</button>

                                                        <div
                                                            x-show="activeRescheduleMenuId === 'tab-' + s.id"
                                                            x-cloak
                                                            class="absolute right-0 top-8 z-40 w-56 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                        >
                                                            <div class="p-1.5 space-y-0.5">
                                                                <p class="px-2.5 py-1 text-[11px] font-medium text-slate-400">Reschedule for</p>
                                                                <template x-for="opt in schedulePresets()" :key="'tab-rs-' + s.id + '-' + opt.label">
                                                                    <button
                                                                        type="button"
                                                                        @click="rescheduleScheduledItem(s, opt.iso); activeRescheduleMenuId = null"
                                                                        class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                                        x-text="opt.label"
                                                                    ></button>
                                                                </template>
                                                            </div>
                                                            <div class="border-t border-slate-100 p-1.5">
                                                                <button
                                                                    type="button"
                                                                    @click="openRescheduleModal(s); activeRescheduleMenuId = null"
                                                                    class="w-full rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                                >Custom date &amp; time...</button>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="sendDraftItemNow(s)"
                                                        style="background-color: var(--relay-primary);"
                                                        class="rounded-xl px-2.5 py-1 text-xs font-medium text-white hover:opacity-90 disabled:opacity-50"
                                                        x-text="sendingDraftIds[s.id] ? 'Sending...' : (isScheduledFailed(s) ? 'Retry' : 'Send now')"
                                                    ></button>
                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="deleteDraftItem(s)"
                                                        class="rounded-xl px-2 py-1 text-xs text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
                                                    >Cancel</button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <!-- Sent List -->
                            <template x-if="draftsTab === 'sent'">
                                <div class="space-y-2.5">
                                    <div x-show="sentMessages.length === 0" class="py-16 text-center text-xs text-slate-400">
                                        No sent messages yet.
                                    </div>
                                    <template x-for="sm in sentMessages" :key="'sm-' + sm.id">
                                        <button
                                            type="button"
                                            @click="jumpToSentMessage(sm)"
                                            :disabled="jumpingToMessageId === sm.id"
                                            class="group block w-full rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 text-left transition hover:border-slate-300 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40 disabled:opacity-60"
                                        >
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-center gap-2 min-w-0">
                                                    <span class="truncate text-xs font-semibold text-slate-900" x-text="draftTargetLabel(sm)"></span>
                                                    <span x-show="sm.edited_at" class="text-[10px] text-slate-400">(edited)</span>
                                                </div>
                                                <div class="flex shrink-0 items-center gap-2">
                                                    <span class="text-[11px] font-medium text-indigo-600 opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100" x-text="jumpingToMessageId === sm.id ? 'Jumping...' : 'Jump to message →'"></span>
                                                    <span class="text-[11px] text-slate-400" x-text="formatLocalDateLabel(sm.created_at) + ' · ' + formatLocalTime(sm.created_at)"></span>
                                                </div>
                                            </div>
                                            <p class="mt-1 line-clamp-2 whitespace-pre-wrap break-words text-sm text-slate-600" x-text="sm.body"></p>
                                        </button>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- Inline "New message / Start DM or Group chat" View -->
                <template x-if="!viewingSaved && !viewingDrafts && composingNew">
                    <div class="flex flex-1 flex-col overflow-hidden" x-transition.opacity.duration.150ms>
                        <header class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 px-4 lg:px-6">
                            <div class="flex items-center gap-2">
                                <button type="button" @click="sidebarOpen = !sidebarOpen" class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 lg:hidden" aria-label="Toggle sidebar">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                                </button>
                                <h1 class="text-[15px] font-bold text-slate-900" x-text="selectedGroupUsers.length > 1 ? 'New group chat' : 'New message'"></h1>
                            </div>
                            <button
                                @click="composingNew = false; selectedGroupUsers = []; groupChatName = ''"
                                class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                title="Close"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </header>

                        <!-- To: Input Bar with multi-user chips & scope filter -->
                        <div class="relative border-b border-slate-100 px-6 py-3 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-medium text-slate-400">To:</span>
                                <template x-for="su in selectedGroupUsers" :key="'sel-u-' + su.id">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-800">
                                        <span x-text="su.name"></span>
                                        <button type="button" @click="toggleGroupUserSelection(su)" class="text-slate-400 hover:text-slate-700" aria-label="Remove user">&times;</button>
                                    </span>
                                </template>
                                <input
                                    type="text"
                                    x-ref="newMsgInput"
                                    x-model="userSearch"
                                    @input.debounce.200ms="searchUsers()"
                                    @keydown.escape="composingNew = false"
                                    placeholder="#channel, department, @person, or select multiple for group DM"
                                    class="min-w-[180px] flex-1 bg-transparent text-sm text-slate-900 placeholder-slate-400 focus:outline-none"
                                />
                            </div>

                            <div x-show="selectedGroupUsers.length === 0" class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                <button
                                    type="button"
                                    @click="newMessageCategory = 'all'"
                                    :class="newMessageCategory === 'all' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
                                    class="rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                                >All</button>
                                <button
                                    type="button"
                                    @click="newMessageCategory = 'people'"
                                    :class="newMessageCategory === 'people' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
                                    class="rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                                >People</button>
                                <button
                                    type="button"
                                    @click="newMessageCategory = 'channels'"
                                    :class="newMessageCategory === 'channels' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
                                    class="rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                                >Channels</button>
                                <button
                                    x-show="departments.length > 0"
                                    type="button"
                                    @click="newMessageCategory = 'departments'"
                                    :class="newMessageCategory === 'departments' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
                                    class="rounded-lg px-2.5 py-1 text-[11px] font-medium transition"
                                >Departments</button>
                            </div>

                            <div x-show="selectedGroupUsers.length > 0" class="flex flex-wrap items-center gap-2 pt-1">
                                <input
                                    x-show="selectedGroupUsers.length > 1"
                                    type="text"
                                    x-model="groupChatName"
                                    placeholder="Group name (optional)"
                                    class="flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                                />
                                <button
                                    type="button"
                                    :disabled="startingConversation"
                                    @click="startSelectedConversation()"
                                    style="background-color: var(--relay-primary);"
                                    class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                                    x-text="startingConversation ? 'Starting...' : (selectedGroupUsers.length > 1 ? 'Start group chat (' + selectedGroupUsers.length + ')' : 'Start DM')"
                                ></button>
                            </div>
                        </div>

                        <!-- Matching Channels, Departments & People List -->
                        <div class="relay-scroll flex-1 overflow-y-auto p-5">
                            <div class="mx-auto max-w-3xl rounded-2xl border border-slate-200/80 bg-slate-50/40 p-2">
                                <template x-if="selectedGroupUsers.length === 0 && (newMessageCategory === 'all' || newMessageCategory === 'channels') && newMessageChannels().length > 0">
                                    <div class="mb-1">
                                        <p class="px-3.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Channels</p>
                                        <template x-for="ch in newMessageChannels()" :key="'nm-ch-' + ch.id">
                                            <button
                                                type="button"
                                                :disabled="startingConversation"
                                                @click="openOrJoinChannelFromComposer(ch)"
                                                class="flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-left transition duration-100 hover:bg-white hover:shadow-2xs disabled:opacity-50"
                                            >
                                                <span class="flex items-center gap-2.5 min-w-0">
                                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-200/70 font-mono text-xs text-slate-600" x-text="ch.visibility === 'private' ? '🔒' : '#'"></span>
                                                    <span class="truncate text-sm font-medium text-slate-900" x-text="ch.name"></span>
                                                    <span x-show="ch.description" class="hidden truncate text-xs text-slate-400 sm:inline" x-text="ch.description"></span>
                                                </span>
                                                <span
                                                    :class="ch.is_member ? 'border-slate-200 text-slate-500' : 'border-emerald-200 bg-emerald-50 text-emerald-700'"
                                                    class="ml-2 shrink-0 rounded-md border px-2 py-0.5 text-[10px] font-medium"
                                                    x-text="ch.is_member ? 'Channel' : 'Join & open'"
                                                ></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="selectedGroupUsers.length === 0 && (newMessageCategory === 'all' || newMessageCategory === 'departments') && newMessageDepartments().length > 0">
                                    <div class="mb-1">
                                        <p class="px-3.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">Departments</p>
                                        <template x-for="dept in newMessageDepartments()" :key="'nm-dept-' + dept.id">
                                            <button
                                                type="button"
                                                :disabled="startingConversation || (dept.other_member_count !== undefined && dept.other_member_count === 0)"
                                                @click="startDepartmentConversation(dept)"
                                                class="flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-left transition duration-100 hover:bg-white hover:shadow-2xs disabled:cursor-not-allowed disabled:opacity-50"
                                            >
                                                <span class="flex items-center gap-2.5 min-w-0">
                                                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-xs font-bold text-indigo-600">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                        </svg>
                                                    </span>
                                                    <span class="truncate text-sm font-medium text-slate-900" x-text="dept.name"></span>
                                                    <span class="text-xs text-slate-400" x-text="(dept.member_count ?? 0) + ' members'"></span>
                                                </span>
                                                <span class="ml-2 shrink-0 rounded-md border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-700">
                                                    Department
                                                </span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="(selectedGroupUsers.length > 0 || newMessageCategory === 'all' || newMessageCategory === 'people') && userResults.length > 0">
                                    <div>
                                        <p x-show="selectedGroupUsers.length === 0" class="px-3.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">People</p>
                                        <template x-for="u in userResults" :key="'nm-u-' + u.id">
                                            <div class="flex items-center justify-between rounded-xl px-3.5 py-2.5 transition duration-100 hover:bg-white hover:shadow-2xs">
                                                <button
                                                    type="button"
                                                    :disabled="startingConversation"
                                                    @click="selectedGroupUsers.length > 0 ? toggleGroupUserSelection(u) : startDmWith(u)"
                                                    class="flex flex-1 items-center gap-2.5 min-w-0 text-left disabled:opacity-50"
                                                >
                                                    <span class="relative shrink-0">
                                                        <template x-if="u.avatar">
                                                            <img :src="u.avatar" :alt="u.name" class="h-6 w-6 rounded-full object-cover" />
                                                        </template>
                                                        <template x-if="!u.avatar">
                                                            <span
                                                                :style="`background-color: ${avatarColor(u.id)}`"
                                                                class="flex h-6 w-6 items-center justify-center rounded-full text-[10px] font-semibold text-white"
                                                                x-text="u.initials"
                                                            ></span>
                                                        </template>
                                                        <span
                                                            :class="presenceDotClass(u.id, 'border-white')"
                                                            class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"
                                                        ></span>
                                                    </span>
                                                    <span class="truncate text-sm font-medium text-slate-900" x-text="u.name"></span>
                                                    <span x-show="userStatusEmoji(u.id) || userStatusText(u.id)" class="truncate text-xs text-slate-500" x-text="(userStatusEmoji(u.id) || '') + ' ' + (userStatusText(u.id) || '')"></span>
                                                    <span class="truncate text-xs text-slate-400" x-text="u.email || ''"></span>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click.stop="toggleGroupUserSelection(u)"
                                                    :class="isGroupUserSelected(u.id) ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-900'"
                                                    class="ml-2 shrink-0 rounded-lg border px-2.5 py-0.5 text-[10px] font-medium transition"
                                                    x-text="isGroupUserSelected(u.id) ? 'Selected' : '+ Group'"
                                                ></button>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <div
                                    x-show="searchingUsers"
                                    class="py-6 text-center text-xs text-slate-400"
                                >
                                    Searching people...
                                </div>

                                <div
                                    x-show="!searchingUsers && newMessageEmptyState()"
                                    class="py-10 text-center text-xs text-slate-400"
                                >
                                    No matching channels, departments, or people found.
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Active Channel / DM View -->
                <template x-if="!viewingSaved && !viewingDrafts && !composingNew">
                    <div class="flex flex-1 overflow-hidden min-w-0">
                    <div class="flex flex-1 flex-col overflow-hidden min-w-0">
                        <!-- Channel / DM Header -->
                        <header class="flex h-13 shrink-0 items-center justify-between gap-2 border-b border-slate-100 px-4 lg:px-5">
                            <div class="flex items-center gap-2 min-w-0">
                                <button
                                    type="button"
                                    @click="sidebarOpen = !sidebarOpen"
                                    class="rounded-lg p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 lg:hidden"
                                    aria-label="Toggle sidebar"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                                    </svg>
                                </button>
                            <template x-if="activeItem">
                                <button
                                    type="button"
                                    @click="openDetailsDrawer()"
                                    aria-haspopup="dialog"
                                    :aria-expanded="showDetailsDrawer"
                                    aria-label="Open conversation details"
                                    class="group flex items-center gap-2.5 min-w-0 rounded-xl px-2 py-1 text-left transition hover:bg-slate-100/70 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                >
                                    <template x-if="activeType === 'channel'">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs font-semibold text-slate-500" x-text="activeItem.visibility === 'private' ? '🔒' : '#'"></span>
                                    </template>
                                    <template x-if="activeType === 'dm'">
                                        <div class="relative shrink-0">
                                            <template x-if="activeItem.is_group">
                                                <div class="relative h-6 w-6">
                                                    <div
                                                        :style="`background-color: ${avatarColor(groupAvatarMembers(activeItem)[0]?.id || activeItem.id)}`"
                                                        class="absolute left-0 top-0 flex h-4 w-4 items-center justify-center overflow-hidden rounded-full text-[8px] font-bold text-white ring-1 ring-white"
                                                    >
                                                        <template x-if="groupAvatarMembers(activeItem)[0]?.avatar">
                                                            <img :src="groupAvatarMembers(activeItem)[0].avatar" :alt="groupAvatarMembers(activeItem)[0].name" class="h-full w-full object-cover" />
                                                        </template>
                                                        <template x-if="!groupAvatarMembers(activeItem)[0]?.avatar">
                                                            <span x-text="groupAvatarMembers(activeItem)[0]?.initials || 'G'"></span>
                                                        </template>
                                                    </div>
                                                    <div
                                                        :style="`background-color: ${avatarColor(groupAvatarMembers(activeItem)[1]?.id || (activeItem.id + 3))}`"
                                                        class="absolute bottom-0 right-0 flex h-4 w-4 items-center justify-center overflow-hidden rounded-full text-[8px] font-bold text-white ring-1 ring-white"
                                                    >
                                                        <template x-if="groupAvatarMembers(activeItem)[1]?.avatar">
                                                            <img :src="groupAvatarMembers(activeItem)[1].avatar" :alt="groupAvatarMembers(activeItem)[1].name" class="h-full w-full object-cover" />
                                                        </template>
                                                        <template x-if="!groupAvatarMembers(activeItem)[1]?.avatar">
                                                            <span x-text="groupAvatarMembers(activeItem)[1]?.initials || activeItem.participant_count"></span>
                                                        </template>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="!activeItem.is_group">
                                                <div>
                                                    <template x-if="activeItem.other_user?.avatar">
                                                        <img :src="activeItem.other_user.avatar" :alt="activeItem.other_user.name" class="h-6 w-6 rounded-full object-cover" />
                                                    </template>
                                                    <template x-if="!activeItem.other_user?.avatar">
                                                        <div
                                                            :style="`background-color: ${avatarColor(activeItem.other_user?.id || 1)}`"
                                                            class="flex h-6 w-6 items-center justify-center rounded-full text-[10px] font-semibold text-white"
                                                            x-text="activeItem.other_user?.initials || '?'"
                                                        ></div>
                                                    </template>
                                                    <span
                                                        :class="presenceDotClass(activeItem.other_user?.id, 'border-white')"
                                                        class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"
                                                    ></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <h1 class="truncate text-[15px] font-bold tracking-tight text-slate-900" x-text="activeTitle()"></h1>

                                    <span
                                        x-show="currentNotificationLevel() === 'muted'"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-500"
                                        title="Notifications muted"
                                    >
                                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/>
                                        </svg>
                                        <span>Muted</span>
                                    </span>

                                    <span
                                        x-show="currentNotificationLevel() === 'mentions'"
                                        class="hidden shrink-0 rounded-full bg-indigo-50 px-2 py-0.5 text-[10px] font-medium text-indigo-600 sm:inline-block"
                                    >@ Mentions</span>

                                    <template x-if="activeType === 'dm' && !activeItem.is_group && activeItem.other_user">
                                        <div class="hidden items-center gap-2 sm:flex">
                                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] capitalize text-slate-600" x-text="presenceLabel(activeItem.other_user.id)"></span>
                                            <span
                                                x-show="userStatusEmoji(activeItem.other_user.id) || userStatusText(activeItem.other_user.id)"
                                                class="truncate text-xs text-slate-400"
                                                x-text="((userStatusEmoji(activeItem.other_user.id) || '') + ' ' + (userStatusText(activeItem.other_user.id) || '')).trim()"
                                            ></span>
                                        </div>
                                    </template>

                                    <template x-if="activeType === 'dm' && activeItem.is_group">
                                        <span
                                            class="hidden rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] text-slate-600 sm:inline-block"
                                            x-text="activeItem.participant_count + ' members'"
                                        ></span>
                                    </template>

                                    <template x-if="activeType === 'channel' && activeItem.post_policy === 'admins_only'">
                                        <span class="shrink-0 rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-amber-200">
                                            Announcements
                                        </span>
                                    </template>

                                    <p
                                        x-show="activeType === 'channel' && activeItem.description"
                                        class="hidden truncate pl-1 text-xs text-slate-400 md:block"
                                        x-text="activeItem.description"
                                    ></p>

                                    <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition group-hover:text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>
                            </template>

                            <template x-if="!activeItem">
                                <h1 class="text-[15px] font-bold text-slate-900">{{ $theme['app_name'] ?? 'Relay' }}</h1>
                            </template>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click.stop="openGlobalSearch(); $nextTick(() => $refs.globalSearchInput?.focus?.())"
                                    class="hidden items-center gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-2.5 py-1 text-xs text-slate-400 transition hover:border-slate-300 hover:bg-white hover:text-slate-700 sm:inline-flex"
                                    title="Search (Ctrl+K)"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                    </svg>
                                    <span>Search</span>
                                    <kbd class="rounded bg-slate-200/70 px-1 py-0.2 font-mono text-[9px] text-slate-500">⌘K</kbd>
                                </button>
                                <template x-if="activeItem">
                                    <button
                                        type="button"
                                        @click="openDetailsDrawer()"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/80 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition duration-150 hover:bg-slate-50 hover:text-slate-900 active:scale-95"
                                        title="Conversation details"
                                        aria-label="Conversation details"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        <span class="hidden sm:inline">Details</span>
                                    </button>
                                </template>
                                <template x-if="activeType === 'channel' && activeItem">
                                    <div class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="openChannelMembersModal(activeItem)"
                                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/80 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition duration-150 hover:bg-slate-50 hover:text-slate-900 active:scale-95"
                                            title="Channel members"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                            <span x-text="activeItem.member_count || 0"></span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openLeaveChannelModal(activeItem)"
                                            class="inline-flex items-center gap-1 rounded-xl border border-slate-200/80 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition duration-150 hover:border-red-200 hover:bg-red-50 hover:text-red-600 active:scale-95"
                                            title="Leave channel"
                                        >
                                            <span>Leave</span>
                                        </button>
                                    </div>
                                </template>
                                <template x-if="currentUser.is_admin && activeType === 'channel' && activeItem">
                                    <button
                                        @click="openEditChannelModal(activeItem)"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200/80 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition duration-150 hover:bg-slate-50 hover:text-slate-900 active:scale-95"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        Settings
                                    </button>
                                </template>
                            </div>
                        </header>

                        <!-- Messages / Pins Tab Bar -->
                        <div x-show="activeItem" class="flex shrink-0 items-center gap-2 border-b border-slate-100 bg-slate-50/40 px-4 py-1.5 lg:px-5">
                            <button
                                type="button"
                                @click="activeTab = 'messages'"
                                :class="activeTab === 'messages' ? 'bg-white text-slate-900 shadow-2xs ring-1 ring-slate-200/80 font-semibold' : 'text-slate-500 hover:text-slate-800'"
                                class="flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                </svg>
                                <span>Messages</span>
                            </button>
                            <button
                                type="button"
                                @click="openPinsTab()"
                                :class="activeTab === 'pins' ? 'bg-white text-slate-900 shadow-2xs ring-1 ring-slate-200/80 font-semibold' : 'text-slate-500 hover:text-slate-800'"
                                class="flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 3l5 5-4 4v5l-3-3-6 6-2-2 6-6-3-3h5l4-4z"/>
                                </svg>
                                <span>Pins</span>
                                <span
                                    x-show="pinnedMessages().length > 0"
                                    class="rounded-full bg-slate-200/70 px-1.5 py-0.2 text-[10px] font-semibold tabular-nums text-slate-700"
                                    x-text="pinnedMessages().length"
                                ></span>
                            </button>
                        </div>

                        <!-- Empty State -->
                        <div x-show="!activeItem" class="flex flex-1 flex-col items-center justify-center p-8 text-center">
                            <div
                                style="background-color: var(--relay-primary);"
                                class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl text-xl font-bold text-white shadow-lg shadow-slate-900/10"
                            >
                                {{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}
                            </div>
                            <h2 class="text-base font-semibold text-slate-900">Welcome to {{ $theme['app_name'] ?? 'Relay' }}</h2>
                            <p class="mt-1 max-w-xs text-xs text-slate-500">
                                Select a channel or start a direct message from the sidebar.
                            </p>
                        </div>

                        <!-- Pins Tab View -->
                        <div
                            x-show="activeItem && activeTab === 'pins'"
                            class="relay-scroll flex-1 overflow-y-auto p-6"
                        >
                            <div x-show="loadingPins" class="flex items-center justify-center py-12 text-xs text-slate-400">
                                Loading pinned messages...
                            </div>

                            <div x-show="!loadingPins && pinsError" class="mx-auto max-w-xl rounded-2xl border border-red-200 bg-red-50 p-4 text-center">
                                <p class="text-xs text-red-700" x-text="pinsError"></p>
                                <button type="button" @click="loadPinsForActive()" class="mt-2 rounded-xl border border-red-200 bg-white px-3 py-1 text-xs text-red-700 hover:bg-red-50">Retry</button>
                            </div>

                            <div x-show="!loadingPins && !pinsError && pinnedMessages().length === 0" class="flex flex-col items-center justify-center py-16 text-center">
                                <p class="text-sm font-medium text-slate-700">No pinned messages yet</p>
                                <p class="mt-1 text-xs text-slate-400">Hover any message and click the pin icon to pin it here.</p>
                            </div>

                            <div x-show="!loadingPins && !pinsError && pinnedMessages().length > 0" class="mx-auto max-w-3xl space-y-3">
                                <template x-for="pmsg in pinnedMessages()" :key="'pin-' + pmsg.id">
                                    <div class="group rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 transition hover:border-slate-300 hover:bg-white">
                                        <div class="flex items-start justify-between gap-3">
                                            <button
                                                type="button"
                                                @click="jumpToPinnedMessage(pmsg)"
                                                :disabled="jumpingToMessageId === pmsg.id"
                                                class="flex flex-1 items-start gap-2.5 text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40 rounded-xl"
                                            >
                                                <div
                                                    :style="`background-color: ${avatarColor(pmsg.sender_id)}`"
                                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                                                    x-text="pmsg.sender?.initials || '?'"
                                                ></div>
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="text-sm font-semibold text-slate-900" x-text="pmsg.sender?.name || 'Unknown User'"></span>
                                                        <span class="text-[11px] text-slate-400" x-text="formatLocalDateLabel(pmsg.created_at) + ' · ' + formatLocalTime(pmsg.created_at)"></span>
                                                        <span class="ml-auto text-[11px] font-medium text-indigo-600 opacity-0 transition group-hover:opacity-100 group-focus-within:opacity-100" x-text="jumpingToMessageId === pmsg.id ? 'Jumping...' : 'Jump to message →'"></span>
                                                    </div>
                                                    <div class="relay-message-body mt-2 text-[14px] leading-relaxed text-slate-700">
                                                        <span class="whitespace-pre-wrap break-words" x-html="formatMessageBody(pmsg.body, pmsg.mentions)"></span>
                                                    </div>
                                                </div>
                                            </button>
                                            <button
                                                type="button"
                                                @click.stop="togglePinMessage(pmsg)"
                                                class="shrink-0 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] text-slate-500 transition hover:bg-slate-100 hover:text-slate-900"
                                            >
                                                Unpin
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div x-show="!loadingMessages && hasMoreNewer" class="mt-3 flex items-center justify-center gap-2 px-5 pb-1">
                                <button
                                    type="button"
                                    :disabled="loadingNewerMessages"
                                    @click="loadNewerMessages()"
                                    class="rounded-full border border-slate-200 bg-white px-3.5 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:opacity-50"
                                    x-text="loadingNewerMessages ? 'Loading newer...' : 'Load newer messages'"
                                ></button>
                                <button
                                    type="button"
                                    @click="jumpToLatestMessages()"
                                    style="background-color: var(--relay-primary);"
                                    class="rounded-full px-3.5 py-1 text-xs font-medium text-white transition hover:opacity-90"
                                >
                                    Jump to latest
                                </button>
                            </div>
                        </div>

                        <!-- Message Feed -->
                        <div
                            x-show="activeItem && activeTab === 'messages'"
                            x-ref="messageFeed"
                            class="relay-scroll flex-1 overflow-y-auto py-4"
                        >
                            <div x-show="loadingMessages" class="flex items-center justify-center py-12 text-xs text-slate-400">
                                Loading messages...
                            </div>

                            <div x-show="!loadingMessages && hasMoreOlder" class="flex justify-center pb-3">
                                <button
                                    type="button"
                                    :disabled="loadingOlderMessages"
                                    @click="loadOlderMessages()"
                                    class="rounded-full border border-slate-200 bg-white px-3.5 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:opacity-50"
                                    x-text="loadingOlderMessages ? 'Loading older...' : 'Load older messages'"
                                ></button>
                            </div>

                            <div x-show="!loadingMessages && messages.length === 0" class="flex flex-col items-center justify-center py-16 text-center">
                                <p class="text-sm font-medium text-slate-700">No messages yet</p>
                                <p class="mt-1 text-xs text-slate-400">Start the conversation below.</p>
                            </div>

                            <div>
                                <template x-for="(msg, index) in messages" :key="'msg-' + msg.id">
                                    <div class="relay-msg-enter" :class="{ 'relative z-30': activeReactionPickerId === msg.id || activeMoreMenuId === msg.id }">
                                        <!-- Date Divider Pill -->
                                        <div x-show="shouldShowDateDivider(index)" class="my-4 flex items-center gap-3 px-6">
                                            <div class="h-px flex-1 bg-slate-100"></div>
                                            <span class="rounded-full border border-slate-200/80 bg-slate-50 px-3 py-0.5 text-[11px] font-medium text-slate-500" x-text="formatLocalDateLabel(msg.created_at)"></span>
                                            <div class="h-px flex-1 bg-slate-100"></div>
                                        </div>

                                        <!-- Manual Unread Marker Divider -->
                                        <div x-show="unreadFromMessageId === msg.id" class="my-2 flex items-center gap-3 px-6" role="status" aria-label="Unread messages start here">
                                            <div class="h-px flex-1 bg-rose-200"></div>
                                            <span class="rounded-full bg-rose-50 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-rose-600 ring-1 ring-rose-200">New / Unread</span>
                                            <div class="h-px flex-1 bg-rose-200"></div>
                                        </div>

                                        <!-- Message Row -->
                                        <div
                                            :id="'relay-msg-' + msg.id"
                                            :data-message-id="msg.id"
                                            tabindex="0"
                                            @mouseenter="hoveredMessageId = msg.id"
                                            @mouseleave="if (hoveredMessageId === msg.id) hoveredMessageId = null"
                                            @focusin="focusedMessageId = msg.id"
                                            :class="[isGroupedWithPrevious(index) ? 'py-0.5' : 'mt-2.5 py-1.5', highlightedMessageId === msg.id ? 'relay-msg-highlight ring-2 ring-amber-400/70 bg-amber-50' : '']"
                                            class="group relative flex items-start gap-3.5 px-6 transition-colors duration-150 hover:bg-slate-50/80 focus:outline-none focus-within:bg-slate-50/60"
                                        >
                                            <!-- Hover / Keyboard-Focusable Action Bar (Top-Right) -->
                                            <div
                                                role="toolbar"
                                                aria-label="Message actions"
                                                :class="(activeReactionPickerId === msg.id || activeMoreMenuId === msg.id) ? 'pointer-events-auto opacity-100' : 'pointer-events-none opacity-0 group-hover:pointer-events-auto group-hover:opacity-100 group-focus-within:pointer-events-auto group-focus-within:opacity-100'"
                                                class="absolute right-6 -top-3 z-20 flex items-center gap-0.5 rounded-xl border border-slate-200/90 bg-white p-0.5 shadow-md shadow-slate-900/5 transition-opacity duration-150"
                                            >
                                                <!-- Add Reaction (Emoji) -->
                                                <div class="relative" @click.away="if (activeReactionPickerId === msg.id) closeReactionPicker()">
                                                    <button
                                                        type="button"
                                                        @click.stop="toggleMessageReactionPicker(msg)"
                                                        :aria-expanded="activeReactionPickerId === msg.id"
                                                        :class="activeReactionPickerId === msg.id ? 'bg-slate-100 text-slate-900' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-800'"
                                                        class="rounded-lg p-1.5 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                        title="Add reaction"
                                                        aria-label="Add reaction"
                                                    >
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                        </svg>
                                                    </button>

                                                    <div
                                                        x-show="activeReactionPickerId === msg.id"
                                                        x-cloak
                                                        role="dialog"
                                                        aria-label="Pick a reaction"
                                                        class="absolute right-0 top-8 z-40 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10"
                                                    >
                                                        <div class="flex items-center gap-0.5">
                                                            <template x-for="emoji in quickReactionEmojis" :key="'qr-' + msg.id + '-' + emoji">
                                                                <button
                                                                    type="button"
                                                                    @click="toggleReaction(msg, emoji); closeReactionPicker()"
                                                                    class="flex h-7 w-7 items-center justify-center rounded-lg text-sm transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                                    :title="'React with ' + emoji"
                                                                    :aria-label="'React with ' + emoji"
                                                                    x-text="emoji"
                                                                ></button>
                                                            </template>
                                                            <button
                                                                type="button"
                                                                @click.stop="showFullReactionPicker = !showFullReactionPicker"
                                                                class="flex h-7 w-7 items-center justify-center rounded-lg text-xs font-semibold text-slate-400 transition hover:bg-slate-100 hover:text-slate-800"
                                                                title="More emojis"
                                                                aria-label="More emojis"
                                                            >+</button>
                                                        </div>
                                                        <div x-show="showFullReactionPicker" class="mt-1.5 border-t border-slate-100 pt-1.5">
                                                            <emoji-picker
                                                                class="relay-emoji light"
                                                                @emoji-click="toggleReaction(msg, $event.detail.unicode); closeReactionPicker()"
                                                            ></emoji-picker>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Reply in Thread -->
                                                <button
                                                    type="button"
                                                    @click="openThread(msg)"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                    title="Reply in thread"
                                                    aria-label="Reply in thread"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                                    </svg>
                                                </button>

                                                <!-- Forward / Share Message -->
                                                <button
                                                    type="button"
                                                    @click="openForwardModal(msg)"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                    title="Forward message"
                                                    aria-label="Forward message"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 5l7 7-7 7M5 5l7 7-7 7"/>
                                                    </svg>
                                                </button>

                                                <!-- More Actions (⋮) -->
                                                <div class="relative" @click.away="if (activeMoreMenuId === msg.id) { activeMoreMenuId = null; activeReminderMenuId = null; }">
                                                    <button
                                                        type="button"
                                                        @click.stop="toggleMoreMenu(msg)"
                                                        aria-haspopup="menu"
                                                        :aria-expanded="activeMoreMenuId === msg.id"
                                                        :class="activeMoreMenuId === msg.id ? 'bg-slate-100 text-slate-900' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-800'"
                                                        class="rounded-lg p-1.5 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                        title="More actions"
                                                        aria-label="More message actions"
                                                    >
                                                        <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 20 20">
                                                            <path d="M10 6a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3zm0 5.5a1.5 1.5 0 110-3 1.5 1.5 0 010 3z"/>
                                                        </svg>
                                                    </button>

                                                    <div
                                                        x-show="activeMoreMenuId === msg.id"
                                                        x-cloak
                                                        role="menu"
                                                        aria-label="Message options"
                                                        class="absolute right-0 top-8 z-40 w-64 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10"
                                                    >
                                                        <!-- Get notified about new replies -->
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="toggleThreadSubscription(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span x-text="msg.thread_subscribed ? 'Turn off reply notifications' : 'Get notified about new replies'"></span>
                                                            <span
                                                                :class="msg.thread_subscribed ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-100 text-slate-500'"
                                                                class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-medium"
                                                                x-text="msg.thread_subscribed ? 'On' : 'Off'"
                                                            ></span>
                                                        </button>

                                                        <!-- Mark unread (U) -->
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="markMessageUnread(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span>Mark unread</span>
                                                            <kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">U</kbd>
                                                        </button>

                                                        <!-- Add to saved (Ctrl+Shift+S) -->
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="toggleSaveMessage(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span x-text="isMessageSaved(msg) ? 'Remove from saved' : 'Add to saved'"></span>
                                                            <kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">Ctrl+Shift+S</kbd>
                                                        </button>

                                                        <!-- Add a reminder (>) -->
                                                        <div class="relative">
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                aria-haspopup="menu"
                                                                :aria-expanded="activeReminderMenuId === msg.id"
                                                                @click.stop="activeReminderMenuId = (activeReminderMenuId === msg.id ? null : msg.id)"
                                                                @mouseenter="activeReminderMenuId = msg.id"
                                                                class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                            >
                                                                <span>Remind me about this</span>
                                                                <span class="text-slate-400">&rsaquo;</span>
                                                            </button>

                                                            <div
                                                                x-show="activeReminderMenuId === msg.id"
                                                                x-cloak
                                                                role="menu"
                                                                aria-label="Reminder presets"
                                                                class="mt-1 space-y-0.5 rounded-xl border border-slate-200 bg-slate-50 p-1"
                                                            >
                                                                <template x-for="rp in reminderPresets()" :key="'rem-p-' + msg.id + '-' + rp.label">
                                                                    <button
                                                                        type="button"
                                                                        role="menuitem"
                                                                        @click="createReminder(msg, rp.iso); activeMoreMenuId = null; activeReminderMenuId = null"
                                                                        class="flex w-full items-center justify-between rounded-lg px-2 py-1 text-left text-[11px] text-slate-700 transition hover:bg-white"
                                                                        x-text="rp.label"
                                                                    ></button>
                                                                </template>
                                                                <button
                                                                    type="button"
                                                                    role="menuitem"
                                                                    @click="openCustomReminderModal(msg); activeMoreMenuId = null; activeReminderMenuId = null"
                                                                    class="w-full rounded-lg border-t border-slate-200/70 px-2 py-1 pt-1.5 text-left text-[11px] font-medium text-indigo-600 transition hover:bg-white"
                                                                >Custom date &amp; time...</button>
                                                            </div>
                                                        </div>

                                                        <!-- Copy link (L) -->
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="copyMessageLink(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span>Copy link</span>
                                                            <kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">L</kbd>
                                                        </button>

                                                        <!-- Create a code channel (</>) -->
                                                        <button
                                                            x-show="canCreateCodeChannel"
                                                            type="button"
                                                            role="menuitem"
                                                            @click="openCodeChannelModal(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span>Create a code channel</span>
                                                            <kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-slate-500">&lt;/&gt;</kbd>
                                                        </button>

                                                        <!-- Connect to apps (>) -->
                                                        <div class="relative">
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                aria-haspopup="menu"
                                                                :aria-expanded="activeAppsMenuId === msg.id"
                                                                @click.stop="activeAppsMenuId = (activeAppsMenuId === msg.id ? null : msg.id); activeReminderMenuId = null"
                                                                @mouseenter="activeAppsMenuId = msg.id; activeReminderMenuId = null"
                                                                class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                            >
                                                                <span>Connect to apps</span>
                                                                <span class="text-slate-400">&rsaquo;</span>
                                                            </button>

                                                            <div
                                                                x-show="activeAppsMenuId === msg.id"
                                                                x-cloak
                                                                role="menu"
                                                                aria-label="Workspace app shortcuts"
                                                                class="mt-1 space-y-0.5 rounded-xl border border-slate-200 bg-slate-50 p-1"
                                                            >
                                                                <template x-for="act in appActions" :key="'app-act-' + msg.id + '-' + act.id">
                                                                    <button
                                                                        type="button"
                                                                        role="menuitem"
                                                                        @click="triggerAppShortcutFromMenu(msg, act); activeMoreMenuId = null; activeAppsMenuId = null"
                                                                        class="flex w-full items-center justify-between gap-2 rounded-lg px-2 py-1 text-left text-[11px] text-slate-700 transition hover:bg-white"
                                                                    >
                                                                        <span class="truncate" x-text="act.label"></span>
                                                                        <span class="shrink-0 text-[10px] text-slate-400" x-text="act.app_name"></span>
                                                                    </button>
                                                                </template>
                                                                <p x-show="appActions.length === 0" class="px-2 py-1.5 text-[11px] text-slate-400">
                                                                    No workspace apps connected yet.
                                                                </p>
                                                                <button
                                                                    type="button"
                                                                    role="menuitem"
                                                                    @click="openAppShortcutsModal(msg); activeMoreMenuId = null; activeAppsMenuId = null"
                                                                    class="w-full rounded-lg border-t border-slate-200/70 px-2 py-1 pt-1.5 text-left text-[11px] font-medium text-indigo-600 transition hover:bg-white"
                                                                    x-text="appActions.length === 0 ? 'Configure app shortcuts...' : 'All app shortcuts...'"
                                                                ></button>
                                                            </div>
                                                        </div>

                                                        <hr class="my-1 border-slate-100" />

                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="togglePinMessage(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span x-text="msg.is_pinned ? 'Unpin message' : 'Pin message'"></span>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            role="menuitem"
                                                            @click="copyMessage(msg); activeMoreMenuId = null"
                                                            class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            <span x-text="copiedId === msg.id ? 'Copied!' : 'Copy text'"></span>
                                                        </button>
                                                        <template x-if="msg.sender_id === currentUser.id">
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="startEditMessage(msg); activeMoreMenuId = null"
                                                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-slate-700 transition hover:bg-slate-100"
                                                            >
                                                                <span>Edit message</span>
                                                            </button>
                                                        </template>
                                                        <template x-if="msg.sender_id === currentUser.id || currentUser.is_admin">
                                                            <button
                                                                type="button"
                                                                role="menuitem"
                                                                @click="openDeleteMessageModal(msg); activeMoreMenuId = null"
                                                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-red-600 transition hover:bg-red-50"
                                                            >
                                                                <span>Delete message</span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Left Avatar or Hover Timestamp -->
                                            <template x-if="!isGroupedWithPrevious(index)">
                                                <div class="relative mt-0.5 w-9 shrink-0">
                                                    <template x-if="msg.sender.avatar">
                                                        <img :src="msg.sender.avatar" :alt="msg.sender.name" class="h-9 w-9 rounded-full object-cover" />
                                                    </template>
                                                    <template x-if="!msg.sender.avatar">
                                                        <div
                                                            :style="`background-color: ${avatarColor(msg.sender_id)}`"
                                                            class="flex h-9 w-9 items-center justify-center rounded-full text-white shadow-xs"
                                                            :title="msg.sender.name"
                                                        >
                                                            <span class="text-xs font-semibold" x-text="msg.sender.initials"></span>
                                                        </div>
                                                    </template>
                                                    <span
                                                        :class="presenceDotClass(msg.sender_id, 'border-white')"
                                                        class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"
                                                        :title="presenceLabel(msg.sender_id)"
                                                    ></span>
                                                </div>
                                            </template>
                                            <template x-if="isGroupedWithPrevious(index)">
                                                <div class="flex w-9 shrink-0 items-center justify-end pt-1">
                                                    <span class="opacity-0 whitespace-nowrap text-[10px] tabular-nums text-slate-400 transition-opacity duration-150 group-hover:opacity-100 group-focus-within:opacity-100" x-text="formatLocalTime(msg.created_at)"></span>
                                                </div>
                                            </template>

                                            <!-- Message Content or Inline Edit Box -->
                                            <div class="min-w-0 flex-1">
                                                <div x-show="!isGroupedWithPrevious(index)" class="flex items-baseline gap-2">
                                                    <span class="text-[14px] font-semibold text-slate-900" x-text="msg.sender.name"></span>
                                                    <span
                                                        x-show="userStatusEmoji(msg.sender_id)"
                                                        class="text-xs"
                                                        x-text="userStatusEmoji(msg.sender_id)"
                                                        :title="userStatusText(msg.sender_id)"
                                                    ></span>
                                                    <span class="text-[11px] tabular-nums text-slate-400" x-text="formatLocalTime(msg.created_at)"></span>
                                                    <span x-show="msg.is_pinned" class="rounded-md bg-amber-50 px-1.5 py-0.2 text-[10px] font-medium text-amber-700 ring-1 ring-amber-200/70">Pinned</span>
                                                    <span x-show="isMessageSaved(msg)" class="rounded-md bg-sky-50 px-1.5 py-0.2 text-[10px] font-medium text-sky-700 ring-1 ring-sky-200/70">Saved</span>
                                                    <span x-show="msg.thread_subscribed" class="rounded-md bg-indigo-50 px-1.5 py-0.2 text-[10px] font-medium text-indigo-700 ring-1 ring-indigo-200/70">Following</span>
                                                </div>

                                                <!-- Normal Rendered Message -->
                                                <template x-if="editingMessageId !== msg.id">
                                                    <div>
                                                        <div x-show="msg.body || !msg.forward_metadata" class="relay-message-body mt-0.5 break-words text-[14px] leading-relaxed text-slate-700 select-text"><span class="whitespace-pre-wrap" x-html="formatMessageBody(msg.body, msg.mentions)"></span><span x-show="msg.edited_at" class="ml-1 text-[11px] text-slate-400">(edited)</span></div>
                                                        <template x-if="msg.forward_metadata">
                                                            <div class="mt-2 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5">
                                                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500">
                                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                                        <svg class="h-3 w-3 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"/>
                                                                        </svg>
                                                                        <span class="font-medium text-indigo-600" x-text="msg.forward_metadata.kind === 'code_channel' ? 'Code Channel Origin' : 'Forwarded'"></span>
                                                                        <span x-show="msg.forward_metadata.source_label" x-text="'from ' + msg.forward_metadata.source_label"></span>
                                                                        <span x-show="msg.forward_metadata.original_created_at" x-text="'· ' + formatLocalDateLabel(msg.forward_metadata.original_created_at) + ' at ' + formatLocalTime(msg.forward_metadata.original_created_at)"></span>
                                                                    </div>
                                                                    <button
                                                                        x-show="msg.forward_metadata.original_message_id"
                                                                        type="button"
                                                                        @click="jumpToOriginMessage(msg.forward_metadata)"
                                                                        class="rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[10px] font-medium text-slate-700 transition hover:bg-slate-100 hover:text-slate-900"
                                                                    >Jump to origin</button>
                                                                </div>
                                                                <div class="mt-2 flex items-center gap-2">
                                                                    <span
                                                                        :style="`background-color: ${avatarColor(msg.forward_metadata.sender_id || 1)}`"
                                                                        class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[9px] font-semibold text-white"
                                                                        x-text="msg.forward_metadata.sender_initials || '?'"
                                                                    ></span>
                                                                    <span class="text-xs font-semibold text-slate-900" x-text="msg.forward_metadata.sender_name || 'Unknown User'"></span>
                                                                </div>
                                                                <div x-show="msg.forward_metadata.body" class="relay-message-body mt-1 break-words text-[13px] leading-relaxed text-slate-600"><span class="whitespace-pre-wrap" x-html="formatMessageBody(msg.forward_metadata.body, msg.forward_metadata.mentions)"></span></div>
                                                                <div x-show="Array.isArray(msg.forward_metadata.attachments) && msg.forward_metadata.attachments.length > 0" class="mt-2 flex flex-wrap gap-1.5">
                                                                    <template x-for="(att, aIdx) in (msg.forward_metadata.attachments || [])" :key="'fatt-' + msg.id + '-' + aIdx">
                                                                        <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-0.5 text-[11px] text-slate-600" x-text="att.name || att.filename || 'Attachment'"></span>
                                                                    </template>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </template>

                                                <!-- Inline Edit Form -->
                                                <template x-if="editingMessageId === msg.id">
                                                    <div class="mt-1 rounded-2xl border border-slate-200 bg-white p-3 shadow-xs">
                                                        <textarea
                                                            x-model="editingBody"
                                                            @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); saveEditMessage(msg); }"
                                                            @keydown.escape="cancelEditMessage()"
                                                            rows="2"
                                                            class="w-full resize-none bg-transparent text-sm text-slate-900 focus:outline-none"
                                                        ></textarea>
                                                        <div class="mt-2 flex items-center justify-end gap-2">
                                                            <button
                                                                type="button"
                                                                @click="cancelEditMessage()"
                                                                class="rounded-xl border border-slate-200 px-2.5 py-1 text-xs text-slate-600 hover:bg-slate-50"
                                                            >
                                                                Cancel
                                                            </button>
                                                            <button
                                                                type="button"
                                                                @click="saveEditMessage(msg)"
                                                                style="background-color: var(--relay-primary);"
                                                                class="rounded-xl px-3 py-1 text-xs font-medium text-white hover:opacity-90"
                                                            >
                                                                Save Changes
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                <!-- Aggregated Emoji Reaction Pills -->
                                                <div
                                                    x-show="Array.isArray(msg.reactions) && msg.reactions.length > 0"
                                                    class="mt-1.5 flex flex-wrap items-center gap-1.5"
                                                    role="group"
                                                    aria-label="Message reactions"
                                                >
                                                    <template x-for="r in (msg.reactions || [])" :key="'rx-' + msg.id + '-' + r.emoji">
                                                        <button
                                                            type="button"
                                                            @click="toggleReaction(msg, r.emoji)"
                                                            :disabled="isReactionPending(msg.id, r.emoji)"
                                                            :aria-pressed="r.reacted ? 'true' : 'false'"
                                                            :aria-label="reactionPillAriaLabel(r)"
                                                            :class="r.reacted
                                                                ? 'border-indigo-300 bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200 hover:bg-indigo-100/70'
                                                                : 'border-slate-200/80 bg-slate-50 text-slate-600 hover:border-slate-300 hover:bg-slate-100'"
                                                            class="inline-flex h-6 items-center gap-1 rounded-full border px-2.5 text-xs transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-60"
                                                        >
                                                            <span class="leading-none" x-text="r.emoji"></span>
                                                            <span class="text-[11px] font-medium tabular-nums" x-text="r.count"></span>
                                                        </button>
                                                    </template>
                                                    <button
                                                        type="button"
                                                        @click.stop="openReactionPicker(msg)"
                                                        class="inline-flex h-6 w-6 items-center justify-center rounded-full border border-dashed border-slate-300 bg-white text-xs text-slate-400 transition hover:border-slate-400 hover:bg-slate-50 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                        title="Add reaction"
                                                        aria-label="Add another reaction"
                                                    >+</button>
                                                </div>

                                                <!-- Thread Reply Summary Bar -->
                                                <div x-show="(msg.reply_count || 0) > 0" class="mt-1.5">
                                                    <button
                                                        type="button"
                                                        @click="openThread(msg)"
                                                        class="group/thread inline-flex items-center gap-2 rounded-xl border border-transparent px-2 py-1 text-xs transition hover:border-slate-200 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400"
                                                    >
                                                        <div class="flex -space-x-1.5">
                                                            <template x-for="rp in (msg.reply_participants || [])" :key="'rp-' + msg.id + '-' + rp.id">
                                                                <span class="inline-flex">
                                                                    <img x-show="rp.avatar" :src="rp.avatar" :alt="rp.name" class="h-5 w-5 rounded-full ring-1 ring-white object-cover" />
                                                                    <span
                                                                        x-show="!rp.avatar"
                                                                        :style="`background-color: ${avatarColor(rp.id)}`"
                                                                        class="flex h-5 w-5 items-center justify-center rounded-full text-[9px] font-semibold text-white ring-1 ring-white"
                                                                        x-text="rp.initials || '?'"
                                                                        :title="rp.name"
                                                                    ></span>
                                                                </span>
                                                            </template>
                                                        </div>
                                                        <span class="font-semibold text-indigo-600 group-hover/thread:underline" x-text="msg.reply_count === 1 ? '1 reply' : msg.reply_count + ' replies'"></span>
                                                        <span x-show="msg.last_reply_at" class="text-[11px] text-slate-400" x-text="'Last reply ' + formatLocalShortDateOrTime(msg.last_reply_at)"></span>
                                                        <span class="text-[11px] text-slate-400 opacity-0 transition group-hover/thread:opacity-100">View thread →</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div x-show="!loadingMessages && hasMoreNewer" class="mt-3 flex items-center justify-center gap-2 px-6 pb-1">
                                <button
                                    type="button"
                                    :disabled="loadingNewerMessages"
                                    @click="loadNewerMessages()"
                                    class="rounded-full border border-slate-200 bg-white px-3.5 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:opacity-50"
                                    x-text="loadingNewerMessages ? 'Loading newer...' : 'Load newer messages'"
                                ></button>
                                <button
                                    type="button"
                                    @click="jumpToLatestMessages()"
                                    style="background-color: var(--relay-primary);"
                                    class="rounded-full px-3.5 py-1 text-xs font-medium text-white transition hover:opacity-90"
                                >
                                    Jump to latest
                                </button>
                            </div>
                        </div>

                        <!-- Inline Scheduled-Message Banner -->
                        <div
                            x-show="activeItem && activeTab === 'messages' && activeScheduledMessages().length > 0"
                            x-cloak
                            aria-label="Scheduled messages for this conversation"
                            class="shrink-0 px-5 pt-1"
                        >
                            <div
                                :class="activeFailedScheduledCount() > 0 ? 'border-red-200 bg-red-50/70' : 'border-indigo-200/80 bg-indigo-50/50'"
                                class="rounded-2xl border shadow-2xs"
                            >
                                <!-- Banner Summary Header -->
                                <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2">
                                    <button
                                        type="button"
                                        @click="scheduledBannerExpanded = !scheduledBannerExpanded"
                                        :aria-expanded="scheduledBannerExpanded"
                                        class="flex min-w-0 flex-1 items-center gap-2 text-left focus:outline-none"
                                    >
                                        <svg
                                            :class="activeFailedScheduledCount() > 0 ? 'text-red-500' : 'text-indigo-500'"
                                            class="h-4 w-4 shrink-0"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        <span class="text-xs font-semibold text-slate-900" x-text="activeScheduledMessages().length === 1 ? '1 scheduled message' : activeScheduledMessages().length + ' scheduled messages'"></span>
                                        <span
                                            x-show="activeFailedScheduledCount() > 0"
                                            class="rounded-md bg-red-100 px-1.5 py-0.5 text-[10px] font-medium text-red-700"
                                            x-text="activeFailedScheduledCount() + ' failed'"
                                        ></span>
                                        <span
                                            x-show="nextActiveScheduled()"
                                            class="truncate text-[11px] text-slate-500"
                                            x-text="'Next: ' + formatScheduledDateTime(nextActiveScheduled()?.scheduled_at)"
                                        ></span>
                                    </button>

                                    <div class="flex shrink-0 items-center gap-2">
                                        <button
                                            type="button"
                                            @click="openDraftsView('scheduled')"
                                            class="text-[11px] font-medium text-indigo-600 transition hover:text-indigo-700 hover:underline"
                                        >
                                            See all scheduled
                                        </button>
                                        <button
                                            type="button"
                                            @click="scheduledBannerExpanded = !scheduledBannerExpanded"
                                            :aria-label="scheduledBannerExpanded ? 'Collapse scheduled messages' : 'Expand scheduled messages'"
                                            class="rounded-md p-0.5 text-slate-400 transition hover:bg-slate-200/50 hover:text-slate-700"
                                        >
                                            <svg :class="scheduledBannerExpanded ? 'rotate-180' : ''" class="h-3.5 w-3.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <!-- Queued Items List -->
                                <div x-show="scheduledBannerExpanded" class="divide-y divide-slate-200/60 border-t border-slate-200/60">
                                    <template x-for="s in activeScheduledMessages()" :key="'bn-sc-' + s.id">
                                        <div class="px-3.5 py-2.5">
                                            <div class="flex flex-wrap items-start justify-between gap-2.5">
                                                <div class="min-w-0 flex-1">
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <template x-if="isScheduledFailed(s)">
                                                            <span class="rounded-md bg-red-100 px-1.5 py-0.5 text-[10px] font-medium text-red-700">Failed to send</span>
                                                        </template>
                                                        <span
                                                            class="rounded-md px-1.5 py-0.5 text-[10px] font-medium"
                                                            :class="isScheduledFailed(s) ? 'bg-slate-100 text-slate-500' : 'bg-indigo-100/70 text-indigo-700'"
                                                            x-text="formatScheduledDateTime(s.scheduled_at)"
                                                        ></span>
                                                    </div>

                                                    <p x-show="isScheduledFailed(s) && s.failure_reason" class="mt-1 text-[11px] text-red-600" x-text="s.failure_reason"></p>

                                                    <template x-if="editingScheduledId !== s.id">
                                                        <p class="mt-1 line-clamp-2 whitespace-pre-wrap break-words text-xs text-slate-700" x-text="s.body"></p>
                                                    </template>

                                                    <template x-if="editingScheduledId === s.id">
                                                        <div class="mt-1.5 rounded-xl border border-slate-200 bg-white p-2">
                                                            <textarea
                                                                x-model="editingScheduledBody"
                                                                @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); saveEditScheduledItem(s); }"
                                                                @keydown.escape="cancelEditScheduledItem()"
                                                                rows="2"
                                                                aria-label="Edit scheduled message"
                                                                class="w-full resize-none bg-transparent text-xs text-slate-900 focus:outline-none"
                                                            ></textarea>
                                                            <p x-show="editingScheduledError" class="mt-1 text-[11px] text-red-600" x-text="editingScheduledError"></p>
                                                            <div class="mt-1.5 flex items-center justify-end gap-1.5">
                                                                <button
                                                                    type="button"
                                                                    @click="cancelEditScheduledItem()"
                                                                    class="rounded-lg border border-slate-200 px-2 py-0.5 text-[11px] text-slate-600 hover:bg-slate-50"
                                                                >Cancel</button>
                                                                <button
                                                                    type="button"
                                                                    :disabled="isScheduledBusy(s.id)"
                                                                    @click="saveEditScheduledItem(s)"
                                                                    style="background-color: var(--relay-primary);"
                                                                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium text-white hover:opacity-90 disabled:opacity-50"
                                                                    x-text="savingScheduledIds[s.id] ? 'Saving...' : 'Save'"
                                                                ></button>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>

                                                <div x-show="editingScheduledId !== s.id" class="flex shrink-0 flex-wrap items-center gap-1">
                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="startEditScheduledItem(s)"
                                                        class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-600 transition hover:bg-slate-50 disabled:opacity-50"
                                                    >Edit</button>

                                                    <div
                                                        class="relative"
                                                        @click.away="if (activeRescheduleMenuId === 'banner-' + s.id) activeRescheduleMenuId = null"
                                                    >
                                                        <button
                                                            type="button"
                                                            :disabled="isScheduledBusy(s.id)"
                                                            @click="activeRescheduleMenuId = (activeRescheduleMenuId === 'banner-' + s.id ? null : 'banner-' + s.id)"
                                                            class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-600 transition hover:bg-slate-50 disabled:opacity-50"
                                                        >Reschedule</button>

                                                        <div
                                                            x-show="activeRescheduleMenuId === 'banner-' + s.id"
                                                            x-cloak
                                                            class="absolute bottom-8 right-0 z-40 w-56 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                        >
                                                            <div class="p-1.5 space-y-0.5">
                                                                <p class="px-2.5 py-1 text-[11px] font-medium text-slate-400">Reschedule for</p>
                                                                <template x-for="opt in schedulePresets()" :key="'bn-rs-' + s.id + '-' + opt.label">
                                                                    <button
                                                                        type="button"
                                                                        @click="rescheduleScheduledItem(s, opt.iso); activeRescheduleMenuId = null"
                                                                        class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                                        x-text="opt.label"
                                                                    ></button>
                                                                </template>
                                                            </div>
                                                            <div class="border-t border-slate-100 p-1.5">
                                                                <button
                                                                    type="button"
                                                                    @click="openRescheduleModal(s); activeRescheduleMenuId = null"
                                                                    class="w-full rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                                >Custom date &amp; time...</button>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="sendDraftItemNow(s)"
                                                        style="background-color: var(--relay-primary);"
                                                        class="rounded-lg px-2 py-1 text-[11px] font-medium text-white hover:opacity-90 disabled:opacity-50"
                                                        x-text="sendingDraftIds[s.id] ? 'Sending...' : (isScheduledFailed(s) ? 'Retry' : 'Send now')"
                                                    ></button>
                                                    <button
                                                        type="button"
                                                        :disabled="isScheduledBusy(s.id)"
                                                        @click="deleteDraftItem(s)"
                                                        class="rounded-lg px-2 py-1 text-[11px] text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
                                                        title="Delete scheduled message"
                                                    >Delete</button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Elevated Floating Composer -->
                        <div x-show="activeItem && activeTab === 'messages'" class="shrink-0 px-5 pb-4 pt-2">
                            <template x-if="activeType === 'channel' && activeItem && !activeItem.can_post">
                                <div class="rounded-2xl border border-slate-200/80 bg-slate-50 px-4 py-3 text-center text-xs text-slate-500">
                                    This channel is read-only. Only authorized members can post here.
                                </div>
                            </template>

                            <template x-if="activeType === 'dm' || (activeType === 'channel' && activeItem && activeItem.can_post)">
                                <form
                                    @submit.prevent="sendMessage()"
                                    class="relative rounded-2xl border border-slate-200/90 bg-white shadow-[0_4px_20px_-6px_rgba(15,23,42,0.08)] transition duration-150 focus-within:border-slate-300 focus-within:shadow-[0_6px_24px_-6px_rgba(15,23,42,0.12)]"
                                >
                                    <!-- Reply-in-Thread Banner -->
                                    <div
                                        x-show="replyingToMessage"
                                        x-cloak
                                        class="flex items-center justify-between gap-2 rounded-t-2xl border-b border-slate-100 bg-slate-50/80 px-4 py-2 text-xs"
                                    >
                                        <div class="min-w-0 flex-1 truncate text-slate-600">
                                            <span class="font-semibold text-indigo-600" x-text="'Replying to ' + (replyingToMessage?.sender?.name || 'User') + ': '"></span>
                                            <span class="text-slate-500" x-text="replyingToMessage?.body || ''"></span>
                                        </div>
                                        <button
                                            type="button"
                                            @click="cancelReplyToMessage()"
                                            class="shrink-0 rounded-md p-0.5 text-slate-400 transition hover:bg-slate-200/60 hover:text-slate-700"
                                            aria-label="Cancel reply"
                                        >&times;</button>
                                    </div>

                                    <!-- Formatting Toolbar (toggled by Aa) -->
                                    <div
                                        x-show="showFormattingBar"
                                        x-transition.opacity.duration.150ms
                                        class="flex flex-wrap items-center gap-0.5 border-b border-slate-100 px-3 py-1.5"
                                    >
                                        <button type="button" @click="wrapSelection('**', '**')" class="flex h-7 w-7 items-center justify-center rounded-lg text-xs font-bold text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Bold">B</button>
                                        <button type="button" @click="wrapSelection('*', '*')" class="flex h-7 w-7 items-center justify-center rounded-lg font-serif text-xs italic text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Italic">I</button>
                                        <button type="button" @click="wrapSelection('__', '__')" class="flex h-7 w-7 items-center justify-center rounded-lg text-xs underline underline-offset-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Underline">U</button>
                                        <button type="button" @click="wrapSelection('~~', '~~')" class="flex h-7 w-7 items-center justify-center rounded-lg text-xs line-through text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Strikethrough">S</button>
                                        <span class="mx-1.5 h-4 w-px bg-slate-200"></span>
                                        <button type="button" @click="insertLink()" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Link">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="prefixLine('1. ')" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Ordered list">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M4 14h2l-2 3h2"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="prefixLine('- ')" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Bulleted list">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 6h11M9 12h11M9 18h11M5 6h.01M5 12h.01M5 18h.01"/>
                                            </svg>
                                        </button>
                                        <span class="mx-1.5 h-4 w-px bg-slate-200"></span>
                                        <button type="button" @click="prefixLine('> ')" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Blockquote">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M4 6v12M9 7h11M9 12h9M9 17h11"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="wrapSelection('`', '`')" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Inline code">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="wrapSelection('```\n', '\n```')" class="flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" title="Code block">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                        </button>
                                    </div>

                                    <!-- Textarea -->
                                    <div class="relative px-4 pt-3 pb-1">
                                        <textarea
                                            x-ref="composerInput"
                                            x-model="draft"
                                            @input="handleComposerInput($event)"
                                            @click="detectInlineMention($event.target)"
                                            @keyup="handleComposerKeyup($event)"
                                            @keydown="handleComposerKeydown($event)"
                                            rows="1"
                                            :placeholder="composerPlaceholder()"
                                            class="relay-scroll max-h-36 min-h-[38px] w-full resize-none bg-transparent text-[14px] text-slate-800 placeholder-slate-400 focus:outline-none"
                                        ></textarea>
                                    </div>

                                    <!-- Bottom Action Bar -->
                                    <div class="relative flex items-center justify-between px-3 py-2">
                                        <div class="flex items-center gap-0.5">
                                            <!-- Toggle Formatting (Aa) -->
                                            <button
                                                type="button"
                                                @click="showFormattingBar = !showFormattingBar"
                                                :class="showFormattingBar ? 'bg-slate-100 text-slate-900' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'"
                                                class="rounded-lg px-2 py-1 text-xs font-semibold underline decoration-slate-400 underline-offset-2 transition"
                                                title="Toggle formatting"
                                            >
                                                Aa
                                            </button>

                                            <!-- Emoji Picker Button -->
                                            <div class="relative" @click.away="showEmojiPicker = false">
                                                <button
                                                    type="button"
                                                    @click="showEmojiPicker = !showEmojiPicker; showMentionPicker = false"
                                                    :class="showEmojiPicker ? 'bg-slate-100 text-slate-900' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'"
                                                    class="rounded-lg p-1.5 transition"
                                                    title="Emoji"
                                                >
                                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                    </svg>
                                                </button>

                                                <div
                                                    x-show="showEmojiPicker"
                                                    x-cloak
                                                    x-transition.opacity.duration.150ms
                                                    class="absolute bottom-10 left-0 z-40"
                                                >
                                                    <emoji-picker
                                                        class="relay-emoji light"
                                                        @emoji-click="insertAtCursor($event.detail.unicode); showEmojiPicker = false"
                                                    ></emoji-picker>
                                                </div>
                                            </div>

                                            <!-- @ Mention Button & Unified Autocomplete Popover -->
                                            <div class="relative" @click.away="closeMentionPicker()">
                                                <button
                                                    type="button"
                                                    @click="toggleMentionPicker()"
                                                    :class="showMentionPicker ? 'bg-slate-100 text-slate-900' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'"
                                                    class="rounded-lg px-2 py-1 text-xs font-semibold transition"
                                                    title="Mention person, department, or channel (@)"
                                                    aria-label="Mention person, department, or channel"
                                                >
                                                    @
                                                </button>

                                                <div
                                                    x-show="showMentionPicker"
                                                    x-cloak
                                                    x-transition.opacity.duration.150ms
                                                    role="listbox"
                                                    aria-label="Mention suggestions"
                                                    class="relay-scroll absolute bottom-9 left-0 z-40 max-h-64 w-72 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10"
                                                >
                                                    <div class="flex items-center justify-between px-2.5 py-1">
                                                        <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Mention</span>
                                                        <span x-show="mentionQuery" class="text-[10px] text-slate-400" x-text="'@' + mentionQuery"></span>
                                                    </div>
                                                    <template x-for="(item, mIdx) in filteredMentionCandidates()" :key="'mc-' + item.type + '-' + item.id">
                                                        <button
                                                            type="button"
                                                            role="option"
                                                            :aria-selected="mentionActiveIndex === mIdx"
                                                            @mouseenter="mentionActiveIndex = mIdx"
                                                            @click="selectMentionItem(item)"
                                                            :class="mentionActiveIndex === mIdx ? 'bg-slate-100 text-slate-900' : 'text-slate-700 hover:bg-slate-50'"
                                                            class="flex w-full items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs transition"
                                                        >
                                                            <span class="flex items-center gap-2 min-w-0">
                                                                <template x-if="item.type === 'user'">
                                                                    <span class="relative shrink-0">
                                                                        <span
                                                                            :style="`background-color: ${avatarColor(item.id)}`"
                                                                            class="flex h-5 w-5 items-center justify-center rounded-full text-[9px] font-semibold text-white"
                                                                            x-text="item.initials || '?'"
                                                                        ></span>
                                                                        <span
                                                                            :class="presenceDotClass(item.id, 'border-white')"
                                                                            class="absolute -bottom-0.5 -right-0.5 h-2 w-2 rounded-full border"
                                                                        ></span>
                                                                    </span>
                                                                </template>
                                                                <template x-if="item.type === 'department'">
                                                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-[10px] font-bold text-indigo-600">D</span>
                                                                </template>
                                                                <template x-if="item.type === 'channel'">
                                                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-lg bg-slate-100 font-mono text-[10px] text-slate-600" x-text="item.isPrivate ? '🔒' : '#'"></span>
                                                                </template>
                                                                <span class="min-w-0">
                                                                    <span class="block truncate font-medium" x-text="item.label"></span>
                                                                    <span class="block truncate text-[10px] text-slate-400" x-text="item.sublabel"></span>
                                                                </span>
                                                            </span>
                                                            <span
                                                                class="shrink-0 rounded-md bg-slate-100 px-1.5 py-0.5 text-[9px] uppercase tracking-wide text-slate-500"
                                                                x-text="item.type === 'user' ? 'Person' : (item.type === 'department' ? 'Dept' : 'Channel')"
                                                            ></span>
                                                        </button>
                                                    </template>
                                                    <div x-show="filteredMentionCandidates().length === 0" class="px-3 py-3 text-center text-xs text-slate-400">
                                                        No matching people, departments, or channels
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2">
                                            <span
                                                x-show="draftSaveStatus === 'saving' || draftSaveStatus === 'saved'"
                                                class="text-[10px] text-slate-400"
                                                x-text="draftSaveStatus === 'saving' ? 'Saving draft...' : 'Draft saved'"
                                            ></span>
                                            <!-- Draft Pencil Icon + Popover -->
                                            <div
                                                class="relative"
                                                x-show="currentThreadDrafts().length > 0 || draft.trim().length > 0"
                                                @click.away="showDraftPopover = false"
                                            >
                                                <button
                                                    type="button"
                                                    @click="showDraftPopover = !showDraftPopover; showScheduleMenu = false"
                                                    :class="currentThreadDrafts().length > 0 ? 'text-indigo-600 hover:bg-indigo-50' : 'text-slate-400 hover:bg-slate-100 hover:text-slate-700'"
                                                    class="rounded-lg p-1.5 transition"
                                                    :title="currentThreadDrafts().length > 0 ? currentThreadDrafts().length + ' draft(s) in this conversation' : 'Save as draft'"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                                    </svg>
                                                </button>

                                                <div
                                                    x-show="showDraftPopover"
                                                    x-cloak
                                                    x-transition.opacity.duration.150ms
                                                    class="absolute bottom-9 right-0 z-40 w-64 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                >
                                                    <div x-show="currentThreadDrafts().length > 0" class="border-b border-slate-100 p-1.5">
                                                        <p class="px-2.5 py-1 text-[11px] font-medium text-slate-400">Drafts in this conversation</p>
                                                        <template x-for="td in currentThreadDrafts()" :key="'td-' + td.id">
                                                            <button
                                                                type="button"
                                                                @click="loadDraftIntoComposer(td); showDraftPopover = false"
                                                                class="flex w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs text-indigo-600 transition hover:bg-slate-50"
                                                            >
                                                                <span class="truncate" x-text="td.body"></span>
                                                            </button>
                                                        </template>
                                                    </div>
                                                    <div class="p-1.5">
                                                        <button
                                                            type="button"
                                                            :disabled="!draft.trim()"
                                                            @click="saveCurrentAsDraft(); showDraftPopover = false"
                                                            class="w-full rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100 disabled:opacity-40"
                                                        >
                                                            Save as draft
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Split Send + Schedule Button -->
                                            <div class="relative flex items-center" @click.away="showScheduleMenu = false">
                                                <button
                                                    type="submit"
                                                    :disabled="sending || !draft.trim()"
                                                    :style="draft.trim() ? 'background-color: var(--relay-primary);' : ''"
                                                    :class="draft.trim() ? 'text-white hover:opacity-90 shadow-xs' : 'bg-slate-100 text-slate-400'"
                                                    class="inline-flex h-8 items-center gap-1.5 rounded-l-xl px-3 text-xs font-semibold transition duration-150 active:scale-95 disabled:cursor-not-allowed"
                                                    title="Send message"
                                                >
                                                    <span>Send</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    :disabled="sending || !draft.trim()"
                                                    @click="showScheduleMenu = !showScheduleMenu; showDraftPopover = false"
                                                    :style="draft.trim() ? 'background-color: var(--relay-primary);' : ''"
                                                    :class="draft.trim() ? 'border-l border-white/20 text-white hover:opacity-90' : 'border-l border-slate-200 bg-slate-100 text-slate-400'"
                                                    class="inline-flex h-8 w-6 items-center justify-center rounded-r-xl transition duration-150 disabled:cursor-not-allowed"
                                                    title="Schedule message"
                                                >
                                                    <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                                    </svg>
                                                </button>

                                                <div
                                                    x-show="showScheduleMenu"
                                                    x-cloak
                                                    x-transition.opacity.duration.150ms
                                                    class="absolute bottom-10 right-0 z-40 w-60 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                >
                                                    <div class="p-1.5 space-y-0.5">
                                                        <p class="px-2.5 py-1 text-[11px] font-medium text-slate-400">Schedule message</p>
                                                        <template x-for="opt in schedulePresets()" :key="opt.label">
                                                            <button
                                                                type="button"
                                                                @click="scheduleMessageAt(opt.iso); showScheduleMenu = false"
                                                                class="flex w-full items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                                x-text="opt.label"
                                                            ></button>
                                                        </template>
                                                    </div>
                                                    <div class="border-t border-slate-100 p-1.5">
                                                        <button
                                                            type="button"
                                                            @click="openCustomScheduleModal(); showScheduleMenu = false"
                                                            class="w-full rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                                        >
                                                            Custom time
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </template>
                        </div>
                    </div>

                    <!-- Dedicated Side-Thread Drawer / Panel -->
                    <aside
                        x-show="activeThreadParent"
                        x-cloak
                        role="complementary"
                        aria-label="Message thread"
                        class="fixed inset-0 z-40 flex flex-col border-l border-slate-200/80 bg-slate-50/50 shadow-xl lg:static lg:inset-auto lg:w-[380px] xl:w-[410px] lg:shrink-0"
                    >
                        <header class="flex h-13 shrink-0 items-center justify-between border-b border-slate-100 bg-white px-4">
                            <div class="min-w-0">
                                <h2 class="text-sm font-bold text-slate-900">Thread</h2>
                                <p class="truncate text-[11px] text-slate-400" x-text="activeTitle()"></p>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button
                                    x-show="activeThreadParent"
                                    type="button"
                                    @click="toggleThreadSubscription(activeThreadParent)"
                                    :aria-pressed="activeThreadParent?.thread_subscribed ? 'true' : 'false'"
                                    :class="activeThreadParent?.thread_subscribed ? 'border-indigo-200 bg-indigo-50 text-indigo-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                                    class="inline-flex items-center gap-1 rounded-xl border px-2.5 py-1 text-[11px] font-medium transition"
                                    :title="activeThreadParent?.thread_subscribed ? 'Turn off reply notifications' : 'Get notified about new replies'"
                                >
                                    <span x-text="activeThreadParent?.thread_subscribed ? 'Notifications on' : 'Follow replies'"></span>
                                </button>
                                <button
                                    type="button"
                                    @click="closeThread()"
                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                                    aria-label="Close thread"
                                    title="Close thread"
                                >
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                    </svg>
                                </button>
                            </div>
                        </header>

                        <div x-ref="threadFeed" class="relay-scroll flex-1 overflow-y-auto p-4 space-y-3">
                            <!-- Anchored Parent Message -->
                            <template x-if="activeThreadParent">
                                <div class="rounded-2xl border border-slate-200/80 bg-white p-3.5 shadow-2xs">
                                    <div class="flex items-start gap-2.5">
                                        <div
                                            :style="`background-color: ${avatarColor(activeThreadParent.sender_id)}`"
                                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white"
                                            x-text="activeThreadParent.sender?.initials || '?'"
                                        ></div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-baseline gap-2">
                                                <span class="text-sm font-semibold text-slate-900" x-text="activeThreadParent.sender?.name || 'User'"></span>
                                                <span class="text-[11px] text-slate-400" x-text="formatLocalDateLabel(activeThreadParent.created_at) + ' · ' + formatLocalTime(activeThreadParent.created_at)"></span>
                                            </div>
                                            <div x-show="activeThreadParent.body" class="relay-message-body mt-1 break-words text-[13.5px] leading-relaxed text-slate-700"><span class="whitespace-pre-wrap" x-html="formatMessageBody(activeThreadParent.body, activeThreadParent.mentions)"></span></div>
                                            <template x-if="activeThreadParent.forward_metadata">
                                                <div class="mt-1.5 rounded-xl border border-slate-200 border-l-2 border-l-indigo-500 bg-slate-50 p-2.5 text-xs text-slate-600">
                                                    <span class="font-medium text-indigo-600">Forwarded</span>
                                                    <span x-show="activeThreadParent.forward_metadata.sender_name" x-text="' · ' + activeThreadParent.forward_metadata.sender_name"></span>
                                                    <p class="mt-1 whitespace-pre-wrap" x-text="activeThreadParent.forward_metadata.body || ''"></p>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- Reply Count Divider -->
                            <div class="flex items-center gap-2.5 py-1">
                                <span class="text-[11px] font-medium text-slate-500" x-text="(activeThreadParent?.reply_count || threadReplies.length) === 1 ? '1 reply' : (activeThreadParent?.reply_count || threadReplies.length) + ' replies'"></span>
                                <div class="h-px flex-1 bg-slate-200/80"></div>
                            </div>

                            <div x-show="loadingThread" class="py-8 text-center text-xs text-slate-400">Loading thread replies...</div>

                            <div x-show="!loadingThread && threadError" class="rounded-2xl border border-red-200 bg-red-50 p-3 text-center">
                                <p class="text-xs text-red-700" x-text="threadError"></p>
                                <button type="button" @click="openThread(activeThreadParent)" class="mt-2 rounded-xl border border-red-200 bg-white px-2.5 py-1 text-xs text-red-700 hover:bg-red-50">Retry</button>
                            </div>

                            <div x-show="!loadingThread && threadHasMoreOlder" class="flex justify-center">
                                <button
                                    type="button"
                                    :disabled="loadingOlderThreadReplies"
                                    @click="loadOlderThreadReplies()"
                                    class="rounded-full border border-slate-200 bg-white px-3 py-1 text-[11px] font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900 disabled:opacity-50"
                                    x-text="loadingOlderThreadReplies ? 'Loading earlier...' : 'Load earlier replies'"
                                ></button>
                            </div>

                            <div x-show="!loadingThread && !threadError && threadReplies.length === 0" class="py-6 text-center text-xs text-slate-400">
                                No replies yet. Start the thread below.
                            </div>

                            <!-- Thread Replies List -->
                            <div class="space-y-2.5">
                                <template x-for="reply in threadReplies" :key="'trep-' + reply.id">
                                    <div class="group/rep flex items-start gap-2.5 rounded-xl p-2 transition hover:bg-white">
                                        <div
                                            :style="`background-color: ${avatarColor(reply.sender_id)}`"
                                            class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                                            x-text="reply.sender?.initials || '?'"
                                        ></div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex items-baseline gap-1.5 min-w-0">
                                                    <span class="truncate text-xs font-semibold text-slate-900" x-text="reply.sender?.name || 'User'"></span>
                                                    <span class="shrink-0 text-[10px] tabular-nums text-slate-400" x-text="formatLocalTime(reply.created_at)"></span>
                                                </div>
                                                <div class="flex shrink-0 items-center gap-1 opacity-0 transition group-hover/rep:opacity-100 group-focus-within/rep:opacity-100">
                                                    <button
                                                        type="button"
                                                        @click="toggleReaction(reply, '👍')"
                                                        class="rounded-md p-0.5 text-[11px] text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                                                        title="React with 👍"
                                                        aria-label="React with thumbs up"
                                                    >👍</button>
                                                    <template x-if="reply.sender_id === currentUser.id || currentUser.is_admin">
                                                        <button
                                                            type="button"
                                                            @click="openDeleteMessageModal(reply)"
                                                            class="rounded-md p-0.5 text-[11px] text-slate-400 hover:bg-red-50 hover:text-red-600"
                                                            title="Delete reply"
                                                            aria-label="Delete reply"
                                                        >&times;</button>
                                                    </template>
                                                </div>
                                            </div>
                                            <div class="relay-message-body mt-0.5 break-words text-[13px] leading-relaxed text-slate-700"><span class="whitespace-pre-wrap" x-html="formatMessageBody(reply.body, reply.mentions)"></span><span x-show="reply.edited_at" class="ml-1 text-[10px] text-slate-400">(edited)</span></div>
                                            <div x-show="Array.isArray(reply.reactions) && reply.reactions.length > 0" class="mt-1 flex flex-wrap gap-1">
                                                <template x-for="rr in (reply.reactions || [])" :key="'rrx-' + reply.id + '-' + rr.emoji">
                                                    <button
                                                        type="button"
                                                        @click="toggleReaction(reply, rr.emoji)"
                                                        :class="rr.reacted ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-slate-200 bg-white text-slate-600'"
                                                        class="inline-flex h-5 items-center gap-1 rounded-full border px-2 text-[11px]"
                                                    >
                                                        <span x-text="rr.emoji"></span>
                                                        <span class="tabular-nums" x-text="rr.count"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Thread Reply Composer -->
                        <div class="shrink-0 border-t border-slate-100 bg-white p-3">
                            <template x-if="!threadCanPost">
                                <div class="rounded-2xl border border-slate-200 bg-slate-50 px-3 py-2 text-center text-xs text-slate-500">
                                    This channel is read-only.
                                </div>
                            </template>
                            <template x-if="threadCanPost">
                                <form @submit.prevent="sendThreadReply()" class="rounded-2xl border border-slate-200 bg-white p-2.5 shadow-xs focus-within:border-slate-300">
                                    <textarea
                                        x-ref="threadComposerInput"
                                        x-model="threadDraft"
                                        @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendThreadReply(); }"
                                        rows="2"
                                        placeholder="Reply in thread..."
                                        aria-label="Reply in thread"
                                        class="relay-scroll max-h-32 w-full resize-none bg-transparent px-1 py-0.5 text-xs text-slate-800 placeholder-slate-400 focus:outline-none"
                                    ></textarea>
                                    <div class="mt-1.5 flex items-center justify-between">
                                        <span class="text-[10px] text-slate-400">Enter to send · Shift+Enter for newline</span>
                                        <button
                                            type="submit"
                                            :disabled="sendingThreadReply || !threadDraft.trim()"
                                            class="rounded-xl bg-slate-900 px-3 py-1 text-xs font-semibold text-white transition hover:bg-slate-800 disabled:bg-slate-100 disabled:text-slate-400"
                                            x-text="sendingThreadReply ? 'Sending...' : 'Reply'"
                                        ></button>
                                    </div>
                                </form>
                            </template>
                        </div>
                    </aside>
                    </div>
                </template>
            </main>
        </div>
    </div>

    <!-- Forward Message Modal -->
    <div
        x-show="showForwardModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Forward message"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeForwardModal()" class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-slate-900">Forward message</h3>
                <button type="button" @click="closeForwardModal()" class="rounded-lg p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900" aria-label="Close forward modal">&times;</button>
            </div>

            <!-- Original Message Preview Card -->
            <div x-show="forwardingMessage" class="mt-3 rounded-xl border border-slate-200 border-l-2 border-l-indigo-400/70 bg-slate-50 p-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span
                            :style="`background-color: ${avatarColor(forwardPreviewAuthorId())}`"
                            class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[9px] font-semibold text-white"
                            x-text="forwardPreviewAuthorInitials()"
                        ></span>
                        <span class="truncate text-xs font-semibold text-slate-900" x-text="forwardPreviewAuthorName()"></span>
                    </div>
                    <span class="shrink-0 text-[10px] text-slate-400" x-text="formatLocalDateLabel(forwardPreviewTimestamp()) + ' · ' + formatLocalTime(forwardPreviewTimestamp())"></span>
                </div>
                <p class="mt-1.5 line-clamp-4 whitespace-pre-wrap break-words text-xs text-slate-600" x-text="forwardPreviewBody()"></p>
                <div x-show="forwardPreviewAttachments().length > 0" class="mt-2 flex flex-wrap gap-1.5">
                    <template x-for="(att, idx) in forwardPreviewAttachments()" :key="'fwd-att-' + idx">
                        <span class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-[10px] text-slate-600" x-text="att.name || att.filename || 'Attachment'"></span>
                    </template>
                </div>
            </div>

            <!-- Optional Note -->
            <textarea
                x-model="forwardNote"
                rows="2"
                maxlength="5000"
                placeholder="Add a note (optional)..."
                aria-label="Forward note"
                class="mt-3 w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
            ></textarea>

            <!-- Target Channel / DM / Group Picker -->
            <input
                type="text"
                x-model="forwardTargetQuery"
                placeholder="Search channels, people, or group chats..."
                aria-label="Filter forward targets"
                class="mt-2 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
            />
            <div class="relay-scroll mt-2 max-h-44 space-y-1 overflow-y-auto">
                <template x-for="tgt in forwardTargets()" :key="'fwd-' + tgt.type + '-' + tgt.id">
                    <button
                        type="button"
                        :disabled="forwardingBusy"
                        @click="selectedForwardTarget = tgt; forwardError = ''"
                        :class="selectedForwardTarget && selectedForwardTarget.type === tgt.type && selectedForwardTarget.id === tgt.id
                            ? 'border-indigo-300 bg-indigo-50 text-slate-900'
                            : 'border-transparent text-slate-700 hover:bg-slate-100'"
                        class="flex w-full items-center justify-between rounded-lg border px-3 py-2 text-left text-xs transition disabled:opacity-50"
                    >
                        <span class="truncate font-medium" x-text="tgt.label"></span>
                        <span class="shrink-0 text-[10px] text-slate-500" x-text="tgt.kindLabel"></span>
                    </button>
                </template>
                <p x-show="forwardTargets().length === 0" class="py-4 text-center text-xs text-slate-400">No matching conversations</p>
            </div>

            <p x-show="forwardError" class="mt-2 text-xs text-red-600" x-text="forwardError"></p>

            <div class="mt-4 flex items-center justify-end gap-2">
                <button type="button" @click="closeForwardModal()" class="rounded-xl border border-slate-200 px-3.5 py-1.5 text-xs text-slate-600 hover:bg-slate-50">Cancel</button>
                <button
                    type="button"
                    :disabled="!selectedForwardTarget || forwardingBusy"
                    @click="submitForwardMessage(selectedForwardTarget)"
                    style="background-color: var(--relay-primary);"
                    class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-40"
                    x-text="forwardingBusy ? 'Forwarding...' : 'Forward'"
                ></button>
            </div>
        </div>
    </div>

    <!-- Custom Schedule / Reschedule Time Modal -->
    <div
        x-show="showCustomScheduleModal"
        x-cloak
        x-transition.opacity.duration.150ms
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showCustomScheduleModal = false; reschedulingItem = null; customScheduleError = ''" class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
            <h3 class="text-sm font-semibold text-slate-900" x-text="reschedulingItem ? 'Reschedule message' : 'Schedule message'"></h3>
            <p class="mt-1 text-xs text-slate-500" x-text="'Choose a date and time (' + localTimezoneName() + ').'"></p>
            <input
                type="datetime-local"
                x-model="customScheduleAt"
                :min="minScheduleLocalDateTime()"
                @input="customScheduleError = ''"
                aria-label="Schedule date and time"
                class="mt-3 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none"
            />
            <p x-show="customScheduleError" class="mt-2 text-xs text-red-600" x-text="customScheduleError"></p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="showCustomScheduleModal = false; reschedulingItem = null; customScheduleError = ''" class="rounded-xl border border-slate-200 px-3.5 py-1.5 text-xs text-slate-600 hover:bg-slate-50">Cancel</button>
                <button
                    type="button"
                    @click="submitCustomScheduleModal()"
                    style="background-color: var(--relay-primary);"
                    class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white hover:opacity-90"
                    x-text="reschedulingItem ? 'Reschedule' : 'Schedule'"
                ></button>
            </div>
        </div>
    </div>

    <!-- Custom Reminder Modal -->
    <div
        x-show="showReminderModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Set message reminder"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeCustomReminderModal()" class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl">
            <h3 class="text-sm font-semibold text-slate-900">Remind me about this</h3>
            <p class="mt-1 text-xs text-slate-500" x-text="'Choose when to be notified (' + localTimezoneName() + ').'"></p>
            <div x-show="remindingMessage" class="mt-2.5 rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-600">
                <span class="font-semibold text-slate-900" x-text="remindingMessage?.sender?.name || 'User'"></span>:
                <span class="line-clamp-2" x-text="remindingMessage?.body || (remindingMessage?.forward_metadata?.body || '')"></span>
            </div>
            <input
                type="datetime-local"
                x-model="customReminderAt"
                :min="minScheduleLocalDateTime()"
                @input="customReminderError = ''"
                aria-label="Reminder date and time"
                class="mt-3 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none"
            />
            <p x-show="customReminderError" class="mt-2 text-xs text-red-600" x-text="customReminderError"></p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="closeCustomReminderModal()" class="rounded-xl border border-slate-200 px-3.5 py-1.5 text-xs text-slate-600 hover:bg-slate-50">Cancel</button>
                <button
                    type="button"
                    :disabled="savingReminder"
                    @click="submitCustomReminderModal()"
                    style="background-color: var(--relay-primary);"
                    class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white hover:opacity-90 disabled:opacity-50"
                    x-text="savingReminder ? 'Saving...' : 'Set reminder'"
                ></button>
            </div>
        </div>
    </div>

    <!-- Create / Edit Channel Modal (Admin) -->
    <div
        x-show="showChannelModal"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div
            @click.away="showChannelModal = false"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl"
        >
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900" x-text="channelForm.id ? 'Channel settings' : 'Create a channel'"></h3>
                <button @click="showChannelModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form @submit.prevent="saveChannel()" class="relay-scroll flex-1 overflow-y-auto p-5 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-slate-500">Name</label>
                    <input
                        type="text"
                        required
                        x-model="channelForm.name"
                        placeholder="e.g. announcements, dev-team"
                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Description</label>
                    <input
                        type="text"
                        x-model="channelForm.description"
                        placeholder="What is this channel about?"
                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Visibility</label>
                        <select x-model="channelForm.visibility" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none">
                            <option value="public">Public (Everyone)</option>
                            <option value="private">Private (Permissions)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Who can post</label>
                        <select x-model="channelForm.post_policy" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none">
                            <option value="all_members">All Members</option>
                            <option value="admins_only">Admins Only</option>
                            <option value="selected">Selected Permissions</option>
                        </select>
                    </div>
                </div>

                <!-- Granular Permissions -->
                <div x-show="channelForm.visibility === 'private' || channelForm.post_policy === 'selected'" class="border-t border-slate-100 pt-4">
                    <div class="mb-2.5 flex items-center justify-between">
                        <span class="text-xs font-medium text-slate-600">Access &amp; posting rules</span>
                        <button type="button" @click="addPermissionRow()" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">
                            + Add rule
                        </button>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(perm, idx) in channelForm.permissions" :key="'perm-' + idx">
                            <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 p-2">
                                <select x-model="perm.target_type" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-900">
                                    <option value="role">Role</option>
                                    <option value="department">Department</option>
                                    <option value="user">User</option>
                                </select>

                                <select x-model.number="perm.target_id" class="flex-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-900">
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

                                <label class="flex items-center gap-1 text-xs text-slate-600">
                                    <input type="checkbox" x-model="perm.can_view" class="rounded border-slate-300 bg-white text-indigo-600" /> View
                                </label>
                                <label class="flex items-center gap-1 text-xs text-slate-600">
                                    <input type="checkbox" x-model="perm.can_post" class="rounded border-slate-300 bg-white text-indigo-600" /> Post
                                </label>

                                <button type="button" @click="channelForm.permissions.splice(idx, 1)" class="px-1 text-sm text-slate-400 hover:text-red-400">
                                    &times;
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 pt-4">
                    <button
                        x-show="channelForm.id"
                        type="button"
                        @click="archiveChannel(channelForm.id)"
                        class="text-xs font-medium text-red-600 hover:text-red-700"
                    >
                        Archive channel
                    </button>
                    <div class="ml-auto flex items-center gap-2">
                        <button type="button" @click="showChannelModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            style="background-color: var(--relay-primary);"
                            class="rounded-xl px-4 py-2 text-xs font-medium text-white shadow-xs transition hover:opacity-90 active:scale-95"
                        >
                            Save changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Centralized Slack-Style Settings & Preferences Page Modal -->
    <div
        x-show="showSettingsModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Settings and preferences"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeSettingsPage()" class="flex h-[min(86vh,650px)] w-full max-w-3xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <!-- Settings Left Side Tabs -->
            <aside class="flex w-48 shrink-0 flex-col border-r border-slate-100 bg-slate-50 p-3 sm:w-52" aria-label="Settings sections">
                <div class="mb-3 px-2.5 pt-1">
                    <h2 class="text-sm font-bold text-slate-900">Settings</h2>
                    <p class="text-[11px] text-slate-400" x-text="workspace.name || 'Workspace'"></p>
                </div>
                <nav class="space-y-1 flex-1" role="tablist" aria-orientation="vertical">
                    <template x-for="tab in [
                        { key: 'general', label: 'General' },
                        { key: 'theme', label: 'Themes & Colors' },
                        { key: 'profile', label: 'Profile' },
                        { key: 'notifications', label: 'Notifications & Status' },
                        { key: 'workspace', label: 'Workspace' }
                    ]" :key="'set-tab-' + tab.key">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="settingsTab === tab.key"
                            @click="openSettingsPage(tab.key)"
                            :class="settingsTab === tab.key ? 'bg-white text-slate-900 font-semibold shadow-2xs ring-1 ring-slate-200/80' : 'text-slate-500 hover:bg-slate-100 hover:text-slate-800'"
                            class="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-xs transition"
                            x-text="tab.label"
                        ></button>
                    </template>
                </nav>
                <div class="border-t border-slate-100 pt-2">
                    <button
                        type="button"
                        @click="closeSettingsPage()"
                        class="w-full rounded-lg px-2.5 py-1.5 text-left text-[11px] text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                    >Close (Esc)</button>
                </div>
            </aside>

            <!-- Settings Right Content Panel -->
            <div class="flex flex-1 flex-col overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-3.5">
                    <h3
                        class="text-sm font-semibold text-slate-900"
                        x-text="settingsTab === 'general' ? 'General Preferences' : (settingsTab === 'theme' ? 'Themes & Colors' : (settingsTab === 'profile' ? 'Profile' : (settingsTab === 'notifications' ? 'Notifications & Status' : 'Workspace & Account')))"
                    ></h3>
                    <button type="button" @click="closeSettingsPage()" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close settings">&times;</button>
                </div>

                <div class="relay-scroll flex-1 overflow-y-auto p-6 space-y-5">
                    <p x-show="settingsError" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700" x-text="settingsError"></p>

                    <!-- TAB 1: GENERAL -->
                    <section x-show="settingsTab === 'general'" class="space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Display &amp; Formatting</h4>
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <p class="text-xs font-medium text-slate-900">Time format</p>
                                    <p class="text-[11px] text-slate-500">Choose how message timestamps are shown</p>
                                </div>
                                <select x-model="generalSettings.time_format" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-900">
                                    <option value="12h">12-hour (e.g. 2:30 PM)</option>
                                    <option value="24h">24-hour (e.g. 14:30)</option>
                                </select>
                            </div>
                            <label class="flex items-center justify-between gap-4 cursor-pointer">
                                <div>
                                    <p class="text-xs font-medium text-slate-900">Compact message density</p>
                                    <p class="text-[11px] text-slate-500">Tighter vertical spacing between messages</p>
                                </div>
                                <input type="checkbox" x-model="generalSettings.compact_mode" class="h-4 w-4 rounded border-slate-300 bg-white text-indigo-600" />
                            </label>
                            <label class="flex items-center justify-between gap-4 cursor-pointer">
                                <div>
                                    <p class="text-xs font-medium text-slate-900">Show formatting toolbar</p>
                                    <p class="text-[11px] text-slate-500">Display bold, italic, link, and list buttons in the composer</p>
                                </div>
                                <input type="checkbox" x-model="generalSettings.show_formatting_bar" @change="showFormattingBar = generalSettings.show_formatting_bar" class="h-4 w-4 rounded border-slate-300 bg-white text-indigo-600" />
                            </label>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Messaging Behavior</h4>
                            <label class="flex items-center justify-between gap-4 cursor-pointer">
                                <div>
                                    <p class="text-xs font-medium text-slate-900">Press Enter to send</p>
                                    <p class="text-[11px] text-slate-500">When disabled, use Ctrl/Cmd+Enter to send messages</p>
                                </div>
                                <input type="checkbox" x-model="generalSettings.enter_to_send" class="h-4 w-4 rounded border-slate-300 bg-white text-indigo-600" />
                            </label>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Keyboard Shortcuts</h4>
                            <div class="grid grid-cols-2 gap-2 text-[11px] text-slate-600">
                                <div class="flex items-center justify-between rounded-lg border border-slate-200/70 bg-white px-2.5 py-1.5"><span>Global search</span><kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px]">Ctrl+K</kbd></div>
                                <div class="flex items-center justify-between rounded-lg border border-slate-200/70 bg-white px-2.5 py-1.5"><span>Mark unread</span><kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px]">U</kbd></div>
                                <div class="flex items-center justify-between rounded-lg border border-slate-200/70 bg-white px-2.5 py-1.5"><span>Copy link</span><kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px]">L</kbd></div>
                                <div class="flex items-center justify-between rounded-lg border border-slate-200/70 bg-white px-2.5 py-1.5"><span>Save message</span><kbd class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px]">Ctrl+Shift+S</kbd></div>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button
                                type="button"
                                :disabled="savingSettings"
                                @click="saveSettings('general')"
                                style="background-color: var(--relay-primary);"
                                class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                                x-text="savingSettings ? 'Saving...' : 'Save general settings'"
                            ></button>
                        </div>
                    </section>

                    <!-- TAB 2: THEMES & COLORS -->
                    <section x-show="settingsTab === 'theme'" class="space-y-4">
                        <div>
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Theme Presets</h4>
                            <div class="mt-2.5 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                                <template x-for="preset in themePresets" :key="'tp-' + preset.id">
                                    <button
                                        type="button"
                                        @click="selectThemePreset(preset)"
                                        :class="themeForm.preset === preset.id ? 'border-slate-900 bg-slate-100/80 ring-1 ring-slate-900/10' : 'border-slate-200 bg-slate-50 hover:border-slate-300'"
                                        class="flex items-center gap-2.5 rounded-xl border p-2.5 text-left transition"
                                    >
                                        <span class="flex shrink-0 -space-x-1">
                                            <span :style="{ backgroundColor: preset.sidebar_bg }" class="h-5 w-5 rounded-full border border-black/15"></span>
                                            <span :style="{ backgroundColor: preset.primary_color }" class="h-5 w-5 rounded-full border border-black/15"></span>
                                            <span :style="{ backgroundColor: preset.accent_color }" class="h-5 w-5 rounded-full border border-black/15"></span>
                                        </span>
                                        <span class="truncate text-xs font-medium text-slate-900" x-text="preset.name"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Custom Color Pickers -->
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Custom Theme Colors</h4>
                                <button type="button" @click="resetThemeToDefault()" class="text-[11px] font-medium text-indigo-600 hover:text-indigo-700">Reset to default</button>
                            </div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <template x-for="field in [
                                    { key: 'sidebar_bg', label: 'Workspace & rail background' },
                                    { key: 'sidebar_text', label: 'Rail icons & text' },
                                    { key: 'primary_color', label: 'Primary buttons & workspace tile' },
                                    { key: 'accent_color', label: 'Unread badges & highlights' }
                                ]" :key="'tf-' + field.key">
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200/80 bg-white px-3 py-2">
                                        <span class="text-xs text-slate-600" x-text="field.label"></span>
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="color"
                                                x-model="themeForm[field.key]"
                                                @input="themeForm.preset = 'custom'; applyThemeVariables(themeForm)"
                                                :aria-label="field.label"
                                                class="h-6 w-7 cursor-pointer rounded border border-slate-200 bg-transparent p-0"
                                            />
                                            <span class="font-mono text-[11px] uppercase text-slate-500" x-text="themeForm[field.key]"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Live Mini Preview -->
                        <div class="overflow-hidden rounded-xl border border-slate-200">
                            <div :style="{ backgroundColor: themeForm.sidebar_bg, color: themeForm.sidebar_text }" class="flex items-center justify-between px-4 py-2.5">
                                <div class="flex items-center gap-2">
                                    <span :style="{ backgroundColor: themeForm.primary_color }" class="rounded-md px-2 py-0.5 text-xs font-semibold text-white"># general</span>
                                    <span class="text-xs opacity-85">Live theme preview</span>
                                </div>
                                <span :style="{ backgroundColor: themeForm.accent_color }" class="rounded-full px-2 py-0.5 text-[10px] font-semibold text-white">3 unread</span>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button
                                type="button"
                                :disabled="savingSettings"
                                @click="saveSettings('theme')"
                                style="background-color: var(--relay-primary);"
                                class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                                x-text="savingSettings ? 'Saving...' : 'Save theme'"
                            ></button>
                        </div>
                    </section>

                    <!-- TAB 3: PROFILE -->
                    <section x-show="settingsTab === 'profile'">
                        <form @submit.prevent="saveProfile()" class="space-y-4">
                            <div class="flex items-center gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <div class="relative shrink-0">
                                    <template x-if="profileForm.avatarPreview || (currentUser.avatar && !profileForm.removeAvatar)">
                                        <img :src="profileForm.avatarPreview || currentUser.avatar" :alt="currentUser.name" class="h-16 w-16 rounded-2xl object-cover ring-1 ring-slate-200" />
                                    </template>
                                    <template x-if="!profileForm.avatarPreview && (!currentUser.avatar || profileForm.removeAvatar)">
                                        <div
                                            :style="`background-color: ${avatarColor(currentUser.id)}`"
                                            class="flex h-16 w-16 items-center justify-center rounded-2xl text-lg font-bold text-white ring-1 ring-slate-200"
                                            x-text="currentUser.initials"
                                        ></div>
                                    </template>
                                    <span
                                        :class="presenceDotClass(currentUser.id, 'border-white')"
                                        class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full border-2"
                                    ></span>
                                </div>
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <p class="truncate text-sm font-semibold text-slate-900" x-text="currentUser.name"></p>
                                    <p class="truncate text-xs text-slate-500" x-text="currentUser.email || ''"></p>
                                    <div class="flex flex-wrap items-center gap-2 pt-0.5">
                                        <label class="cursor-pointer rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">
                                            Upload photo
                                            <input type="file" accept="image/*" class="hidden" @change="handleAvatarSelected($event)" />
                                        </label>
                                        <button
                                            x-show="currentUser.avatar || profileForm.avatarPreview"
                                            type="button"
                                            @click="removeAvatarPreview()"
                                            class="rounded-lg px-2 py-1 text-[11px] text-slate-500 transition hover:bg-red-50 hover:text-red-600"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-slate-500">Display name</label>
                                <input
                                    type="text"
                                    required
                                    maxlength="80"
                                    x-model="profileForm.displayName"
                                    class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:outline-none"
                                />
                            </div>

                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3 text-xs text-slate-600 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-400">Presence</span>
                                    <span class="capitalize font-medium text-slate-900" x-text="presenceLabel(currentUser.id)"></span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <span class="text-slate-400">Role</span>
                                    <span class="font-medium text-slate-900" x-text="currentUser.is_admin ? 'Workspace Admin' : 'Member'"></span>
                                </div>
                            </div>

                            <div class="flex justify-end">
                                <button
                                    type="submit"
                                    :disabled="savingProfile"
                                    style="background-color: var(--relay-primary);"
                                    class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                                    x-text="savingProfile ? 'Saving...' : 'Save profile'"
                                ></button>
                            </div>
                        </form>
                    </section>

                    <!-- TAB 4: NOTIFICATIONS & STATUS -->
                    <section x-show="settingsTab === 'notifications'" class="space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Availability</h4>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" @click="setAvailability('active')" :class="userPresence(currentUser.id) === 'active' ? 'border-emerald-300 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'" class="rounded-lg border px-3 py-1.5 text-xs font-medium transition">Active</button>
                                <button type="button" @click="setAvailability('away')" :class="userPresence(currentUser.id) === 'away' ? 'border-amber-300 bg-amber-50 text-amber-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'" class="rounded-lg border px-3 py-1.5 text-xs font-medium transition">Away</button>
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Custom Status</h4>
                            <div class="flex items-center gap-2">
                                <input type="text" maxlength="16" x-model="statusForm.emoji" placeholder="😊" class="w-12 rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-center text-sm text-slate-900" />
                                <input type="text" maxlength="100" x-model="statusForm.text" placeholder="What's your status?" class="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900" />
                                <select x-model="statusForm.expiresIn" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs text-slate-900">
                                    <option value="never">Don't clear</option>
                                    <option value="30m">30 min</option>
                                    <option value="1h">1 hour</option>
                                    <option value="4h">4 hours</option>
                                    <option value="today">Today</option>
                                </select>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="preset in statusPresets" :key="'st-set-' + preset.text">
                                    <button type="button" @click="statusForm.emoji = preset.emoji; statusForm.text = preset.text" class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] text-slate-600 hover:bg-slate-100" x-text="preset.emoji + ' ' + preset.text"></button>
                                </template>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="clearCustomStatus()" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-600 hover:bg-slate-50">Clear status</button>
                                <button type="button" @click="saveCustomStatus()" style="background-color: var(--relay-primary);" class="rounded-lg px-3 py-1.5 text-xs font-medium text-white hover:opacity-90">Save status</button>
                            </div>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Pause Notifications (Do Not Disturb)</h4>
                                <span x-show="isNotificationsPaused(currentUser.id)" class="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-amber-200">Paused</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" @click="pauseNotifications('30m')" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-100">30 minutes</button>
                                <button type="button" @click="pauseNotifications('1h')" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-100">1 hour</button>
                                <button type="button" @click="pauseNotifications('2h')" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-100">2 hours</button>
                                <button type="button" @click="pauseNotifications('tomorrow')" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs text-slate-700 hover:bg-slate-100">Until tomorrow</button>
                                <button x-show="isNotificationsPaused(currentUser.id)" type="button" @click="pauseNotifications('resume')" class="rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-100">Resume</button>
                            </div>
                        </div>
                    </section>

                    <!-- TAB 5: WORKSPACE -->
                    <section x-show="settingsTab === 'workspace'" class="space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                            <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">Workspace Overview</h4>
                            <div class="flex items-center justify-between text-xs"><span class="text-slate-500">Workspace name</span><span class="font-medium text-slate-900" x-text="workspace.name || 'Relay'"></span></div>
                            <div x-show="workspace.domain" class="flex items-center justify-between text-xs"><span class="text-slate-500">Domain</span><span class="text-slate-700" x-text="workspace.domain"></span></div>
                            <div class="flex items-center justify-between text-xs"><span class="text-slate-500">Members</span><span class="text-slate-700" x-text="(workspace.member_count || 0) + ' total · ' + (workspace.online_count || 0) + ' online'"></span></div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                x-show="currentUser.can_invite"
                                type="button"
                                @click="closeSettingsPage(); openInviteModal()"
                                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                            >Manage invitations</button>
                            <button
                                type="button"
                                @click="closeSettingsPage(); openBrowseChannelsModal()"
                                class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                            >Browse channels</button>
                            <button
                                type="button"
                                @click="signOut()"
                                class="ml-auto rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs font-medium text-red-700 transition hover:bg-red-100"
                            >Sign out</button>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>

    <!-- View & Edit Profile Modal -->
    <div
        x-show="showProfileModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="View and edit profile"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showProfileModal = false" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900">Profile</h3>
                <button type="button" @click="showProfileModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close profile modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form @submit.prevent="saveProfile()" class="p-5 space-y-4">
                <div class="flex items-center gap-4">
                    <div class="relative shrink-0">
                        <template x-if="profileForm.avatarPreview || (currentUser.avatar && !profileForm.removeAvatar)">
                            <img :src="profileForm.avatarPreview || currentUser.avatar" :alt="currentUser.name" class="h-16 w-16 rounded-2xl object-cover ring-1 ring-slate-200" />
                        </template>
                        <template x-if="!profileForm.avatarPreview && (!currentUser.avatar || profileForm.removeAvatar)">
                            <div
                                :style="`background-color: ${avatarColor(currentUser.id)}`"
                                class="flex h-16 w-16 items-center justify-center rounded-2xl text-lg font-bold text-white ring-1 ring-slate-200"
                                x-text="currentUser.initials"
                            ></div>
                        </template>
                        <span
                            :class="presenceDotClass(currentUser.id, 'border-white')"
                            class="absolute -bottom-0.5 -right-0.5 h-3.5 w-3.5 rounded-full border-2"
                        ></span>
                    </div>
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <p class="truncate text-sm font-semibold text-slate-900" x-text="currentUser.name"></p>
                        <p class="truncate text-xs text-slate-500" x-text="currentUser.email || ''"></p>
                        <div class="flex flex-wrap items-center gap-2 pt-0.5">
                            <label class="cursor-pointer rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-[11px] font-medium text-slate-700 transition hover:bg-slate-100">
                                Upload photo
                                <input type="file" accept="image/*" class="hidden" @change="handleAvatarSelected($event)" />
                            </label>
                            <button
                                x-show="currentUser.avatar || profileForm.avatarPreview"
                                type="button"
                                @click="removeAvatarPreview()"
                                class="rounded-lg px-2 py-1 text-[11px] text-slate-500 transition hover:bg-red-50 hover:text-red-600"
                            >
                                Remove
                            </button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Display name</label>
                    <input
                        type="text"
                        required
                        maxlength="80"
                        x-model="profileForm.displayName"
                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="rounded-xl border border-slate-100 bg-slate-50 p-3 text-xs text-slate-600 space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Presence</span>
                        <span class="capitalize font-medium text-slate-900" x-text="presenceLabel(currentUser.id)"></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-slate-400">Role</span>
                        <span class="font-medium text-slate-900" x-text="currentUser.is_admin ? 'Workspace Admin' : 'Member'"></span>
                    </div>
                    <div x-show="currentUser.status_text || currentUser.status_emoji" class="flex items-center justify-between">
                        <span class="text-slate-400">Status</span>
                        <span class="truncate font-medium text-slate-900" x-text="((currentUser.status_emoji || '') + ' ' + (currentUser.status_text || '')).trim()"></span>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="showProfileModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button
                        type="submit"
                        :disabled="savingProfile"
                        style="background-color: var(--relay-primary);"
                        class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                    >
                        Save changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Set Custom Status Modal -->
    <div
        x-show="showStatusModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Set a status"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showStatusModal = false" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900">Set a status</h3>
                <button type="button" @click="showStatusModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close status modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form @submit.prevent="saveCustomStatus()" class="p-5 space-y-4">
                <div class="flex items-center gap-2">
                    <input
                        type="text"
                        maxlength="8"
                        x-model="statusForm.emoji"
                        placeholder="🙂"
                        aria-label="Status emoji"
                        class="w-14 rounded-xl border border-slate-200 bg-slate-50 px-2 py-2 text-center text-base text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                    <input
                        type="text"
                        maxlength="120"
                        x-model="statusForm.text"
                        placeholder="What's your status?"
                        aria-label="Status text"
                        class="flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="space-y-1.5">
                    <p class="text-[11px] font-medium text-slate-500">Suggestions</p>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="preset in statusPresets" :key="preset.text">
                            <button
                                type="button"
                                @click="statusForm.emoji = preset.emoji; statusForm.text = preset.text"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs text-slate-600 transition hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900"
                            >
                                <span x-text="preset.emoji"></span>
                                <span x-text="preset.text"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Clear after</label>
                    <select x-model="statusForm.expiresIn" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none">
                        <option value="never">Don't clear</option>
                        <option value="30m">30 minutes</option>
                        <option value="1h">1 hour</option>
                        <option value="4h">4 hours</option>
                        <option value="today">Today</option>
                        <option value="week">This week</option>
                    </select>
                </div>

                <div class="flex items-center justify-between pt-1">
                    <button
                        type="button"
                        @click="clearCustomStatus(); showStatusModal = false"
                        class="text-xs font-medium text-slate-500 hover:text-slate-900"
                    >
                        Clear status
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="showStatusModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                        <button
                            type="submit"
                            style="background-color: var(--relay-primary);"
                            class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90"
                        >
                            Save
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Invite Member Modal -->
    <div
        x-show="showInviteModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Invite people to workspace"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showInviteModal = false" class="flex max-h-[90vh] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900" x-text="'Invite people to ' + (workspace.name || 'Relay')"></h3>
                <button type="button" @click="showInviteModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close invite modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form @submit.prevent="submitInvite()" class="relay-scroll flex-1 overflow-y-auto p-5 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-slate-500">Email address</label>
                    <input
                        type="email"
                        required
                        x-model="inviteForm.email"
                        placeholder="colleague@company.com"
                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Role</label>
                    <select x-model="inviteForm.role" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 focus:border-slate-400 focus:bg-white focus:outline-none">
                        <option value="member">Member</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Note (optional)</label>
                    <input
                        type="text"
                        maxlength="500"
                        x-model="inviteForm.note"
                        placeholder="Welcome to the team workspace!"
                        class="mt-1.5 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div x-show="pendingInvites.length > 0" class="border-t border-slate-100 pt-3 space-y-2">
                    <p class="text-[11px] font-medium text-slate-500">Recent invitations</p>
                    <template x-for="inv in pendingInvites" :key="'inv-' + inv.id">
                        <div class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-slate-900" x-text="inv.email"></p>
                                <p class="text-[10px] capitalize text-slate-500" x-text="inv.role + ' · ' + inv.status"></p>
                            </div>
                            <button
                                x-show="inv.status === 'pending'"
                                type="button"
                                @click="revokeInvite(inv)"
                                class="shrink-0 rounded-md px-2 py-1 text-[11px] text-slate-500 hover:bg-red-50 hover:text-red-600"
                            >
                                Revoke
                            </button>
                        </div>
                    </template>
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="showInviteModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Close</button>
                    <button
                        type="submit"
                        :disabled="sendingInvite"
                        style="background-color: var(--relay-primary);"
                        class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                    >
                        Send invite
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Browse Channels Modal -->
    <div
        x-show="showBrowseChannelsModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Browse channels"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showBrowseChannelsModal = false" class="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Browse channels</h3>
                    <p class="text-[11px] text-slate-500">Discover and join public or permitted private channels.</p>
                </div>
                <button type="button" @click="showBrowseChannelsModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close browse channels modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <div class="border-b border-slate-100 px-5 py-3 space-y-2.5">
                <input
                    type="text"
                    x-model="browseChannelQuery"
                    placeholder="Search channels by name or description..."
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                />
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" @click="browseChannelFilter = 'all'" :class="browseChannelFilter === 'all' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'" class="rounded-lg px-2.5 py-1 text-xs font-medium transition">All</button>
                    <button type="button" @click="browseChannelFilter = 'public'" :class="browseChannelFilter === 'public' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'" class="rounded-lg px-2.5 py-1 text-xs font-medium transition">Public</button>
                    <button type="button" @click="browseChannelFilter = 'private'" :class="browseChannelFilter === 'private' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'" class="rounded-lg px-2.5 py-1 text-xs font-medium transition">Private</button>
                    <button type="button" @click="browseChannelFilter = 'joined'" :class="browseChannelFilter === 'joined' ? 'bg-slate-900 text-white' : 'text-slate-500 hover:bg-slate-100'" class="rounded-lg px-2.5 py-1 text-xs font-medium transition">Joined</button>
                </div>
            </div>

            <div class="relay-scroll flex-1 overflow-y-auto p-4 space-y-2">
                <div x-show="loadingBrowseChannels" class="py-12 text-center text-xs text-slate-500">
                    Loading channels...
                </div>

                <div x-show="!loadingBrowseChannels && browseChannelsError" class="rounded-xl border border-red-200 bg-red-50 p-4 text-center">
                    <p class="text-xs text-red-700" x-text="browseChannelsError"></p>
                    <button type="button" @click="loadBrowseChannels()" class="mt-2 rounded-lg border border-red-200 bg-white px-3 py-1 text-xs text-red-700 hover:bg-red-50">Retry</button>
                </div>

                <template x-if="!loadingBrowseChannels && !browseChannelsError">
                    <div class="space-y-2">
                        <template x-for="ch in filteredBrowseChannels()" :key="'br-ch-' + ch.id">
                            <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 transition hover:border-slate-300 hover:bg-white">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-sm text-slate-500" x-text="ch.visibility === 'private' ? '🔒' : '#'"></span>
                                        <span class="truncate text-sm font-semibold text-slate-900" x-text="ch.name"></span>
                                        <span x-show="ch.visibility === 'private'" class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] text-slate-600">Private</span>
                                        <span x-show="ch.is_member" class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700">Joined</span>
                                    </div>
                                    <p class="mt-0.5 truncate text-xs text-slate-500" x-text="ch.description || 'No description'"></p>
                                    <p class="mt-1 text-[11px] text-slate-400">
                                        <span x-text="(ch.member_count || 0) + ' member' + ((ch.member_count || 0) === 1 ? '' : 's')"></span>
                                        <span x-show="ch.member_role"> &middot; <span class="capitalize" x-text="ch.member_role"></span></span>
                                    </p>
                                </div>

                                <div class="flex shrink-0 items-center gap-2">
                                    <template x-if="ch.is_member">
                                        <div class="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="openChannelFromBrowser(ch)"
                                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                                            >
                                                Open
                                            </button>
                                            <button
                                                type="button"
                                                @click="openLeaveChannelModal(ch)"
                                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-500 transition hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                                            >
                                                Leave
                                            </button>
                                        </div>
                                    </template>
                                    <template x-if="!ch.is_member">
                                        <button
                                            type="button"
                                            :disabled="channelActionLoadingId === ch.id"
                                            @click="joinChannel(ch)"
                                            style="background-color: var(--relay-primary);"
                                            class="rounded-lg px-3.5 py-1.5 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                                            x-text="channelActionLoadingId === ch.id ? 'Joining...' : 'Join'"
                                        ></button>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <div x-show="filteredBrowseChannels().length === 0" class="py-10 text-center text-xs text-slate-400">
                            No channels match your filter.
                        </div>
                    </div>
                </template>
            </div>

            <div class="flex items-center justify-between border-t border-slate-100 px-5 py-3">
                <span class="text-[11px] text-slate-400" x-text="browsableChannels.length + ' accessible channel(s)'"></span>
                <div class="flex items-center gap-2">
                    <button
                        x-show="currentUser.is_admin"
                        type="button"
                        @click="showBrowseChannelsModal = false; openCreateChannelModal()"
                        style="background-color: var(--relay-primary);"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white transition hover:opacity-90"
                    >
                        + Create channel
                    </button>
                    <button type="button" @click="showBrowseChannelsModal = false" class="rounded-xl border border-slate-200 px-3.5 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Leave Channel Confirmation Modal -->
    <div
        x-show="showLeaveChannelModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Leave channel confirmation"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showLeaveChannelModal = false" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900" x-text="'Leave #' + (leaveModalChannel?.name || 'channel') + '?'"></h3>
                <button type="button" @click="showLeaveChannelModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close leave modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-5 space-y-4">
                <p class="text-xs leading-relaxed text-slate-600">
                    This channel will be removed from your sidebar.
                    <span x-show="leaveModalChannel?.visibility === 'private'">Because this is a private channel, you will only be able to rejoin if you still have channel access permissions or are invited back.</span>
                    <span x-show="leaveModalChannel?.visibility !== 'private'">You can rejoin this public channel anytime from Browse channels.</span>
                </p>

                <div
                    x-show="leaveModalChannel && leaveModalChannel.can_leave === false && leaveModalChannel.leave_blocked_reason"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 space-y-2"
                >
                    <p x-text="leaveModalChannel?.leave_blocked_reason"></p>
                    <button
                        type="button"
                        @click="const ch = leaveModalChannel; showLeaveChannelModal = false; openChannelMembersModal(ch)"
                        class="rounded-lg border border-amber-300 bg-white px-2.5 py-1 text-[11px] font-medium text-amber-900 hover:bg-amber-100/60"
                    >
                        Manage members &amp; roles
                    </button>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" @click="showLeaveChannelModal = false" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        :disabled="leavingChannel || (leaveModalChannel && leaveModalChannel.can_leave === false)"
                        @click="confirmLeaveChannel()"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-medium text-white transition hover:bg-red-500 disabled:cursor-not-allowed disabled:opacity-50"
                        x-text="leavingChannel ? 'Leaving...' : 'Leave channel'"
                    ></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Code Channel Modal -->
    <div
        x-show="showCodeChannelModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Create a code channel"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeCodeChannelModal()" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <div class="flex items-center gap-2">
                    <span class="rounded bg-indigo-50 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-indigo-700">&lt;/&gt;</span>
                    <h3 class="text-sm font-semibold text-slate-900">Create a code channel</h3>
                </div>
                <button type="button" @click="closeCodeChannelModal()" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close code channel modal">&times;</button>
            </div>
            <form @submit.prevent="submitCodeChannel()" class="space-y-3.5 p-5">
                <div x-show="codeChannelSourceMessage" class="rounded-xl border border-slate-200 border-l-2 border-l-indigo-400/70 bg-slate-50 p-3">
                    <div class="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span class="font-medium text-slate-900" x-text="codeChannelSourceMessage?.sender?.name || 'Origin message'"></span>
                        <span x-text="formatLocalTime(codeChannelSourceMessage?.created_at)"></span>
                    </div>
                    <p class="mt-1 line-clamp-3 whitespace-pre-wrap break-words font-mono text-[11px] text-slate-600" x-text="codeChannelSourceMessage?.body || (codeChannelSourceMessage?.forward_metadata?.body || '')"></p>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Channel name</label>
                    <input
                        type="text"
                        x-model="codeChannelForm.name"
                        required
                        maxlength="80"
                        placeholder="e.g. code-review-auth"
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Visibility</label>
                        <select x-model="codeChannelForm.visibility" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900">
                            <option value="public">Public</option>
                            <option value="private">Private</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-slate-600">Language (optional)</label>
                        <input
                            type="text"
                            x-model="codeChannelForm.language"
                            maxlength="40"
                            placeholder="php, ts, sql..."
                            class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                        />
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-600">Context note (optional)</label>
                    <textarea
                        x-model="codeChannelForm.note"
                        rows="2"
                        maxlength="1000"
                        placeholder="What should the team inspect or debug here?"
                        class="w-full resize-none rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:bg-white focus:outline-none"
                    ></textarea>
                </div>

                <p x-show="codeChannelError" class="text-xs text-red-600" x-text="codeChannelError"></p>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="closeCodeChannelModal()" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button
                        type="submit"
                        :disabled="creatingCodeChannel || !codeChannelForm.name.trim()"
                        style="background-color: var(--relay-primary);"
                        class="rounded-xl px-4 py-2 text-xs font-medium text-white transition hover:opacity-90 disabled:opacity-40"
                        x-text="creatingCodeChannel ? 'Creating...' : 'Create & open channel'"
                    ></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Connect to Apps Modal -->
    <div
        x-show="showAppShortcutsModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Connect to apps"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeAppShortcutsModal()" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900">Connect to apps</h3>
                <button type="button" @click="closeAppShortcutsModal()" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close apps modal">&times;</button>
            </div>
            <div class="space-y-3.5 p-5">
                <div x-show="appShortcutTargetMessage" class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                    <span class="block text-[10px] font-medium uppercase tracking-wide text-slate-400">Selected message</span>
                    <span class="mt-1 line-clamp-2 block" x-text="appShortcutTargetMessage?.body || (appShortcutTargetMessage?.forward_metadata?.body || '')"></span>
                </div>

                <!-- Empty / Unconfigured Workspace Apps State -->
                <div x-show="appActions.length === 0" class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-4 text-center">
                    <p class="text-xs font-medium text-slate-700">No workspace apps configured</p>
                    <p class="mt-1 text-[11px] leading-relaxed text-slate-500">
                        Connect external shortcuts (such as GitHub, Linear, Jira, or custom webhooks) via
                        <code class="rounded bg-slate-200/70 px-1 py-0.5 text-[10px] text-indigo-700">relay.apps.actions</code>
                        to run actions directly from any message.
                    </p>
                </div>

                <!-- Registered App Shortcuts List -->
                <div x-show="appActions.length > 0" class="relay-scroll max-h-60 space-y-2 overflow-y-auto">
                    <template x-for="act in appActions" :key="'app-modal-' + act.id">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-semibold text-slate-900" x-text="act.label"></span>
                                        <span class="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-medium text-indigo-700" x-text="act.app_name"></span>
                                    </div>
                                    <p x-show="act.description" class="mt-1 text-[11px] text-slate-500" x-text="act.description"></p>
                                </div>
                                <button
                                    type="button"
                                    :disabled="executingAppActionId !== null"
                                    @click="act.requires_input && selectedAppActionId !== act.id ? (selectedAppActionId = act.id, appActionInput = '') : executeAppShortcut(appShortcutTargetMessage, act, selectedAppActionId === act.id ? appActionInput : '')"
                                    class="shrink-0 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-medium text-indigo-700 transition hover:bg-indigo-100 disabled:opacity-40"
                                    x-text="executingAppActionId === act.id ? 'Running...' : (act.requires_input && selectedAppActionId !== act.id ? 'Configure...' : 'Run')"
                                ></button>
                            </div>
                            <div x-show="act.requires_input && selectedAppActionId === act.id" class="mt-2.5 flex items-center gap-2">
                                <input
                                    type="text"
                                    x-model="appActionInput"
                                    :placeholder="act.input_placeholder || 'Add optional details...'"
                                    class="flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-900 placeholder-slate-400 focus:border-slate-400 focus:outline-none"
                                />
                            </div>
                        </div>
                    </template>
                </div>

                <div x-show="appActionResult" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800" x-text="appActionResult"></div>
                <p x-show="appActionError" class="text-xs text-red-600" x-text="appActionError"></p>

                <div class="flex justify-end">
                    <button type="button" @click="closeAppShortcutsModal()" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Message Confirmation Modal -->
    <div
        x-show="showDeleteMessageModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Delete message"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="closeDeleteMessageModal()" class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900">Delete message?</h3>
                <button type="button" @click="closeDeleteMessageModal()" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close delete modal">&times;</button>
            </div>
            <div class="space-y-4 p-5">
                <p class="text-xs leading-relaxed text-slate-600">
                    Are you sure you want to delete this message? This cannot be undone.
                </p>

                <div x-show="deletingTargetMessage" class="rounded-xl border border-slate-200 border-l-2 border-l-red-400/70 bg-slate-50 p-3">
                    <div class="flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-semibold text-slate-900" x-text="deletingTargetMessage?.sender?.name || 'User'"></span>
                        <span class="text-slate-400" x-text="formatLocalTime(deletingTargetMessage?.created_at)"></span>
                    </div>
                    <p class="mt-1.5 line-clamp-4 whitespace-pre-wrap break-words text-xs text-slate-600" x-text="deletingTargetMessage?.body || (deletingTargetMessage?.forward_metadata?.body || '')"></p>
                </div>

                <div
                    x-show="(deletingTargetMessage?.reply_count || 0) > 0 || deletingTargetMessage?.is_pinned || isMessageSaved(deletingTargetMessage)"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-[11px] text-amber-800 space-y-1"
                >
                    <p x-show="(deletingTargetMessage?.reply_count || 0) > 0" x-text="'Removes ' + deletingTargetMessage?.reply_count + ' thread ' + ((deletingTargetMessage?.reply_count || 0) === 1 ? 'reply' : 'replies') + '.'"></p>
                    <p x-show="deletingTargetMessage?.is_pinned">Removes this message from pinned items.</p>
                    <p x-show="isMessageSaved(deletingTargetMessage)">Clears bookmarks, reminders, and reply subscriptions linked to this message.</p>
                </div>

                <p x-show="deleteMessageError" class="text-xs text-red-600" x-text="deleteMessageError"></p>

                <div class="flex justify-end gap-2">
                    <button type="button" @click="closeDeleteMessageModal()" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                    <button
                        type="button"
                        :disabled="deletingMessageBusy"
                        @click="confirmDeleteMessage()"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-medium text-white transition hover:bg-red-500 disabled:cursor-not-allowed disabled:opacity-50"
                        x-text="deletingMessageBusy ? 'Deleting...' : 'Delete'"
                    ></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Channel Members & Role Management Modal -->
    <div
        x-show="showChannelMembersModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Channel members"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showChannelMembersModal = false" class="flex max-h-[85vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <h3 class="text-sm font-semibold text-slate-900" x-text="'#' + (channelMembersTarget?.name || 'channel') + ' members'"></h3>
                <button type="button" @click="showChannelMembersModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close channel members modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="relay-scroll flex-1 overflow-y-auto p-4 space-y-2">
                <div x-show="loadingChannelMembers" class="py-10 text-center text-xs text-slate-500">
                    Loading members...
                </div>
                <div x-show="!loadingChannelMembers && channelMembersError" class="rounded-xl border border-red-200 bg-red-50 p-4 text-center">
                    <p class="text-xs text-red-700" x-text="channelMembersError"></p>
                    <button type="button" @click="openChannelMembersModal(channelMembersTarget)" class="mt-2 rounded-lg border border-red-200 bg-white px-3 py-1 text-xs text-red-700 hover:bg-red-50">Retry</button>
                </div>
                <div x-show="!loadingChannelMembers && !channelMembersError && channelMembersList.length === 0" class="py-10 text-center text-xs text-slate-400">
                    No explicit members recorded yet.
                </div>
                <template x-for="m in channelMembersList" :key="'ch-mem-' + m.id">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="relative shrink-0">
                                <template x-if="m.avatar">
                                    <img :src="m.avatar" :alt="m.name" class="h-8 w-8 rounded-lg object-cover" />
                                </template>
                                <template x-if="!m.avatar">
                                    <span :style="`background-color: ${avatarColor(m.id)}`" class="flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold text-white" x-text="m.initials"></span>
                                </template>
                                <span :class="presenceDotClass(m.id, 'border-white')" class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"></span>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-slate-900">
                                    <span x-text="m.name"></span>
                                    <span x-show="m.id === currentUser.id" class="ml-1 text-[10px] font-normal text-slate-500">(you)</span>
                                </p>
                                <p class="truncate text-[11px] text-slate-500" x-text="m.email || ''"></p>
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <template x-if="channelMembersCanManage">
                                <select
                                    :value="m.role"
                                    :disabled="updatingMemberRoleId === m.id"
                                    @change="updateChannelMemberRole(m, $event.target.value)"
                                    class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs text-slate-900 focus:outline-none disabled:opacity-50"
                                >
                                    <option value="owner">Owner</option>
                                    <option value="admin">Admin</option>
                                    <option value="member">Member</option>
                                </select>
                            </template>
                            <template x-if="!channelMembersCanManage">
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-[11px] capitalize text-slate-600" x-text="m.role"></span>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Group DM Members Modal -->
    <div
        x-show="showGroupMembersModal"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Group members"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/25 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showGroupMembersModal = false" class="flex max-h-[85vh] w-full max-w-md flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3.5">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900" x-text="activeItem ? dmTitle(activeItem) : 'Group members'"></h3>
                    <p class="text-[11px] text-slate-500" x-text="(activeItem?.participant_count || 0) + ' members in this conversation'"></p>
                </div>
                <button type="button" @click="showGroupMembersModal = false" class="rounded-lg p-1 text-slate-500 transition hover:bg-slate-100 hover:text-slate-900" aria-label="Close group members modal">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="relay-scroll flex-1 overflow-y-auto p-4 space-y-2">
                <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="relative shrink-0">
                            <template x-if="currentUser.avatar">
                                <img :src="currentUser.avatar" :alt="currentUser.name" class="h-8 w-8 rounded-lg object-cover" />
                            </template>
                            <template x-if="!currentUser.avatar">
                                <span :style="`background-color: ${avatarColor(currentUser.id)}`" class="flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold text-white" x-text="currentUser.initials"></span>
                            </template>
                            <span :class="presenceDotClass(currentUser.id, 'border-white')" class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"></span>
                        </span>
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-slate-900"><span x-text="currentUser.name"></span> <span class="text-[10px] font-normal text-slate-500">(you)</span></p>
                            <p class="truncate text-[11px] capitalize text-slate-500" x-text="presenceLabel(currentUser.id)"></p>
                        </div>
                    </div>
                </div>
                <template x-for="p in (activeItem?.participants || [])" :key="'gm-p-' + p.id">
                    <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="relative shrink-0">
                                <template x-if="p.avatar">
                                    <img :src="p.avatar" :alt="p.name" class="h-8 w-8 rounded-lg object-cover" />
                                </template>
                                <template x-if="!p.avatar">
                                    <span :style="`background-color: ${avatarColor(p.id)}`" class="flex h-8 w-8 items-center justify-center rounded-lg text-xs font-semibold text-white" x-text="p.initials"></span>
                                </template>
                                <span :class="presenceDotClass(p.id, 'border-white')" class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"></span>
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-slate-900" x-text="p.name"></p>
                                <p class="truncate text-[11px] capitalize text-slate-500" x-text="presenceLabel(p.id)"></p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showGroupMembersModal = false; startDmWith(p)"
                            class="shrink-0 rounded-lg border border-slate-200 px-2.5 py-1 text-[11px] text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                            Message
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Slide-Over Conversation Details Drawer -->
    <div
        x-show="showDetailsDrawer && activeItem"
        x-cloak
        x-transition.opacity.duration.150ms
        role="dialog"
        aria-modal="true"
        aria-label="Conversation details"
        class="fixed inset-0 z-50 flex justify-end bg-slate-900/20 p-2.5 backdrop-blur-[2px]"
        @click.self="closeDetailsDrawer()"
    >
        <aside
            x-show="showDetailsDrawer && activeItem"
            x-transition:enter="transition ease-out duration-200 transform"
            x-transition:enter-start="translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in duration-150 transform"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="translate-x-full"
            class="flex h-full w-full max-w-md flex-col overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-2xl shadow-slate-900/15"
        >
            <!-- Drawer Header -->
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="flex items-center gap-3 min-w-0">
                    <template x-if="activeType === 'channel'">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-slate-100 text-lg font-semibold text-slate-600" x-text="activeItem?.visibility === 'private' ? '🔒' : '#'"></div>
                    </template>
                    <template x-if="activeType === 'dm' && activeItem?.is_group">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 text-sm font-bold text-indigo-700" x-text="activeItem?.participant_count || 0"></div>
                    </template>
                    <template x-if="activeType === 'dm' && !activeItem?.is_group">
                        <div class="relative shrink-0">
                            <template x-if="activeItem?.other_user?.avatar">
                                <img :src="activeItem.other_user.avatar" :alt="activeItem.other_user.name" class="h-10 w-10 rounded-full object-cover" />
                            </template>
                            <template x-if="!activeItem?.other_user?.avatar">
                                <div
                                    :style="`background-color: ${avatarColor(activeItem?.other_user?.id || 1)}`"
                                    class="flex h-10 w-10 items-center justify-center rounded-full text-sm font-bold text-white"
                                    x-text="activeItem?.other_user?.initials || '?'"
                                ></div>
                            </template>
                            <span
                                :class="presenceDotClass(activeItem?.other_user?.id, 'border-white')"
                                class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2"
                            ></span>
                        </div>
                    </template>
                    <div class="min-w-0">
                        <h2 class="truncate text-base font-bold text-slate-900" x-text="activeTitle()"></h2>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="detailsDrawerSubtitle()"></p>
                    </div>
                </div>
                <button
                    type="button"
                    x-ref="detailsDrawerCloseBtn"
                    @click="closeDetailsDrawer()"
                    class="rounded-xl p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400"
                    aria-label="Close conversation details"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Drawer Body -->
            <div class="relay-scroll flex-1 overflow-y-auto p-5 space-y-5">
                <!-- Quick Actions -->
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        :disabled="savingNotificationPref"
                        @click="toggleMuteConversation()"
                        :class="currentNotificationLevel() === 'muted'
                            ? 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100/70'
                            : 'border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'"
                        class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-medium transition disabled:opacity-50"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/>
                            <path x-show="currentNotificationLevel() === 'muted'" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/>
                        </svg>
                        <span x-text="currentNotificationLevel() === 'muted' ? 'Unmute' : 'Mute'"></span>
                    </button>

                    <button
                        x-show="activeType === 'channel' && currentUser.is_admin"
                        type="button"
                        @click="const ch = activeItem; closeDetailsDrawer(); openEditChannelModal(ch)"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700 transition hover:bg-slate-100"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span>Channel settings</span>
                    </button>

                    <button
                        x-show="activeType === 'channel'"
                        type="button"
                        @click="const ch = activeItem; closeDetailsDrawer(); openLeaveChannelModal(ch)"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700 transition hover:bg-red-100/70"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                        <span>Leave channel</span>
                    </button>
                </div>

                <!-- Topic / Description / Details -->
                <section class="rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-2.5">
                    <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">About</h3>

                    <template x-if="activeType === 'channel'">
                        <div class="space-y-2 text-xs">
                            <div>
                                <p class="text-[11px] text-slate-400">Topic / Description</p>
                                <p
                                    x-show="activeItem?.description"
                                    class="mt-0.5 whitespace-pre-wrap break-words text-sm text-slate-700"
                                    x-text="activeItem?.description"
                                ></p>
                                <p x-show="!activeItem?.description" class="mt-0.5 italic text-slate-400">No topic or description set.</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <span class="rounded-lg bg-white px-2 py-0.5 text-[11px] capitalize text-slate-600 ring-1 ring-slate-200/80" x-text="(activeItem?.visibility || 'public') + ' channel'"></span>
                                <span class="rounded-lg bg-white px-2 py-0.5 text-[11px] text-slate-600 ring-1 ring-slate-200/80" x-text="activeItem?.post_policy === 'admins_only' ? 'Admins only' : (activeItem?.post_policy === 'selected' ? 'Selected members' : 'All members can post')"></span>
                            </div>
                        </div>
                    </template>

                    <template x-if="activeType === 'dm' && activeItem?.is_group">
                        <div class="space-y-1.5 text-xs">
                            <p class="text-[11px] text-slate-400">Topic / Group name</p>
                            <p class="text-sm font-medium text-slate-900" x-text="dmTitle(activeItem)"></p>
                            <p class="text-[11px] text-slate-500" x-text="(activeItem?.participant_count || 0) + ' participants in this group conversation.'"></p>
                        </div>
                    </template>

                    <template x-if="activeType === 'dm' && !activeItem?.is_group">
                        <div class="space-y-2 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Availability</span>
                                <span class="capitalize font-medium text-slate-800" x-text="presenceLabel(activeItem?.other_user?.id)"></span>
                            </div>
                            <div x-show="userStatusEmoji(activeItem?.other_user?.id) || userStatusText(activeItem?.other_user?.id)" class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Status</span>
                                <span class="truncate text-slate-700" x-text="((userStatusEmoji(activeItem?.other_user?.id) || '') + ' ' + (userStatusText(activeItem?.other_user?.id) || '')).trim()"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Email</span>
                                <span class="truncate text-slate-700" x-text="activeItem?.other_user?.email || 'Not provided'"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-400">Role</span>
                                <span class="text-slate-700" x-text="activeItem?.other_user?.is_admin ? 'Workspace Admin' : 'Member'"></span>
                            </div>
                        </div>
                    </template>
                </section>

                <!-- Notification Preferences -->
                <section class="rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Notifications</h3>
                        <span x-show="savingNotificationPref" class="text-[10px] text-slate-400">Saving...</span>
                    </div>

                    <div role="radiogroup" aria-label="Conversation notification preferences" class="space-y-1.5">
                        <template x-for="opt in notificationPreferenceOptions" :key="'notif-' + opt.value">
                            <button
                                type="button"
                                role="radio"
                                :aria-checked="currentNotificationLevel() === opt.value"
                                :disabled="savingNotificationPref"
                                @click="setNotificationPreference(opt.value)"
                                :class="currentNotificationLevel() === opt.value
                                    ? 'border-indigo-300 bg-indigo-50/70 text-slate-900'
                                    : 'border-slate-200/80 bg-white text-slate-700 hover:bg-slate-50'"
                                class="flex w-full items-start justify-between gap-3 rounded-xl border px-3 py-2.5 text-left transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 disabled:opacity-60"
                            >
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold" x-text="opt.label"></p>
                                    <p class="mt-0.5 text-[11px] text-slate-500" x-text="opt.description"></p>
                                </div>
                                <span
                                    :class="currentNotificationLevel() === opt.value ? 'border-indigo-600 bg-indigo-600' : 'border-slate-300 bg-transparent'"
                                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border-2"
                                >
                                    <span x-show="currentNotificationLevel() === opt.value" class="h-1.5 w-1.5 rounded-full bg-white"></span>
                                </span>
                            </button>
                        </template>
                    </div>
                </section>

                <!-- Member List -->
                <section class="rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Members</h3>
                        <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold tabular-nums text-slate-600 ring-1 ring-slate-200/80" x-text="drawerMembersCount()"></span>
                    </div>

                    <div x-show="loadingDrawerMembers" class="py-6 text-center text-xs text-slate-400">
                        Loading members...
                    </div>

                    <div x-show="!loadingDrawerMembers && drawerMembersError" class="rounded-xl border border-red-200 bg-red-50 p-3 text-center">
                        <p class="text-xs text-red-700" x-text="drawerMembersError"></p>
                        <button type="button" @click="loadDrawerMembers()" class="mt-2 rounded-lg border border-red-200 bg-white px-3 py-1 text-xs text-red-700 hover:bg-red-50">Retry</button>
                    </div>

                    <div x-show="!loadingDrawerMembers && !drawerMembersError && drawerMembersList().length === 0" class="py-6 text-center text-xs text-slate-400">
                        No members recorded yet.
                    </div>

                    <div x-show="!loadingDrawerMembers && !drawerMembersError && drawerMembersList().length > 0" class="space-y-2">
                        <template x-for="m in drawerMembersList()" :key="'drw-m-' + m.id">
                            <div class="flex items-center justify-between gap-2.5 rounded-xl border border-slate-200/80 bg-white px-3 py-2">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="relative shrink-0">
                                        <template x-if="m.avatar">
                                            <img :src="m.avatar" :alt="m.name" class="h-8 w-8 rounded-full object-cover" />
                                        </template>
                                        <template x-if="!m.avatar">
                                            <span :style="`background-color: ${avatarColor(m.id)}`" class="flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold text-white" x-text="m.initials || '?'"></span>
                                        </template>
                                        <span :class="presenceDotClass(m.id, 'border-white')" class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2"></span>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs font-semibold text-slate-900">
                                            <span x-text="m.name"></span>
                                            <span x-show="m.id === currentUser.id" class="ml-1 text-[10px] font-normal text-slate-400">(you)</span>
                                        </p>
                                        <p class="truncate text-[11px] text-slate-500">
                                            <span class="capitalize" x-text="presenceLabel(m.id)"></span>
                                            <span x-show="userStatusEmoji(m.id) || userStatusText(m.id)" x-text="' · ' + ((userStatusEmoji(m.id) || '') + ' ' + (userStatusText(m.id) || '')).trim()"></span>
                                        </p>
                                    </div>
                                </div>

                                <div class="flex shrink-0 items-center gap-1.5">
                                    <template x-if="activeType === 'channel' && drawerMembersCanManage">
                                        <select
                                            :value="m.role"
                                            :disabled="updatingMemberRoleId === m.id"
                                            @change="updateChannelMemberRole(m, $event.target.value)"
                                            class="rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] text-slate-800 focus:outline-none disabled:opacity-50"
                                            :aria-label="'Role for ' + m.name"
                                        >
                                            <option value="owner">Owner</option>
                                            <option value="admin">Admin</option>
                                            <option value="member">Member</option>
                                        </select>
                                    </template>
                                    <template x-if="!(activeType === 'channel' && drawerMembersCanManage)">
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] capitalize text-slate-600" x-text="m.role || 'member'"></span>
                                    </template>
                                    <button
                                        x-show="activeType === 'dm' && activeItem?.is_group && m.id !== currentUser.id"
                                        type="button"
                                        @click="closeDetailsDrawer(); startDmWith(m)"
                                        class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                    >
                                        DM
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>
            </div>
        </aside>
    </div>
</div>

<script>
function relayApp() {
    const initial = @json($bootstrap);
    const roles = @json($roles);
    const departments = @json($departments);
    const baseUrl = @json(rtrim(route('relay.index'), '/'));
    const broadcastConfig = @json($broadcasting);
    const presenceConfig = @json($presenceConfig ?? ['heartbeat_interval_seconds' => 25]);
    const logoutUrl = @json($logoutUrl ?? route('relay.logout', [], false));
    const reverbKey = @json(config('broadcasting.connections.reverb.key'));
    const reverbHost = @json(config('broadcasting.connections.reverb.options.host'));
    const reverbPort = @json(config('broadcasting.connections.reverb.options.port'));
    const reverbScheme = @json(config('broadcasting.connections.reverb.options.scheme'));

    const avatarPalette = [
        '#4f46e5', '#0284c7', '#059669', '#d97706',
        '#dc2626', '#7c3aed', '#db2777', '#0d9488',
    ];

    return {
        currentUser: initial.current_user,
        presences: initial.presences || {},
        workspace: initial.workspace || { id: 'default', name: 'Relay', initials: 'R', member_count: 1, online_count: 1, is_multi_tenant: false },
        workspaces: initial.workspaces || [],
        channels: initial.channels || [],
        browsableChannels: initial.browsable_channels || initial.channels || [],
        conversations: initial.conversations || [],
        roles: roles || [],
        departments: (initial.departments && initial.departments.length > 0 ? initial.departments : departments) || [],
        allUsers: [],
        sidebarOpen: false,
        sidebarFilter: '',
        dmFilter: '',
        dmUnreadsOnly: false,
        searchFocused: false,
        globalSearchQuery: '',
        searchScope: 'all',
        searchFilters: {
            fromUserId: '',
            inTarget: '',
            afterDate: '',
            beforeDate: '',
        },
        searchResults: [],
        searchTotal: 0,
        searchPage: 1,
        searchHasMore: false,
        loadingSearch: false,
        searchError: '',
        searchDebounceTimer: null,
        searchRequestSeq: 0,
        searchActiveIndex: -1,
        railTab: 'home',
        channelsExpanded: true,
        dmsExpanded: true,

        showWorkspaceMenu: false,
        showQuickCreateMenu: false,
        showProfileMenu: false,
        showNotificationPauseOptions: false,

        showSettingsModal: false,
        settingsTab: 'general',
        savingSettings: false,
        settingsError: '',
        defaultTheme: {
            sidebar_bg: (initial.default_theme?.sidebar_bg || '#111827'),
            sidebar_text: (initial.default_theme?.sidebar_text || '#f9fafb'),
            primary_color: (initial.default_theme?.primary_color || '#4f46e5'),
            accent_color: (initial.default_theme?.accent_color || '#6366f1'),
        },
        themePresets: [
            { id: 'default', name: 'Workspace Default', sidebar_bg: (initial.default_theme?.sidebar_bg || '#111827'), sidebar_text: (initial.default_theme?.sidebar_text || '#f9fafb'), primary_color: (initial.default_theme?.primary_color || '#4f46e5'), accent_color: (initial.default_theme?.accent_color || '#6366f1') },
            { id: 'studio', name: 'Studio Light', sidebar_bg: '#eef1f7', sidebar_text: '#334155', primary_color: '#18181b', accent_color: '#4f46e5' },
            { id: 'blossom', name: 'Soft Lavender', sidebar_bg: '#f1effa', sidebar_text: '#312e81', primary_color: '#4f46e5', accent_color: '#7c3aed' },
            { id: 'aubergine', name: 'Aubergine', sidebar_bg: '#3f0e40', sidebar_text: '#f8f0f9', primary_color: '#611f69', accent_color: '#cd2553' },
            { id: 'midnight', name: 'Midnight Indigo', sidebar_bg: '#0f172a', sidebar_text: '#f1f5f9', primary_color: '#4f46e5', accent_color: '#38bdf8' },
            { id: 'oceanic', name: 'Oceanic Slate', sidebar_bg: '#0c2233', sidebar_text: '#eef6fb', primary_color: '#0284c7', accent_color: '#14b8a6' },
            { id: 'emerald', name: 'Emerald Forest', sidebar_bg: '#062c22', sidebar_text: '#ecfdf5', primary_color: '#059669', accent_color: '#10b981' },
            { id: 'charcoal', name: 'Warm Charcoal', sidebar_bg: '#1c1917', sidebar_text: '#fafaf9', primary_color: '#d97706', accent_color: '#f59e0b' },
        ],
        themeForm: {
            preset: initial.user_preferences?.theme?.preset || 'default',
            sidebar_bg: initial.user_preferences?.theme?.sidebar_bg || initial.default_theme?.sidebar_bg || '#111827',
            sidebar_text: initial.user_preferences?.theme?.sidebar_text || initial.default_theme?.sidebar_text || '#f9fafb',
            primary_color: initial.user_preferences?.theme?.primary_color || initial.default_theme?.primary_color || '#4f46e5',
            accent_color: initial.user_preferences?.theme?.accent_color || initial.default_theme?.accent_color || '#6366f1',
        },
        generalSettings: {
            time_format: initial.user_preferences?.general?.time_format === '24h' ? '24h' : '12h',
            compact_mode: Boolean(initial.user_preferences?.general?.compact_mode),
            enter_to_send: initial.user_preferences?.general?.enter_to_send !== false,
            show_formatting_bar: initial.user_preferences?.general?.show_formatting_bar !== false,
        },
        showProfileModal: false,
        savingProfile: false,
        profileForm: {
            displayName: '',
            avatarFile: null,
            avatarPreview: null,
            removeAvatar: false,
        },

        showStatusModal: false,
        statusForm: {
            emoji: '',
            text: '',
            expiresIn: 'never',
        },
        statusPresets: [
            { emoji: '📅', text: 'In a meeting' },
            { emoji: '🚗', text: 'Commuting' },
            { emoji: '🤒', text: 'Out sick' },
            { emoji: '🌴', text: 'Vacationing' },
            { emoji: '🎯', text: 'Focusing' },
        ],

        showInviteModal: false,
        sendingInvite: false,
        pendingInvites: [],
        inviteForm: {
            email: '',
            role: 'member',
            note: '',
        },

        selectedGroupUsers: [],
        groupChatName: '',
        newMessageCategory: 'all',
        startingConversation: false,

        showBrowseChannelsModal: false,
        browseChannelQuery: '',
        browseChannelFilter: 'all',
        loadingBrowseChannels: false,
        browseChannelsError: '',
        channelActionLoadingId: null,

        showLeaveChannelModal: false,
        leaveModalChannel: null,
        leavingChannel: false,

        showChannelMembersModal: false,
        channelMembersTarget: null,
        channelMembersList: [],
        channelMembersCanManage: false,
        loadingChannelMembers: false,
        channelMembersError: '',
        updatingMemberRoleId: null,

        showGroupMembersModal: false,

        showDetailsDrawer: false,
        drawerMembers: [],
        drawerMembersCanManage: false,
        loadingDrawerMembers: false,
        drawerMembersError: '',
        savingNotificationPref: false,
        notificationPreferenceOptions: [
            { value: 'all', label: 'All messages', description: 'Notify for every new message' },
            { value: 'mentions', label: 'Mentions only', description: 'Only notify when you are @mentioned' },
            { value: 'muted', label: 'Muted', description: 'Mute notifications and dim unread badges' },
        ],

        pinnedItems: [],
        pinsLoadedKey: null,
        pinsRequestSeq: 0,
        loadingPins: false,
        pinsError: '',

        hasMoreOlder: false,
        hasMoreNewer: false,
        loadingOlderMessages: false,
        loadingNewerMessages: false,
        highlightedMessageId: null,
        highlightTimer: null,
        jumpingToMessageId: null,

        messagesRequestSeq: 0,
        searchingUsers: false,
        userSearchSeq: 0,

        toastMessage: '',
        toastType: 'info',
        toastTimer: null,
        copyTimer: null,
        liveSyncInterval: null,
        heartbeatInterval: null,
        _boundMarkInteraction: null,
        _boundVisibilityChange: null,
        _boundPageHide: null,

        activeType: null,
        activeId: null,
        activeItem: null,
        activeTab: 'messages',
        messages: [],
        loadingMessages: false,
        draft: '',
        sending: false,

        composingNew: false,
        viewingDrafts: false,
        viewingSaved: false,
        draftsTab: 'drafts',
        drafts: initial.drafts || [],
        scheduled: initial.scheduled || [],
        sentMessages: [],
        savedItems: [],
        savedMessageIds: Array.isArray(initial.saved_message_ids) ? initial.saved_message_ids : [],
        loadingSaved: false,
        reminders: Array.isArray(initial.reminders) ? initial.reminders : [],
        dueReminders: Array.isArray(initial.due_reminders) ? initial.due_reminders : [],
        deliveredReminderIds: new Set(),
        activeReminderMenuId: null,
        showReminderModal: false,
        remindingMessage: null,
        customReminderAt: '',
        customReminderError: '',
        savingReminder: false,
        hoveredMessageId: null,
        focusedMessageId: null,
        unreadFromMessageId: null,
        activeDraftId: null,
        showDraftPopover: false,
        showScheduleMenu: false,
        showCustomScheduleModal: false,
        customScheduleAt: '',
        customScheduleError: '',
        reschedulingItem: null,
        scheduledBannerExpanded: true,
        activeRescheduleMenuId: null,
        editingScheduledId: null,
        editingScheduledBody: '',
        editingScheduledError: '',
        savingScheduledIds: {},
        sendingDraftIds: {},
        deletingDraftIds: {},
        scheduledSyncEpoch: 0,
        draftsViewRequestSeq: 0,
        userSearch: '',
        userResults: [],

        editingMessageId: null,
        editingBody: '',
        copiedId: null,
        activeReactionPickerId: null,
        showFullReactionPicker: false,
        activeMoreMenuId: null,
        activeAppsMenuId: null,
        pendingReactionKeys: {},
        quickReactionEmojis: ['👍', '❤️', '😂', '🎉', '🔥', '👀', '✅', '🙏'],
        appActions: Array.isArray(initial.app_actions) ? initial.app_actions : [],
        canCreateCodeChannel: initial.can_create_code_channel !== false,
        showCodeChannelModal: false,
        codeChannelSourceMessage: null,
        codeChannelForm: { name: '', visibility: 'public', language: '', note: '' },
        creatingCodeChannel: false,
        codeChannelError: '',
        showAppShortcutsModal: false,
        appShortcutTargetMessage: null,
        selectedAppActionId: null,
        appActionInput: '',
        executingAppActionId: null,
        appActionResult: '',
        appActionError: '',
        showDeleteMessageModal: false,
        deletingTargetMessage: null,
        deletingMessageBusy: false,
        deleteMessageError: '',
        replyingToMessage: null,
        activeThreadParent: null,
        threadReplies: [],
        loadingThread: false,
        loadingOlderThreadReplies: false,
        threadHasMoreOlder: false,
        threadCanPost: true,
        threadError: '',
        threadDraft: '',
        sendingThreadReply: false,
        threadRequestSeq: 0,
        showForwardModal: false,
        forwardingMessage: null,
        selectedForwardTarget: null,
        forwardNote: '',
        forwardTargetQuery: '',
        forwardError: '',
        forwardingBusy: false,

        showFormattingBar: true,
        showEmojiPicker: false,
        showMentionPicker: false,
        mentionQuery: '',
        mentionTriggerIndex: null,
        mentionActiveIndex: 0,
        composerMentions: [],
        draftAutoSaveTimer: null,
        draftDirty: false,
        draftSaveStatus: '',
        draftSyncSeq: 0,
        quickEmojis: ['👍', '❤️', '😂', '🎉', '🔥', '👀', '✅', '🙏', '🚀', '💯', '👏', '😊'],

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
        presenceJoined: false,
        lastInteractionAt: Date.now(),

        init() {
            this.applyThemeVariables(this.themeForm);
            this.showFormattingBar = this.generalSettings.show_formatting_bar !== false;
            this.initEcho();
            this.syncDueReminderToasts();

            if (!this.resolveInitialDeepLink()) {
                if (this.channels.length > 0) {
                    this.selectChannel(this.channels[0]);
                } else if (this.conversations.length > 0) {
                    this.selectDm(this.conversations[0]);
                }
            }

            this.subscribeAll();
            this.startLiveSync();
            this.startPresenceHeartbeat();
        },

        destroy() {
            this.flushActiveDraftOnUnload();
            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
                this.draftAutoSaveTimer = null;
            }
            if (this.liveSyncInterval) {
                clearInterval(this.liveSyncInterval);
                this.liveSyncInterval = null;
            }
            if (this.heartbeatInterval) {
                clearInterval(this.heartbeatInterval);
                this.heartbeatInterval = null;
            }
            if (this.toastTimer) {
                clearTimeout(this.toastTimer);
                this.toastTimer = null;
            }
            if (this.copyTimer) {
                clearTimeout(this.copyTimer);
                this.copyTimer = null;
            }
            if (this.highlightTimer) {
                clearTimeout(this.highlightTimer);
                this.highlightTimer = null;
            }
            if (this.searchDebounceTimer) {
                clearTimeout(this.searchDebounceTimer);
                this.searchDebounceTimer = null;
            }
            if (this.profileForm.avatarPreview && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this.profileForm.avatarPreview);
                this.profileForm.avatarPreview = null;
            }
            if (typeof window !== 'undefined' && typeof window.removeEventListener === 'function') {
                if (this._boundMarkInteraction) {
                    ['mousemove', 'keydown', 'mousedown', 'touchstart'].forEach((evt) => {
                        window.removeEventListener(evt, this._boundMarkInteraction);
                    });
                    this._boundMarkInteraction = null;
                }
                if (this._boundPageHide) {
                    window.removeEventListener('pagehide', this._boundPageHide);
                    this._boundPageHide = null;
                }
            }
            if (typeof document !== 'undefined' && typeof document.removeEventListener === 'function' && this._boundVisibilityChange) {
                document.removeEventListener('visibilitychange', this._boundVisibilityChange);
                this._boundVisibilityChange = null;
            }
            if (this.echo && typeof this.echo.disconnect === 'function') {
                this.echo.disconnect();
            }
            this.subscribedChannels.clear();
        },

        showToast(message, type = 'info') {
            this.toastMessage = message;
            this.toastType = type;
            if (this.toastTimer) clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => {
                this.toastMessage = '';
                this.toastTimer = null;
            }, 3500);
        },

        closeAllMenus() {
            this.showWorkspaceMenu = false;
            this.showQuickCreateMenu = false;
            this.showProfileMenu = false;
            this.showNotificationPauseOptions = false;
            this.showEmojiPicker = false;
            this.closeMentionPicker();
            this.showDraftPopover = false;
            this.showScheduleMenu = false;
            this.activeRescheduleMenuId = null;
            this.activeReactionPickerId = null;
            this.showFullReactionPicker = false;
            this.activeMoreMenuId = null;
            this.activeAppsMenuId = null;
            this.activeReminderMenuId = null;
            this.showReminderModal = false;
            this.remindingMessage = null;
            this.customReminderError = '';
            this.showCodeChannelModal = false;
            this.codeChannelSourceMessage = null;
            this.codeChannelError = '';
            this.showAppShortcutsModal = false;
            this.appShortcutTargetMessage = null;
            this.selectedAppActionId = null;
            this.appActionInput = '';
            this.appActionResult = '';
            this.appActionError = '';
            this.showDeleteMessageModal = false;
            this.deletingTargetMessage = null;
            this.deleteMessageError = '';
            this.showForwardModal = false;
            this.forwardingMessage = null;
            this.selectedForwardTarget = null;
            this.forwardNote = '';
            this.forwardTargetQuery = '';
            this.forwardError = '';
            this.closeThread();
            this.closeGlobalSearch();
            this.showSettingsModal = false;
            this.showProfileModal = false;
            this.showStatusModal = false;
            this.showInviteModal = false;
            this.showChannelModal = false;
            this.showCustomScheduleModal = false;
            this.reschedulingItem = null;
            this.customScheduleError = '';
            this.showBrowseChannelsModal = false;
            this.showLeaveChannelModal = false;
            this.showChannelMembersModal = false;
            this.showGroupMembersModal = false;
            this.showDetailsDrawer = false;
        },

        toggleWorkspaceMenu() {
            const next = !this.showWorkspaceMenu;
            this.showQuickCreateMenu = false;
            this.showProfileMenu = false;
            this.showWorkspaceMenu = next;
        },

        toggleQuickCreateMenu() {
            const next = !this.showQuickCreateMenu;
            this.showWorkspaceMenu = false;
            this.showProfileMenu = false;
            this.showQuickCreateMenu = next;
        },

        toggleProfileMenu() {
            const next = !this.showProfileMenu;
            this.showWorkspaceMenu = false;
            this.showQuickCreateMenu = false;
            this.showNotificationPauseOptions = false;
            this.showProfileMenu = next;
        },

        userPresenceRecord(userId) {
            if (!userId) return null;
            if (this.presences && this.presences[userId]) {
                return this.presences[userId];
            }
            if (this.currentUser && this.currentUser.id === userId) {
                return this.currentUser;
            }
            return null;
        },

        userPresence(userId) {
            const rec = this.userPresenceRecord(userId);
            return rec?.presence || 'offline';
        },

        userStatusEmoji(userId) {
            const rec = this.userPresenceRecord(userId);
            if (!rec || !rec.status_emoji) return '';
            if (rec.status_expires_at && new Date(rec.status_expires_at) <= new Date()) return '';
            return rec.status_emoji;
        },

        userStatusText(userId) {
            const rec = this.userPresenceRecord(userId);
            if (!rec || !rec.status_text) return '';
            if (rec.status_expires_at && new Date(rec.status_expires_at) <= new Date()) return '';
            return rec.status_text;
        },

        isNotificationsPaused(userId) {
            const rec = this.userPresenceRecord(userId);
            if (!rec || !rec.notifications_paused) return false;
            if (rec.notifications_paused_until && new Date(rec.notifications_paused_until) <= new Date()) return false;
            return true;
        },

        presenceLabel(userId) {
            const state = this.userPresence(userId);
            if (state === 'dnd') return 'do not disturb';
            return state;
        },

        presenceDotClass(userId, borderClass = 'border-[#15171b]') {
            const state = this.userPresence(userId);
            if (state === 'active') {
                return `${borderClass} bg-emerald-400`;
            }
            if (state === 'away') {
                return `${borderClass} bg-[#15171b] ring-2 ring-inset ring-zinc-400`;
            }
            if (state === 'dnd') {
                return `${borderClass} bg-rose-500`;
            }
            return `${borderClass} bg-[#15171b] ring-2 ring-inset ring-zinc-600`;
        },

        dmTitle(dm) {
            if (!dm) return 'Direct Message';
            return dm.display_name || dm.other_user?.name || 'Direct Message';
        },

        groupAvatarMembers(dm) {
            if (!dm || !Array.isArray(dm.participants)) return [];
            return dm.participants.slice(0, 2);
        },

        avatarColor(id) {
            const num = Math.abs(parseInt(id, 10) || 0);
            return avatarPalette[num % avatarPalette.length];
        },

        filteredChannels() {
            const q = this.sidebarFilter.trim().toLowerCase();
            if (!q) return this.channels;
            return this.channels.filter((c) => c.name.toLowerCase().includes(q));
        },

        filteredConversations() {
            const q = this.sidebarFilter.trim().toLowerCase();
            if (!q) return this.conversations;
            return this.conversations.filter((d) => this.dmTitle(d).toLowerCase().includes(q));
        },

        dmsInboxList() {
            const q = this.dmFilter.trim().toLowerCase();
            return this.conversations.filter((d) => {
                if (this.dmUnreadsOnly && !(d.unread_count > 0)) return false;
                if (!q) return true;
                return this.dmTitle(d).toLowerCase().includes(q);
            });
        },

        newMessageChannels() {
            const q = this.userSearch.trim().replace(/^#/, '').toLowerCase();
            const source = this.browsableChannels.length > 0 ? this.browsableChannels : this.channels;
            if (!q) return source.slice(0, 6);
            return source.filter((c) => c.name.toLowerCase().includes(q) || (c.description || '').toLowerCase().includes(q));
        },

        newMessageDepartments() {
            const q = this.userSearch.trim().toLowerCase();
            if (!q) return this.departments;
            return this.departments.filter((d) => (d.name || '').toLowerCase().includes(q));
        },

        newMessageEmptyState() {
            if (this.selectedGroupUsers.length > 0) {
                return this.userResults.length === 0;
            }
            const showCh = (this.newMessageCategory === 'all' || this.newMessageCategory === 'channels') && this.newMessageChannels().length > 0;
            const showDept = (this.newMessageCategory === 'all' || this.newMessageCategory === 'departments') && this.newMessageDepartments().length > 0;
            const showUsers = (this.newMessageCategory === 'all' || this.newMessageCategory === 'people') && this.userResults.length > 0;
            return !showCh && !showDept && !showUsers;
        },

        formatLocalTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '';
            const use24 = this.generalSettings?.time_format === '24h';
            return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', hour12: !use24 });
        },

        localCalendarDayDiff(targetDate, baseDate = new Date()) {
            const targetUtcDay = Date.UTC(targetDate.getFullYear(), targetDate.getMonth(), targetDate.getDate());
            const baseUtcDay = Date.UTC(baseDate.getFullYear(), baseDate.getMonth(), baseDate.getDate());
            return Math.round((baseUtcDay - targetUtcDay) / 86400000);
        },

        formatLocalDateLabel(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '';
            const diffDays = this.localCalendarDayDiff(d, new Date());
            if (diffDays === 0) return 'Today';
            if (diffDays === 1) return 'Yesterday';
            return d.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
        },

        formatLocalDateTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '';
            return d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ', ' + this.formatLocalTime(iso);
        },

        formatScheduledDateTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '';
            const now = new Date();
            const diffDays = this.localCalendarDayDiff(d, now);
            const time = this.formatLocalTime(iso);
            if (diffDays === 0) return `Today at ${time}`;
            if (diffDays === -1) return `Tomorrow at ${time}`;
            const dateOpts = d.getFullYear() === now.getFullYear()
                ? { month: 'short', day: 'numeric' }
                : { month: 'short', day: 'numeric', year: 'numeric' };
            return `${d.toLocaleDateString([], dateOpts)} at ${time}`;
        },

        localIanaTimezone() {
            try {
                const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
                return tz && tz !== 'local time' ? tz : null;
            } catch (_) {
                return null;
            }
        },

        localTimezoneName() {
            return this.localIanaTimezone() || 'local time';
        },

        formatDateAsLocalInput(d) {
            const pad = (n) => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        },

        minScheduleLocalDateTime() {
            return this.formatDateAsLocalInput(new Date());
        },

        formatIsoForDateTimeLocal(iso) {
            if (!iso) return this.formatDateAsLocalInput(new Date(Date.now() + 60 * 60 * 1000));
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) {
                return this.formatDateAsLocalInput(new Date(Date.now() + 60 * 60 * 1000));
            }
            return this.formatDateAsLocalInput(d);
        },

        parseLocalDateTimeToIso(localValue) {
            const match = String(localValue || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/);
            if (!match) {
                return { error: 'Please select a valid date and time.' };
            }
            const year = Number(match[1]);
            const month = Number(match[2]);
            const day = Number(match[3]);
            const hour = Number(match[4]);
            const minute = Number(match[5]);

            const dt = new Date(year, month - 1, day, hour, minute, 0, 0);
            if (
                Number.isNaN(dt.getTime()) ||
                dt.getFullYear() !== year ||
                dt.getMonth() !== month - 1 ||
                dt.getDate() !== day
            ) {
                return { error: 'Selected calendar date is invalid.' };
            }
            if (dt.getHours() !== hour || dt.getMinutes() !== minute) {
                return { error: 'Selected time falls in a daylight saving transition. Please pick another time.' };
            }
            if (dt.getTime() <= Date.now()) {
                return { error: 'Scheduled time must be in the future.' };
            }
            return { iso: dt.toISOString(), date: dt };
        },

        formatLocalShortDateOrTime(iso) {
            if (!iso) return '';
            const label = this.formatLocalDateLabel(iso);
            if (label === 'Today') return this.formatLocalTime(iso);
            if (label === 'Yesterday') return 'Yesterday';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return '';
            return d.toLocaleDateString([], { month: 'short', day: 'numeric' });
        },

        shouldShowDateDivider(index) {
            if (index === 0) return true;
            return this.formatLocalDateLabel(this.messages[index].created_at) !== this.formatLocalDateLabel(this.messages[index - 1].created_at);
        },

        isGroupedWithPrevious(index) {
            if (index === 0) return false;
            const prev = this.messages[index - 1];
            const curr = this.messages[index];
            if (this.formatLocalDateLabel(prev.created_at) !== this.formatLocalDateLabel(curr.created_at)) return false;
            if (prev.sender_id !== curr.sender_id) return false;
            const diffMs = new Date(curr.created_at) - new Date(prev.created_at);
            return diffMs >= 0 && diffMs < 5 * 60 * 1000;
        },

        composerPlaceholder() {
            if (!this.activeItem) return 'Write a message...';
            if (this.activeType === 'channel') {
                return `Message #${this.activeItem.name}`;
            }
            return `Message ${this.dmTitle(this.activeItem)}`;
        },

        hasDraftFor(type, id) {
            return this.drafts.some((d) => (type === 'channel' ? d.channel_id === id : d.conversation_id === id));
        },

        currentThreadDrafts() {
            if (!this.activeItem) return [];
            return this.drafts.filter((d) => (
                this.activeType === 'channel'
                    ? d.channel_id === this.activeId
                    : d.conversation_id === this.activeId
            ));
        },

        draftTargetLabel(item) {
            if (item.channel_id) {
                const ch = this.channels.find((c) => c.id === item.channel_id);
                return ch ? `# ${ch.name}` : 'Channel';
            }
            if (item.conversation_id) {
                const dm = this.conversations.find((c) => c.id === item.conversation_id);
                return dm ? this.dmTitle(dm) : 'Direct Message';
            }
            return 'Message';
        },

        async openDraftsView(tab = null) {
            await this.flushActiveDraft();
            if (tab) {
                this.draftsTab = tab;
            }
            this.viewingSaved = false;
            this.viewingDrafts = true;
            this.composingNew = false;
            this.showDetailsDrawer = false;
            this.sidebarOpen = false;
            this.cancelEditScheduledItem();
            this.activeRescheduleMenuId = null;

            const seq = ++this.draftsViewRequestSeq;
            const epochBefore = this.scheduledSyncEpoch;
            try {
                const data = await this.fetchJson(`${baseUrl}/drafts`);
                if (seq !== this.draftsViewRequestSeq) return;
                this.drafts = (data.drafts || []).filter((d) => !this.sendingDraftIds[d.id] && !this.deletingDraftIds[d.id]);
                if (epochBefore === this.scheduledSyncEpoch) {
                    this.reconcileServerScheduled(data.scheduled || []);
                }
                this.sentMessages = data.sent || [];
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        findThreadDraft(type, id) {
            if (!type || !id) return null;
            return this.drafts.find((d) => (type === 'channel' ? d.channel_id === id : d.conversation_id === id)) || null;
        },

        hydrateThreadDraft(type, id) {
            const existing = this.findThreadDraft(type, id);
            if (existing) {
                this.draft = existing.body || '';
                this.activeDraftId = existing.id;
                this.composerMentions = Array.isArray(existing.mentions) ? [...existing.mentions] : [];
                this.draftDirty = false;
                this.draftSaveStatus = 'saved';
            } else {
                this.draft = '';
                this.activeDraftId = null;
                this.composerMentions = [];
                this.draftDirty = false;
                this.draftSaveStatus = '';
            }
            this.$nextTick(() => {
                if (this.$refs?.composerInput) {
                    this.autoResize(this.$refs.composerInput);
                }
            });
        },

        scheduleDraftAutoSave() {
            if (!this.activeItem || !this.activeType || !this.activeId) return;
            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
            }
            this.draftAutoSaveTimer = setTimeout(() => {
                this.draftAutoSaveTimer = null;
                this.flushActiveDraft();
            }, 600);
        },

        async flushActiveDraft() {
            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
                this.draftAutoSaveTimer = null;
            }
            if (!this.activeItem || !this.activeType || !this.activeId) return;

            const type = this.activeType;
            const id = this.activeId;
            const body = this.draft.trim();
            const draftId = this.activeDraftId;
            const mentions = this.activeComposerMentions();

            if (!body) {
                if (draftId) {
                    this.draftDirty = false;
                    this.draftSaveStatus = '';
                    this.activeDraftId = null;
                    this.drafts = this.drafts.filter((d) => d.id !== draftId);
                    try {
                        await this.fetchJson(`${baseUrl}/drafts/${draftId}`, { method: 'DELETE' }, true);
                    } catch (_) {
                        // Ignore silent cleanup failure
                    }
                }
                return;
            }

            if (!this.draftDirty && draftId) return;

            const seq = ++this.draftSyncSeq;
            this.draftDirty = false;
            this.draftSaveStatus = 'saving';

            const payload = {
                body,
                mentions,
                status: 'draft',
                auto_save: true,
                channel_id: type === 'channel' ? id : null,
                conversation_id: type === 'dm' ? id : null,
            };

            try {
                const data = draftId
                    ? await this.fetchJson(`${baseUrl}/drafts/${draftId}`, { method: 'PATCH', body: JSON.stringify({ body, mentions }) }, true)
                    : await this.fetchJson(`${baseUrl}/drafts`, { method: 'POST', body: JSON.stringify(payload) }, true);

                if (data?.draft) {
                    this.drafts = [data.draft, ...this.drafts.filter((d) => d.id !== data.draft.id)];
                    if (this.activeType === type && this.activeId === id) {
                        this.activeDraftId = data.draft.id;
                    }
                }
                if (seq === this.draftSyncSeq) {
                    this.draftSaveStatus = 'saved';
                }
            } catch (_) {
                if (this.activeType === type && this.activeId === id) {
                    this.draftDirty = true;
                }
                if (seq === this.draftSyncSeq) {
                    this.draftSaveStatus = 'error';
                }
            }
        },

        flushActiveDraftOnUnload() {
            if (!this.activeItem || !this.activeType || !this.activeId) return;
            const body = this.draft.trim();
            if (!body || (!this.draftDirty && this.activeDraftId)) return;

            this.draftDirty = false;
            const csrf = typeof document !== 'undefined'
                ? (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '')
                : '';
            const mentions = this.activeComposerMentions();
            const isUpdate = Boolean(this.activeDraftId);
            const url = isUpdate ? `${baseUrl}/drafts/${this.activeDraftId}` : `${baseUrl}/drafts`;
            const method = isUpdate ? 'PATCH' : 'POST';
            const payload = isUpdate
                ? { body, mentions }
                : {
                    body,
                    mentions,
                    status: 'draft',
                    auto_save: true,
                    channel_id: this.activeType === 'channel' ? this.activeId : null,
                    conversation_id: this.activeType === 'dm' ? this.activeId : null,
                };

            if (typeof fetch === 'function') {
                fetch(url, {
                    method,
                    keepalive: true,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                }).catch(() => {});
            }
        },

        async saveCurrentAsDraft() {
            const body = this.draft.trim();
            if (!body || !this.activeItem) return;
            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
                this.draftAutoSaveTimer = null;
            }
            const mentions = this.activeComposerMentions();
            const payload = {
                body,
                mentions,
                status: 'draft',
                channel_id: this.activeType === 'channel' ? this.activeId : null,
                conversation_id: this.activeType === 'dm' ? this.activeId : null,
            };
            try {
                const data = this.activeDraftId
                    ? await this.fetchJson(`${baseUrl}/drafts/${this.activeDraftId}`, { method: 'PATCH', body: JSON.stringify({ body, mentions }) })
                    : await this.fetchJson(`${baseUrl}/drafts`, { method: 'POST', body: JSON.stringify(payload) });

                if (data.draft) {
                    this.drafts = this.drafts.filter((d) => d.id !== data.draft.id);
                    this.drafts.unshift(data.draft);
                }
                this.draft = '';
                this.composerMentions = [];
                this.activeDraftId = null;
                this.draftDirty = false;
                this.draftSaveStatus = '';
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        loadDraftIntoComposer(d) {
            this.draft = d.body || '';
            this.activeDraftId = d.id;
            this.composerMentions = Array.isArray(d.mentions) ? [...d.mentions] : [];
            this.draftDirty = false;
            this.draftSaveStatus = 'saved';
            this.$nextTick(() => {
                if (this.$refs?.composerInput) {
                    this.autoResize(this.$refs.composerInput);
                    this.$refs.composerInput.focus();
                }
            });
        },

        async openDraftInThread(d) {
            if (d.channel_id) {
                const ch = this.channels.find((c) => c.id === d.channel_id);
                if (ch) await this.selectChannel(ch);
            } else if (d.conversation_id) {
                const dm = this.conversations.find((c) => c.id === d.conversation_id);
                if (dm) await this.selectDm(dm);
            }
            this.loadDraftIntoComposer(d);
        },

        sortScheduledList(list) {
            return [...(list || [])].sort((a, b) => {
                const ta = a?.scheduled_at ? new Date(a.scheduled_at).getTime() : Number.MAX_SAFE_INTEGER;
                const tb = b?.scheduled_at ? new Date(b.scheduled_at).getTime() : Number.MAX_SAFE_INTEGER;
                const va = Number.isNaN(ta) ? Number.MAX_SAFE_INTEGER : ta;
                const vb = Number.isNaN(tb) ? Number.MAX_SAFE_INTEGER : tb;
                if (va !== vb) return va - vb;
                return (Number(a?.id) || 0) - (Number(b?.id) || 0);
            });
        },

        upsertScheduledItem(item) {
            if (!item || !item.id) return;
            const next = [...this.scheduled.filter((s) => s.id !== item.id), item];
            this.scheduled = this.sortScheduledList(next);
        },

        activeScheduledMessages() {
            if (!this.activeItem || !this.activeType || !this.activeId) return [];
            return this.sortScheduledList(
                this.scheduled.filter((s) => (
                    this.activeType === 'channel'
                        ? s.channel_id === this.activeId
                        : s.conversation_id === this.activeId
                ))
            );
        },

        isScheduledFailed(item) {
            return Boolean(item && (item.is_failed || item.failed_at || item.client_failed));
        },

        activeFailedScheduledCount() {
            return this.activeScheduledMessages().filter((s) => this.isScheduledFailed(s)).length;
        },

        nextActiveScheduled() {
            const list = this.activeScheduledMessages();
            return list.find((s) => !this.isScheduledFailed(s)) || null;
        },

        reconcileServerScheduled(serverList) {
            const prevById = new Map(this.scheduled.map((s) => [s.id, s]));
            const serverIds = new Set((serverList || []).map((s) => s.id));
            const dispatched = this.scheduled.some(
                (s) => !serverIds.has(s.id) && !this.sendingDraftIds[s.id] && !this.deletingDraftIds[s.id]
            );
            const merged = (serverList || [])
                .filter((s) => !this.sendingDraftIds[s.id] && !this.deletingDraftIds[s.id])
                .map((s) => {
                    const prev = prevById.get(s.id);
                    if (prev && prev.client_failed && !s.is_failed && !s.failed_at) {
                        return { ...s, client_failed: true, is_failed: true, failure_reason: prev.failure_reason };
                    }
                    return s;
                });
            this.scheduled = this.sortScheduledList(merged);
            return dispatched;
        },

        isScheduledBusy(id) {
            return Boolean(this.savingScheduledIds[id] || this.sendingDraftIds[id] || this.deletingDraftIds[id]);
        },

        startEditScheduledItem(item) {
            if (!item || this.isScheduledBusy(item.id)) return;
            this.activeRescheduleMenuId = null;
            this.editingScheduledId = item.id;
            this.editingScheduledBody = item.body || '';
            this.editingScheduledError = '';
        },

        cancelEditScheduledItem() {
            this.editingScheduledId = null;
            this.editingScheduledBody = '';
            this.editingScheduledError = '';
        },

        async saveEditScheduledItem(item) {
            if (!item || this.savingScheduledIds[item.id]) return;
            const body = this.editingScheduledBody.trim();
            if (!body) {
                this.editingScheduledError = 'Scheduled message cannot be empty.';
                return;
            }

            const bodyLower = body.toLowerCase();
            const mentions = Array.isArray(item.mentions)
                ? item.mentions.filter((m) => m && m.label && bodyLower.includes(`@${String(m.label).toLowerCase()}`))
                : [];

            const snapshot = { ...item };
            this.scheduledSyncEpoch++;
            this.savingScheduledIds = { ...this.savingScheduledIds, [item.id]: true };
            this.editingScheduledError = '';

            // Optimistic update shared across banner & Drafts & sent
            this.upsertScheduledItem({
                ...item,
                body,
                mentions,
                client_failed: false,
                failed_at: null,
                failure_reason: null,
                is_failed: false,
            });
            this.editingScheduledId = null;
            this.editingScheduledBody = '';

            try {
                const data = await this.fetchJson(`${baseUrl}/drafts/${item.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        body,
                        mentions,
                        ...(this.localIanaTimezone() ? { timezone: this.localIanaTimezone() } : {}),
                    }),
                });
                if (data?.draft) {
                    this.upsertScheduledItem(data.draft);
                }
                this.showToast('Scheduled message updated');
            } catch (err) {
                this.upsertScheduledItem(snapshot);
                this.editingScheduledId = item.id;
                this.editingScheduledBody = body;
                this.editingScheduledError = err?.message || 'Failed to update scheduled message.';
            } finally {
                const nextSaving = { ...this.savingScheduledIds };
                delete nextSaving[item.id];
                this.savingScheduledIds = nextSaving;
            }
        },

        async rescheduleScheduledItem(item, iso) {
            if (!item || !iso || this.isScheduledBusy(item.id)) return;
            const parsed = new Date(iso);
            if (Number.isNaN(parsed.getTime()) || parsed.getTime() <= Date.now()) {
                this.showToast('Scheduled time must be in the future.', 'error');
                return;
            }

            const normalizedIso = parsed.toISOString();
            const snapshot = { ...item };
            this.scheduledSyncEpoch++;
            this.savingScheduledIds = { ...this.savingScheduledIds, [item.id]: true };

            // Optimistic reschedule
            this.upsertScheduledItem({
                ...item,
                scheduled_at: normalizedIso,
                client_failed: false,
                failed_at: null,
                failure_reason: null,
                is_failed: false,
            });

            try {
                const data = await this.fetchJson(`${baseUrl}/drafts/${item.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({
                        status: 'scheduled',
                        scheduled_at: normalizedIso,
                        ...(this.localIanaTimezone() ? { timezone: this.localIanaTimezone() } : {}),
                    }),
                });
                if (data?.draft) {
                    this.upsertScheduledItem(data.draft);
                }
                this.showToast(`Rescheduled for ${this.formatScheduledDateTime(data?.draft?.scheduled_at || normalizedIso)}`);
            } catch (_) {
                this.upsertScheduledItem(snapshot);
            } finally {
                const nextSaving = { ...this.savingScheduledIds };
                delete nextSaving[item.id];
                this.savingScheduledIds = nextSaving;
            }
        },

        openRescheduleModal(item) {
            if (!item) return;
            this.reschedulingItem = item;
            this.customScheduleError = '';
            const existingTs = item.scheduled_at ? new Date(item.scheduled_at).getTime() : NaN;
            const baseIso = !Number.isNaN(existingTs) && existingTs > Date.now() ? item.scheduled_at : null;
            this.customScheduleAt = this.formatIsoForDateTimeLocal(baseIso);
            this.showCustomScheduleModal = true;
        },

        async openScheduledThread(s) {
            if (!s) return;
            if (s.channel_id) {
                const ch = this.channels.find((c) => c.id === s.channel_id);
                if (ch) {
                    await this.selectChannel(ch);
                    return;
                }
            } else if (s.conversation_id) {
                const dm = this.conversations.find((c) => c.id === s.conversation_id);
                if (dm) {
                    await this.selectDm(dm);
                    return;
                }
            }
            this.showToast('This conversation is no longer accessible.', 'error');
        },

        async sendDraftItemNow(item) {
            if (!item || this.sendingDraftIds[item.id] || this.deletingDraftIds[item.id]) return;

            const isScheduled = item.status === 'scheduled' || Boolean(item.scheduled_at);
            const snapshot = { ...item };
            const idempotencyKey = `send-${item.id}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;

            this.scheduledSyncEpoch++;
            this.sendingDraftIds = { ...this.sendingDraftIds, [item.id]: true };
            if (this.editingScheduledId === item.id) {
                this.cancelEditScheduledItem();
            }

            // Optimistic removal from queue
            this.drafts = this.drafts.filter((d) => d.id !== item.id);
            this.scheduled = this.scheduled.filter((s) => s.id !== item.id);

            try {
                const data = await this.fetchJson(`${baseUrl}/drafts/${item.id}/send`, {
                    method: 'POST',
                    headers: { 'X-Idempotency-Key': idempotencyKey },
                    body: JSON.stringify({ idempotency_key: idempotencyKey }),
                }, true);

                if (data?.message) {
                    const msg = data.message;
                    const matchesActive = !this.composingNew && !this.viewingDrafts && this.activeItem && (
                        (this.activeType === 'channel' && msg.channel_id === this.activeId) ||
                        (this.activeType === 'dm' && msg.conversation_id === this.activeId)
                    );
                    if (matchesActive) {
                        if (this.hasMoreNewer) {
                            await this.jumpToLatestMessages();
                        } else if (!this.messages.some((m) => m.id === msg.id)) {
                            this.messages.push(msg);
                            this.scrollToBottom();
                        }
                    }
                    if (msg.conversation_id) {
                        const dm = this.conversations.find((c) => c.id === msg.conversation_id);
                        if (dm) {
                            dm.last_message = {
                                body: msg.body,
                                sender_id: msg.sender_id,
                                created_at: msg.created_at,
                            };
                            dm.last_message_at = msg.created_at;
                        }
                    }
                    this.sentMessages = [msg, ...this.sentMessages.filter((sm) => sm.id !== msg.id)].slice(0, 50);
                }
                this.showToast('Message sent');
            } catch (err) {
                if (err?.status === 409 && err?.data?.already_sent) {
                    this.showToast('This message was already sent.');
                    if (!this.composingNew && !this.viewingDrafts && this.activeItem) {
                        await this.silentRefreshActiveMessages();
                    }
                } else if (err?.status === 404) {
                    this.showToast('This scheduled message was already sent or removed.');
                } else {
                    const errMsg = err?.message || 'Failed to send message.';
                    if (isScheduled) {
                        if (err?.data?.draft) {
                            this.upsertScheduledItem(err.data.draft);
                        } else {
                            this.upsertScheduledItem({
                                ...snapshot,
                                client_failed: true,
                                is_failed: true,
                                failure_reason: errMsg,
                            });
                        }
                    } else {
                        this.drafts = [snapshot, ...this.drafts.filter((d) => d.id !== snapshot.id)];
                    }
                    this.showToast(errMsg, 'error');
                }
            } finally {
                const nextSending = { ...this.sendingDraftIds };
                delete nextSending[item.id];
                this.sendingDraftIds = nextSending;
            }
        },

        async deleteDraftItem(item) {
            if (!item || this.deletingDraftIds[item.id] || this.sendingDraftIds[item.id]) return;

            const isScheduled = item.status === 'scheduled' || Boolean(item.scheduled_at);
            const snapshot = { ...item };

            this.scheduledSyncEpoch++;
            this.deletingDraftIds = { ...this.deletingDraftIds, [item.id]: true };
            if (this.editingScheduledId === item.id) {
                this.cancelEditScheduledItem();
            }

            // Optimistic removal
            this.drafts = this.drafts.filter((d) => d.id !== item.id);
            this.scheduled = this.scheduled.filter((s) => s.id !== item.id);

            try {
                await this.fetchJson(`${baseUrl}/drafts/${item.id}`, { method: 'DELETE' }, true);
                this.showToast(isScheduled ? 'Scheduled message cancelled' : 'Draft deleted');
            } catch (err) {
                if (err?.status !== 404) {
                    if (isScheduled) {
                        this.upsertScheduledItem(snapshot);
                    } else {
                        this.drafts = [snapshot, ...this.drafts.filter((d) => d.id !== snapshot.id)];
                    }
                    this.showToast(err?.message || 'Failed to delete message.', 'error');
                }
            } finally {
                const nextDeleting = { ...this.deletingDraftIds };
                delete nextDeleting[item.id];
                this.deletingDraftIds = nextDeleting;
            }
        },

        schedulePresets() {
            const now = new Date();
            const fmtTime = (d) => d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            const presets = [];

            const fivePm = new Date(now);
            fivePm.setHours(17, 0, 0, 0);
            if (fivePm.getTime() - now.getTime() > 15 * 60 * 1000) {
                presets.push({ label: `Later today at ${fmtTime(fivePm)}`, iso: fivePm.toISOString() });
            } else {
                const inOneHour = new Date(now.getTime() + 60 * 60 * 1000);
                inOneHour.setSeconds(0, 0);
                presets.push({ label: `In 1 hour (${fmtTime(inOneHour)})`, iso: inOneHour.toISOString() });
            }

            const tomorrow = new Date(now);
            tomorrow.setDate(now.getDate() + 1);
            tomorrow.setHours(9, 0, 0, 0);
            presets.push({ label: 'Tomorrow at 9:00 AM', iso: tomorrow.toISOString() });

            const monday = new Date(now);
            const diff = (8 - monday.getDay()) % 7 || 7;
            monday.setDate(monday.getDate() + diff);
            monday.setHours(9, 0, 0, 0);
            presets.push({ label: 'Monday at 9:00 AM', iso: monday.toISOString() });

            return presets;
        },

        openCustomScheduleModal() {
            this.reschedulingItem = null;
            this.customScheduleError = '';
            this.customScheduleAt = this.formatIsoForDateTimeLocal(null);
            this.showCustomScheduleModal = true;
        },

        async submitCustomScheduleModal() {
            const parsed = this.parseLocalDateTimeToIso(this.customScheduleAt);
            if (parsed.error) {
                this.customScheduleError = parsed.error;
                return;
            }
            const targetItem = this.reschedulingItem;
            this.showCustomScheduleModal = false;
            this.reschedulingItem = null;
            this.customScheduleError = '';

            if (targetItem) {
                await this.rescheduleScheduledItem(targetItem, parsed.iso);
            } else {
                await this.scheduleMessageAt(parsed.iso);
            }
        },

        async scheduleMessageAt(iso) {
            const rawBody = this.draft.trim();
            if (!rawBody || !this.activeItem) return;
            const body = this.composeBodyWithReply(rawBody);
            const parsed = new Date(iso);
            if (Number.isNaN(parsed.getTime()) || parsed.getTime() <= Date.now()) {
                this.showToast('Scheduled time must be in the future.', 'error');
                return;
            }
            const normalizedIso = parsed.toISOString();

            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
                this.draftAutoSaveTimer = null;
            }
            this.scheduledSyncEpoch++;
            const mentions = this.activeComposerMentions();
            const payload = {
                body,
                mentions,
                status: 'scheduled',
                scheduled_at: normalizedIso,
                ...(this.localIanaTimezone() ? { timezone: this.localIanaTimezone() } : {}),
                channel_id: this.activeType === 'channel' ? this.activeId : null,
                conversation_id: this.activeType === 'dm' ? this.activeId : null,
            };
            try {
                const data = await this.fetchJson(`${baseUrl}/drafts`, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                if (data.draft) {
                    this.upsertScheduledItem(data.draft);
                }
                if (this.activeDraftId) {
                    const prevDraftId = this.activeDraftId;
                    await this.fetchJson(`${baseUrl}/drafts/${prevDraftId}`, { method: 'DELETE' }, true);
                    this.drafts = this.drafts.filter((d) => d.id !== prevDraftId);
                    this.activeDraftId = null;
                }
                this.draft = '';
                this.composerMentions = [];
                this.replyingToMessage = null;
                this.draftDirty = false;
                this.draftSaveStatus = '';
                this.showToast(`Message scheduled for ${this.formatScheduledDateTime(data?.draft?.scheduled_at || normalizedIso)}`);
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        async jumpToSentMessage(sm) {
            if (!sm || !sm.id) return;
            let type = null;
            let targetObj = null;

            if (sm.channel_id) {
                targetObj = this.channels.find((c) => c.id === sm.channel_id)
                    || this.browsableChannels.find((c) => c.id === sm.channel_id)
                    || null;
                type = 'channel';
            } else if (sm.conversation_id) {
                targetObj = this.conversations.find((c) => c.id === sm.conversation_id) || null;
                type = 'dm';
            }

            if (!type || !targetObj) {
                this.showToast('That conversation is no longer accessible.', 'error');
                return;
            }

            const feedTargetId = sm.parent_id ? sm.parent_id : sm.id;
            await this.jumpToThreadMessage(type, targetObj, feedTargetId);

            if (sm.parent_id) {
                const parentMsg = this.messages.find((m) => m.id === sm.parent_id);
                if (parentMsg) {
                    await this.openThread(parentMsg);
                }
            }
        },

        async jumpToThreadMessage(type, targetObj, targetId) {
            if (!type || !targetObj || !targetId) return;

            const switchingThread = this.viewingSaved || this.viewingDrafts || this.composingNew || this.activeType !== type || this.activeId !== targetObj.id;
            const threadChanged = this.activeType !== type || this.activeId !== targetObj.id;

            if (threadChanged && this.activeItem && (this.draftDirty || this.draft.trim().length > 0 || this.activeDraftId)) {
                await this.flushActiveDraft();
            }

            this.viewingSaved = false;
            this.viewingDrafts = false;
            this.composingNew = false;
            this.closeMentionPicker();
            this.activeTab = 'messages';
            this.activeType = type;
            this.activeId = targetObj.id;
            this.activeItem = targetObj;
            this.sidebarOpen = false;
            targetObj.unread_count = 0;

            if (threadChanged) {
                this.resetThreadViewState();
                this.hydrateThreadDraft(type, targetObj.id);
                if (this.showDetailsDrawer) {
                    this.loadDrawerMembers();
                }
                this.loadPinsForActive(true);
            }

            if (!threadChanged && this.messages.some((m) => m.id === targetId)) {
                this.$nextTick(() => {
                    this.scrollMessageIntoView(targetId);
                    this.flashHighlightMessage(targetId);
                });
                return;
            }

            const expectedKey = this.activeThreadKey();
            const seq = ++this.messagesRequestSeq;
            this.jumpingToMessageId = targetId;
            this.loadingMessages = true;

            const baseThreadUrl = type === 'channel'
                ? `${baseUrl}/channels/${targetObj.id}/messages`
                : `${baseUrl}/dms/${targetObj.id}/messages`;

            try {
                const data = await this.fetchJson(`${baseThreadUrl}?around_id=${encodeURIComponent(targetId)}`, {}, true);
                if (seq !== this.messagesRequestSeq || expectedKey !== this.activeThreadKey()) return;

                const loaded = Array.isArray(data.messages) ? data.messages : [];
                if (!loaded.some((m) => m.id === targetId)) {
                    this.showToast('Message could not be found in this conversation.', 'error');
                    if (switchingThread) {
                        await this.loadMessages(baseThreadUrl);
                    }
                    return;
                }

                this.messages = loaded;
                this.hasMoreOlder = Boolean(data.has_more_older);
                this.hasMoreNewer = Boolean(data.has_more_newer);
                if (type === 'channel' && typeof data.can_post === 'boolean' && this.activeItem) {
                    this.activeItem.can_post = data.can_post;
                }

                this.$nextTick(() => {
                    this.scrollMessageIntoView(targetId);
                    this.flashHighlightMessage(targetId);
                });
            } catch (err) {
                if (seq !== this.messagesRequestSeq || expectedKey !== this.activeThreadKey()) return;
                this.showToast(err?.message || 'Message could not be found in this conversation.', 'error');
                if (switchingThread && this.messages.length === 0) {
                    await this.loadMessages(baseThreadUrl);
                }
            } finally {
                if (seq === this.messagesRequestSeq) {
                    this.loadingMessages = false;
                }
                if (this.jumpingToMessageId === targetId) {
                    this.jumpingToMessageId = null;
                }
            }
        },

        activeThreadKey() {
            if (!this.activeType || !this.activeId) return null;
            return `${this.activeType}:${this.activeId}`;
        },

        pinnedMessages() {
            const key = this.activeThreadKey();
            if (key && this.pinsLoadedKey === key) {
                return this.pinnedItems;
            }
            return this.messages.filter((m) => Boolean(m.is_pinned));
        },

        async openPinsTab() {
            this.activeTab = 'pins';
            await this.loadPinsForActive();
        },

        async loadPinsForActive(silent = false) {
            if (!this.activeItem || !this.activeType || !this.activeId) return;
            const key = this.activeThreadKey();
            const seq = ++this.pinsRequestSeq;
            if (!silent) {
                this.loadingPins = true;
                this.pinsError = '';
            }
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/pins`
                : `${baseUrl}/dms/${this.activeId}/pins`;
            try {
                const data = await this.fetchJson(url, {}, silent);
                if (seq !== this.pinsRequestSeq || key !== this.activeThreadKey()) return;
                if (Array.isArray(data?.pins)) {
                    this.pinnedItems = data.pins;
                    this.pinsLoadedKey = key;
                }
            } catch (err) {
                if (seq !== this.pinsRequestSeq || key !== this.activeThreadKey()) return;
                if (!silent) {
                    this.pinsError = err?.message || 'Failed to load pinned messages.';
                }
            } finally {
                if (!silent && seq === this.pinsRequestSeq) {
                    this.loadingPins = false;
                }
            }
        },

        scrollMessageIntoView(messageId) {
            const domId = `relay-msg-${messageId}`;
            const el = (typeof document !== 'undefined' && typeof document.getElementById === 'function')
                ? document.getElementById(domId)
                : (this.$refs?.messageFeed?.querySelector?.(`[data-message-id="${messageId}"]`) || null);

            if (el && typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        },

        flashHighlightMessage(messageId) {
            if (this.highlightTimer) {
                clearTimeout(this.highlightTimer);
                this.highlightTimer = null;
            }
            if (this.searchDebounceTimer) {
                clearTimeout(this.searchDebounceTimer);
                this.searchDebounceTimer = null;
            }
            this.highlightedMessageId = messageId;
            this.highlightTimer = setTimeout(() => {
                if (this.highlightedMessageId === messageId) {
                    this.highlightedMessageId = null;
                }
                this.highlightTimer = null;
            }, 2400);
        },

        async jumpToPinnedMessage(pmsg) {
            if (!pmsg || !this.activeItem) return;
            const targetId = pmsg.id;
            const expectedKey = this.activeThreadKey();

            this.activeTab = 'messages';

            if (this.messages.some((m) => m.id === targetId)) {
                this.$nextTick(() => {
                    this.scrollMessageIntoView(targetId);
                    this.flashHighlightMessage(targetId);
                });
                return;
            }

            const seq = ++this.messagesRequestSeq;
            this.jumpingToMessageId = targetId;
            this.loadingMessages = true;

            const baseThreadUrl = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages`
                : `${baseUrl}/dms/${this.activeId}/messages`;

            try {
                const data = await this.fetchJson(`${baseThreadUrl}?around_id=${encodeURIComponent(targetId)}`);
                if (seq !== this.messagesRequestSeq || expectedKey !== this.activeThreadKey()) return;

                const loaded = Array.isArray(data.messages) ? data.messages : [];
                if (!loaded.some((m) => m.id === targetId)) {
                    this.showToast('Pinned message could not be found in this conversation.', 'error');
                    this.pinnedItems = this.pinnedItems.filter((p) => p.id !== targetId);
                    return;
                }

                this.messages = loaded;
                this.hasMoreOlder = Boolean(data.has_more_older);
                this.hasMoreNewer = Boolean(data.has_more_newer);
                if (this.activeType === 'channel' && typeof data.can_post === 'boolean' && this.activeItem) {
                    this.activeItem.can_post = data.can_post;
                }

                this.$nextTick(() => {
                    this.scrollMessageIntoView(targetId);
                    this.flashHighlightMessage(targetId);
                });
            } catch (_) {
                // Keep existing feed intact; error toast handled by fetchJson
            } finally {
                if (seq === this.messagesRequestSeq) {
                    this.loadingMessages = false;
                }
                if (this.jumpingToMessageId === targetId) {
                    this.jumpingToMessageId = null;
                }
            }
        },

        async togglePinMessage(msg) {
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/pin`, {
                    method: 'POST',
                });
                if (data.message) {
                    const idx = this.messages.findIndex((m) => m.id === msg.id);
                    if (idx !== -1) this.messages[idx] = data.message;

                    if (data.message.is_pinned) {
                        this.pinnedItems = [data.message, ...this.pinnedItems.filter((p) => p.id !== data.message.id)];
                    } else {
                        this.pinnedItems = this.pinnedItems.filter((p) => p.id !== data.message.id);
                    }
                }
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        insertLink() {
            const raw = prompt('Enter URL (https://...):');
            if (!raw) return;
            const trimmed = raw.trim();
            if (!/^https?:\/\/[^\s<>"']+$/i.test(trimmed)) {
                this.showToast('Please enter a valid http:// or https:// URL.', 'error');
                return;
            }
            this.wrapSelection('[', `](${trimmed})`);
        },

        escapeHtml(str) {
            return String(str || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        },

        escapeRegExp(str) {
            return String(str || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        },

        highlightMentionsInHtml(html, mentions = []) {
            if (!Array.isArray(mentions) || mentions.length === 0) return html;
            const normalized = mentions
                .filter((m) => m && m.label && ['user', 'department', 'channel'].includes(m.type) && Number(m.id) > 0)
                .sort((a, b) => String(b.label).length - String(a.label).length);

            if (normalized.length === 0) return html;

            const parts = html.split(/(<[^>]+>)/g);
            const currentUserId = Number(this.currentUser?.id || 0);

            return parts.map((segment) => {
                if (!segment || segment.startsWith('<')) return segment;
                let out = segment;
                for (const m of normalized) {
                    const escapedLabel = this.escapeHtml(String(m.label).trim());
                    if (!escapedLabel) continue;
                    const pattern = new RegExp(`(^|[\\s(>])(@${this.escapeRegExp(escapedLabel)})(?=$|[\\s.,!?;:)<])`, 'g');
                    const isSelf = m.type === 'user' && Number(m.id) === currentUserId;
                    const cls = isSelf
                        ? 'rounded bg-amber-400/20 px-1 py-0.5 font-medium text-amber-900 ring-1 ring-amber-400/40'
                        : 'rounded-md bg-indigo-50 px-1 py-0.5 font-medium text-indigo-700';
                    const safeType = m.type;
                    const safeId = Number(m.id);
                    out = out.replace(pattern, (_, lead, token) => `${lead}<span class="${cls}" data-mention-type="${safeType}" data-mention-id="${safeId}">${token}</span>`);
                }
                return out;
            }).join('');
        },

        formatInlineText(escapedLine, mentions = []) {
            const codeTokens = [];
            const stashCode = (html) => {
                const idx = codeTokens.length;
                codeTokens.push(html);
                return `\u0000ICODE${idx}\u0000`;
            };

            const withInlineCode = escapedLine.replace(
                /`([^`]+)`/g,
                (_, code) => stashCode(`<code class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[12.5px] text-amber-300">${code}</code>`)
            );

            let formatted = withInlineCode
                .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)<>"']+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer" class="text-indigo-600 underline hover:text-indigo-700">$1</a>')
                .replace(/\*\*([^*]+)\*\*/g, '<strong class="font-semibold text-white">$1</strong>')
                .replace(/__([^_]+)__/g, '<span class="underline">$1</span>')
                .replace(/\*([^*]+)\*/g, '<em class="italic">$1</em>')
                .replace(/~~([^~]+)~~/g, '<del class="line-through opacity-75">$1</del>');

            formatted = this.highlightMentionsInHtml(formatted, mentions);

            return formatted.replace(/\u0000ICODE(\d+)\u0000/g, (_, idx) => codeTokens[Number(idx)] || '');
        },

        formatMessageBody(body, mentions = []) {
            const escaped = this.escapeHtml(body);
            const blockTokens = [];
            const stashBlock = (html) => {
                const idx = blockTokens.length;
                blockTokens.push(html);
                return `\u0000FBLOCK${idx}\u0000`;
            };

            const withFencedCode = escaped.replace(
                /```([\s\S]*?)```/g,
                (_, code) => stashBlock(`<pre class="my-1.5 overflow-x-auto rounded-xl border border-slate-200 bg-slate-50 p-3 font-mono text-xs text-slate-800"><code>${code}</code></pre>`)
            );

            const lines = withFencedCode.split('\n');
            const blocks = [];
            const listStack = [];
            let pendingPlain = [];

            const flushPlain = () => {
                if (pendingPlain.length > 0) {
                    blocks.push({ kind: 'plain', html: pendingPlain.join('\n') });
                    pendingPlain = [];
                }
            };

            const closeListsTo = (targetDepth = 0) => {
                let html = '';
                while (listStack.length > targetDepth) {
                    const top = listStack.pop();
                    if (top.hasOpenLi) {
                        html += '</li>';
                    }
                    html += `</${top.type}>`;
                }
                return html;
            };

            const openListTag = (type, nested = false) => {
                const base = type === 'ol' ? 'list-decimal' : 'list-disc';
                const margin = nested ? 'mt-0.5' : 'my-1';
                return `<${type} class="${margin} ${base} space-y-0.5 pl-5">`;
            };

            let activeListHtml = '';
            const flushList = () => {
                if (listStack.length > 0) {
                    activeListHtml += closeListsTo(0);
                    blocks.push({ kind: 'block', html: activeListHtml });
                    activeListHtml = '';
                }
            };

            for (const line of lines) {
                const blockMatch = line.match(/^\u0000FBLOCK(\d+)\u0000$/);
                if (blockMatch) {
                    flushList();
                    flushPlain();
                    blocks.push({ kind: 'block', html: blockTokens[Number(blockMatch[1])] || '' });
                    continue;
                }

                const ulMatch = line.match(/^([ \t]*)[-*]\s+(.*)$/);
                const olMatch = !ulMatch ? line.match(/^([ \t]*)\d+\.\s+(.*)$/) : null;

                if (ulMatch || olMatch) {
                    flushPlain();
                    const rawIndent = (ulMatch || olMatch)[1].replace(/\t/g, '  ');
                    const indent = rawIndent.length;
                    const type = ulMatch ? 'ul' : 'ol';
                    const content = (ulMatch || olMatch)[2];

                    if (listStack.length === 0) {
                        activeListHtml += openListTag(type, false);
                        listStack.push({ type, indent, hasOpenLi: false });
                    } else {
                        let top = listStack[listStack.length - 1];
                        if (indent > top.indent) {
                            activeListHtml += openListTag(type, true);
                            listStack.push({ type, indent, hasOpenLi: false });
                        } else {
                            while (listStack.length > 1 && indent < listStack[listStack.length - 1].indent) {
                                const closed = listStack.pop();
                                if (closed.hasOpenLi) activeListHtml += '</li>';
                                activeListHtml += `</${closed.type}>`;
                            }
                            top = listStack[listStack.length - 1];
                            if (top.type !== type) {
                                if (top.hasOpenLi) activeListHtml += '</li>';
                                activeListHtml += `</${top.type}>`;
                                listStack.pop();
                                activeListHtml += openListTag(type, listStack.length > 0);
                                listStack.push({ type, indent, hasOpenLi: false });
                            } else if (top.hasOpenLi) {
                                activeListHtml += '</li>';
                                top.hasOpenLi = false;
                            }
                        }
                    }

                    activeListHtml += `<li>${this.formatInlineText(content, mentions)}`;
                    listStack[listStack.length - 1].hasOpenLi = true;
                    continue;
                }

                flushList();

                const quoteMatch = line.match(/^&gt;\s?(.*)$/);
                if (quoteMatch) {
                    flushPlain();
                    blocks.push({
                        kind: 'block',
                        html: `<span class="block border-l-2 border-slate-300 pl-3 text-slate-500">${this.formatInlineText(quoteMatch[1], mentions)}</span>`,
                    });
                    continue;
                }

                const inlineHtml = this.formatInlineText(line, mentions).replace(
                    /\u0000FBLOCK(\d+)\u0000/g,
                    (_, idx) => blockTokens[Number(idx)] || ''
                );
                pendingPlain.push(inlineHtml);
            }

            flushList();
            flushPlain();

            let result = '';
            for (let i = 0; i < blocks.length; i++) {
                const curr = blocks[i];
                const prev = i > 0 ? blocks[i - 1] : null;
                if (prev && prev.kind === 'plain' && curr.kind === 'plain') {
                    result += '\n';
                }
                result += curr.html;
            }
            return result;
        },

        wrapSelection(prefix, suffix) {
            const el = this.$refs.composerInput;
            if (!el) return;
            const start = el.selectionStart ?? this.draft.length;
            const end = el.selectionEnd ?? this.draft.length;
            const selected = this.draft.slice(start, end) || 'text';
            this.draft = this.draft.slice(0, start) + prefix + selected + suffix + this.draft.slice(end);
            this.draftDirty = true;
            this.scheduleDraftAutoSave();
            this.$nextTick(() => {
                el.focus();
                el.setSelectionRange(start + prefix.length, start + prefix.length + selected.length);
            });
        },

        prefixLine(prefix) {
            const el = this.$refs.composerInput;
            this.draft = this.draft ? `${this.draft}\n${prefix}` : prefix;
            this.draftDirty = true;
            this.scheduleDraftAutoSave();
            this.$nextTick(() => el?.focus());
        },

        insertAtCursor(text) {
            const el = this.$refs.composerInput;
            if (!el) {
                this.draft += text;
                this.draftDirty = true;
                this.scheduleDraftAutoSave();
                return;
            }
            const start = el.selectionStart ?? this.draft.length;
            const end = el.selectionEnd ?? this.draft.length;
            this.draft = this.draft.slice(0, start) + text + this.draft.slice(end);
            this.draftDirty = true;
            this.scheduleDraftAutoSave();
            this.$nextTick(() => {
                el.focus();
                const pos = start + text.length;
                el.setSelectionRange(pos, pos);
            });
        },

        mentionCandidates() {
            const candidates = [];
            const seenUsers = new Set();

            const addUser = (u) => {
                if (!u || !u.id || seenUsers.has(u.id)) return;
                seenUsers.add(u.id);
                candidates.push({
                    type: 'user',
                    id: Number(u.id),
                    label: String(u.name || 'User'),
                    sublabel: u.email || 'Member',
                    initials: u.initials || '?',
                });
            };

            (this.allUsers || []).forEach(addUser);
            (this.conversations || []).forEach((dm) => {
                if (!dm.is_group && dm.other_user) addUser(dm.other_user);
                if (Array.isArray(dm.participants)) dm.participants.forEach(addUser);
            });

            (this.departments || []).forEach((dept) => {
                if (!dept || !dept.id) return;
                candidates.push({
                    type: 'department',
                    id: Number(dept.id),
                    label: String(dept.name || 'Department'),
                    sublabel: `${dept.member_count ?? 0} members`,
                });
            });

            const seenChannels = new Set();
            const channelSources = [...(this.channels || []), ...(this.browsableChannels || [])];
            channelSources.forEach((ch) => {
                if (!ch || !ch.id || seenChannels.has(ch.id)) return;
                seenChannels.add(ch.id);
                candidates.push({
                    type: 'channel',
                    id: Number(ch.id),
                    label: String(ch.name || 'channel'),
                    sublabel: ch.visibility === 'private' ? 'Private channel' : 'Public channel',
                    isPrivate: ch.visibility === 'private',
                });
            });

            return candidates;
        },

        filteredMentionCandidates() {
            const q = this.mentionQuery.trim().toLowerCase();
            const all = this.mentionCandidates();
            if (!q) return all.slice(0, 15);
            return all.filter((item) =>
                item.label.toLowerCase().includes(q) || item.sublabel.toLowerCase().includes(q)
            ).slice(0, 15);
        },

        detectInlineMention(el) {
            if (!el) return;
            const cursor = el.selectionStart ?? this.draft.length;
            const before = this.draft.slice(0, cursor);
            const match = before.match(/(^|\s)@([^\s@\n]{0,40})$/);
            if (match) {
                const nextQuery = match[2];
                const triggerIdx = cursor - nextQuery.length - 1;
                const changedQuery = nextQuery !== this.mentionQuery || !this.showMentionPicker;
                this.mentionTriggerIndex = triggerIdx;
                this.mentionQuery = nextQuery;
                this.showMentionPicker = true;
                this.showEmojiPicker = false;
                if (changedQuery) {
                    this.mentionActiveIndex = 0;
                }
                if (this.allUsers.length === 0) {
                    this.ensureAllUsersLoaded();
                }
            } else if (this.mentionTriggerIndex !== null) {
                this.closeMentionPicker();
            }
        },

        handleComposerInput(event) {
            const target = event?.target || this.$refs?.composerInput;
            if (target) {
                this.autoResize(target);
            }
            this.draftDirty = true;
            this.scheduleDraftAutoSave();
            this.detectInlineMention(target);
        },

        handleComposerKeyup(event) {
            if (['ArrowUp', 'ArrowDown', 'Enter', 'Escape', 'Tab'].includes(event?.key)) return;
            this.detectInlineMention(event?.target || this.$refs?.composerInput);
        },

        handleComposerKeydown(event) {
            if (this.showMentionPicker) {
                const candidates = this.filteredMentionCandidates();
                if (event.key === 'ArrowDown' && candidates.length > 0) {
                    event.preventDefault();
                    this.mentionActiveIndex = (this.mentionActiveIndex + 1) % candidates.length;
                    return;
                }
                if (event.key === 'ArrowUp' && candidates.length > 0) {
                    event.preventDefault();
                    this.mentionActiveIndex = (this.mentionActiveIndex - 1 + candidates.length) % candidates.length;
                    return;
                }
                if ((event.key === 'Enter' || event.key === 'Tab') && !event.shiftKey && candidates.length > 0) {
                    event.preventDefault();
                    const picked = candidates[this.mentionActiveIndex] || candidates[0];
                    this.selectMentionItem(picked);
                    return;
                }
                if (event.key === 'Escape') {
                    event.preventDefault();
                    this.closeMentionPicker();
                    return;
                }
            }

            if (this.generalSettings?.enter_to_send !== false) {
                if (event.key === 'Enter' && !event.shiftKey) {
                    event.preventDefault();
                    this.sendMessage();
                }
            } else if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                event.preventDefault();
                this.sendMessage();
            }
        },

        selectMentionItem(item) {
            if (!item) return;
            const el = this.$refs?.composerInput;
            const token = `@${item.label} `;

            if (this.mentionTriggerIndex !== null) {
                const start = this.mentionTriggerIndex;
                const replaceEnd = start + 1 + this.mentionQuery.length;
                this.draft = this.draft.slice(0, start) + token + this.draft.slice(replaceEnd);
                const nextPos = start + token.length;
                this.$nextTick(() => {
                    if (el && typeof el.focus === 'function') {
                        el.focus();
                        if (typeof el.setSelectionRange === 'function') {
                            el.setSelectionRange(nextPos, nextPos);
                        }
                    }
                });
            } else {
                this.insertAtCursor(token);
            }

            if (!this.composerMentions.some((m) => m.type === item.type && Number(m.id) === Number(item.id))) {
                this.composerMentions = [
                    ...this.composerMentions,
                    { type: item.type, id: Number(item.id), label: item.label },
                ];
            }

            this.draftDirty = true;
            this.scheduleDraftAutoSave();
            this.closeMentionPicker();
        },

        activeComposerMentions() {
            const bodyLower = this.draft.toLowerCase();
            return this.composerMentions.filter((m) => m && m.label && bodyLower.includes(`@${String(m.label).toLowerCase()}`));
        },

        closeMentionPicker() {
            this.showMentionPicker = false;
            this.mentionQuery = '';
            this.mentionTriggerIndex = null;
            this.mentionActiveIndex = 0;
        },

        async toggleMentionPicker() {
            this.showEmojiPicker = false;
            if (this.showMentionPicker) {
                this.closeMentionPicker();
                return;
            }
            this.mentionQuery = '';
            this.mentionTriggerIndex = null;
            this.mentionActiveIndex = 0;
            this.showMentionPicker = true;
            await this.ensureAllUsersLoaded();
        },

        copyMessage(msg) {
            navigator.clipboard?.writeText(msg.body || '');
            this.copiedId = msg.id;
            if (this.copyTimer) clearTimeout(this.copyTimer);
            this.copyTimer = setTimeout(() => {
                if (this.copiedId === msg.id) this.copiedId = null;
                this.copyTimer = null;
            }, 1500);
        },

        startEditMessage(msg) {
            this.editingMessageId = msg.id;
            this.editingBody = msg.body;
        },

        cancelEditMessage() {
            this.editingMessageId = null;
            this.editingBody = '';
        },

        async saveEditMessage(msg) {
            const body = this.editingBody.trim();
            if (!body) return;
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}`, {
                    method: 'PATCH',
                    body: JSON.stringify({ body }),
                });
                if (data.message) {
                    const idx = this.messages.findIndex((m) => m.id === msg.id);
                    if (idx !== -1) this.messages[idx] = data.message;
                    const pIdx = this.pinnedItems.findIndex((p) => p.id === msg.id);
                    if (pIdx !== -1) this.pinnedItems[pIdx] = data.message;
                    const sIdx = this.sentMessages.findIndex((sm) => sm.id === msg.id);
                    if (sIdx !== -1) this.sentMessages[sIdx] = data.message;
                    if (this.activeThreadParent?.id === msg.id) {
                        this.activeThreadParent = data.message;
                    }
                    const rIdx = this.threadReplies.findIndex((r) => r.id === msg.id);
                    if (rIdx !== -1) this.threadReplies[rIdx] = data.message;
                }
                this.cancelEditMessage();
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        openDeleteMessageModal(msg) {
            if (!msg || !msg.id) return;
            this.activeMoreMenuId = null;
            this.activeAppsMenuId = null;
            this.activeReminderMenuId = null;
            this.deletingTargetMessage = msg;
            this.deleteMessageError = '';
            this.showDeleteMessageModal = true;
        },

        closeDeleteMessageModal() {
            this.showDeleteMessageModal = false;
            this.deletingTargetMessage = null;
            this.deleteMessageError = '';
        },

        async confirmDeleteMessage() {
            const target = this.deletingTargetMessage;
            if (!target || !target.id || this.deletingMessageBusy) return;
            this.deletingMessageBusy = true;
            this.deleteMessageError = '';
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${target.id}`, {
                    method: 'DELETE',
                });
                const deletedIds = new Set(
                    Array.isArray(data?.deleted_ids) && data.deleted_ids.length > 0
                        ? data.deleted_ids.map((id) => Number(id))
                        : [Number(target.id)]
                );

                this.messages = this.messages.filter((m) => !deletedIds.has(Number(m.id)));
                this.pinnedItems = this.pinnedItems.filter((p) => !deletedIds.has(Number(p.id)));
                this.sentMessages = this.sentMessages.filter((sm) => !deletedIds.has(Number(sm.id)));
                this.savedItems = this.savedItems.filter((sv) => !deletedIds.has(Number(sv.id)));
                this.savedMessageIds = this.savedMessageIds.filter((id) => !deletedIds.has(Number(id)));
                this.reminders = this.reminders.filter((r) => !deletedIds.has(Number(r.message_id)));
                this.dueReminders = this.dueReminders.filter((r) => !deletedIds.has(Number(r.message_id)));
                this.threadReplies = this.threadReplies.filter((r) => !deletedIds.has(Number(r.id)));
                if (this.unreadFromMessageId && deletedIds.has(Number(this.unreadFromMessageId))) {
                    this.unreadFromMessageId = null;
                }
                if (this.editingMessageId && deletedIds.has(Number(this.editingMessageId))) {
                    this.cancelEditMessage();
                }
                if (this.forwardingMessage && deletedIds.has(Number(this.forwardingMessage.id))) {
                    this.closeForwardModal();
                }
                if (this.remindingMessage && deletedIds.has(Number(this.remindingMessage.id))) {
                    this.closeCustomReminderModal();
                }
                if (this.codeChannelSourceMessage && deletedIds.has(Number(this.codeChannelSourceMessage.id))) {
                    this.closeCodeChannelModal();
                }
                if (this.appShortcutTargetMessage && deletedIds.has(Number(this.appShortcutTargetMessage.id))) {
                    this.closeAppShortcutsModal();
                }
                if (this.focusedMessageId && deletedIds.has(Number(this.focusedMessageId))) {
                    this.focusedMessageId = null;
                }
                if (this.hoveredMessageId && deletedIds.has(Number(this.hoveredMessageId))) {
                    this.hoveredMessageId = null;
                }
                if (this.activeMoreMenuId && deletedIds.has(Number(this.activeMoreMenuId))) {
                    this.activeMoreMenuId = null;
                    this.activeAppsMenuId = null;
                    this.activeReminderMenuId = null;
                }
                if (this.activeReactionPickerId && deletedIds.has(Number(this.activeReactionPickerId))) {
                    this.closeReactionPicker();
                }
                if (this.activeThreadParent && deletedIds.has(Number(this.activeThreadParent.id))) {
                    this.closeThread();
                } else if (data?.parent_id && data?.parent_summary) {
                    this.applyParentThreadSummary(data.parent_id, data.parent_summary);
                }
                this.closeDeleteMessageModal();
                this.showToast('Message deleted');
            } catch (err) {
                this.deleteMessageError = err?.message || 'Unable to delete message.';
            } finally {
                this.deletingMessageBusy = false;
            }
        },

        deleteMessage(msg) {
            this.openDeleteMessageModal(msg);
        },

        suggestCodeChannelName(msg) {
            const raw = String(msg?.body || msg?.forward_metadata?.body || '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '')
                .slice(0, 32)
                .replace(/-+$/g, '');
            return raw ? `code-${raw}` : `code-snippet-${msg?.id || 'chat'}`;
        },

        openCodeChannelModal(msg) {
            if (!msg || !msg.id) return;
            this.activeMoreMenuId = null;
            this.activeAppsMenuId = null;
            this.activeReminderMenuId = null;
            this.codeChannelSourceMessage = msg;
            this.codeChannelError = '';
            this.codeChannelForm = {
                name: this.suggestCodeChannelName(msg),
                visibility: 'public',
                language: '',
                note: '',
            };
            this.showCodeChannelModal = true;
        },

        closeCodeChannelModal() {
            this.showCodeChannelModal = false;
            this.codeChannelSourceMessage = null;
            this.codeChannelError = '';
        },

        async submitCodeChannel() {
            const source = this.codeChannelSourceMessage;
            const name = String(this.codeChannelForm.name || '').trim();
            if (!source || !source.id || !name || this.creatingCodeChannel) return;

            this.creatingCodeChannel = true;
            this.codeChannelError = '';
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${source.id}/code-channel`, {
                    method: 'POST',
                    body: JSON.stringify({
                        name,
                        visibility: this.codeChannelForm.visibility || 'public',
                        language: String(this.codeChannelForm.language || '').trim() || null,
                        note: String(this.codeChannelForm.note || '').trim() || null,
                    }),
                });
                const createdChannel = data?.channel;
                if (createdChannel) {
                    this.channels = [...this.channels.filter((c) => c.id !== createdChannel.id), createdChannel];
                    this.browsableChannels = [...this.browsableChannels.filter((c) => c.id !== createdChannel.id), createdChannel];
                    this.subscribeAll();
                    this.closeCodeChannelModal();
                    await this.selectChannel(createdChannel);
                    this.showToast(`Created #${createdChannel.name}`);
                } else {
                    this.closeCodeChannelModal();
                }
            } catch (err) {
                this.codeChannelError = err?.message || 'Unable to create code channel.';
            } finally {
                this.creatingCodeChannel = false;
            }
        },

        async jumpToOriginMessage(meta) {
            const originId = Number(meta?.original_message_id || 0);
            if (!originId) return;
            try {
                await this.jumpToSentMessage({
                    id: originId,
                    channel_id: meta?.source_type === 'channel' ? Number(meta.source_id || 0) : null,
                    conversation_id: meta?.source_type === 'dm' ? Number(meta.source_id || 0) : null,
                    parent_id: null,
                });
            } catch (_) {
                this.showToast('Unable to navigate to origin message.', 'error');
            }
        },

        async openGlobalSearch() {
            this.searchFocused = true;
            if (this.allUsers.length === 0 && typeof this.loadEligibleUsers === 'function') {
                try {
                    await this.loadEligibleUsers();
                } catch (_) {
                    // Best-effort sender dropdown hydration
                }
            }
        },

        closeGlobalSearch() {
            this.searchFocused = false;
            this.searchActiveIndex = -1;
        },

        globalSearchSenders() {
            const map = new Map();
            const add = (u) => {
                if (!u || !u.id) return;
                const id = Number(u.id);
                if (!map.has(id)) {
                    map.set(id, { id, name: String(u.name || 'User') });
                }
            };
            if (this.currentUser) add(this.currentUser);
            (this.allUsers || []).forEach(add);
            (this.conversations || []).forEach((dm) => {
                if (dm.other_user) add(dm.other_user);
                if (Array.isArray(dm.participants)) dm.participants.forEach(add);
            });
            return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name));
        },

        hasStructuredOperatorsOnly() {
            return /(?:from|in|after|before|is):/i.test(this.globalSearchQuery);
        },

        globalMatchingChannels() {
            const q = this.globalSearchQuery.trim().replace(/^#/, '').toLowerCase();
            if (!q || this.hasStructuredOperatorsOnly() || this.searchScope !== 'all') return [];
            return (this.channels || []).filter((c) => String(c.name || '').toLowerCase().includes(q)).slice(0, 4);
        },

        globalMatchingConversations() {
            const q = this.globalSearchQuery.trim().replace(/^@/, '').toLowerCase();
            if (!q || this.hasStructuredOperatorsOnly() || this.searchScope !== 'all') return [];
            return (this.conversations || []).filter((d) => this.dmTitle(d).toLowerCase().includes(q)).slice(0, 4);
        },

        globalQuickJumpCount() {
            return this.globalMatchingChannels().length + this.globalMatchingConversations().length;
        },

        hasActiveSearchFilters() {
            return Boolean(
                this.searchScope !== 'all' ||
                this.searchFilters.fromUserId ||
                this.searchFilters.inTarget ||
                this.searchFilters.afterDate ||
                this.searchFilters.beforeDate
            );
        },

        resetSearchFilters(clearQuery = false) {
            if (clearQuery) {
                this.globalSearchQuery = '';
            }
            this.searchScope = 'all';
            this.searchFilters = {
                fromUserId: '',
                inTarget: '',
                afterDate: '',
                beforeDate: '',
            };
            this.searchActiveIndex = -1;
            if (this.globalSearchQuery.trim().length > 0) {
                this.runGlobalSearch({ page: 1 });
            } else {
                this.searchResults = [];
                this.searchTotal = 0;
                this.searchPage = 1;
                this.searchHasMore = false;
                this.searchError = '';
            }
        },

        onGlobalSearchInput() {
            this.searchFocused = true;
            this.searchActiveIndex = -1;
            if (this.searchDebounceTimer) {
                clearTimeout(this.searchDebounceTimer);
                this.searchDebounceTimer = null;
            }
            const hasInput = this.globalSearchQuery.trim().length > 0 || this.hasActiveSearchFilters();
            if (!hasInput) {
                this.searchRequestSeq++;
                this.searchResults = [];
                this.searchTotal = 0;
                this.searchPage = 1;
                this.searchHasMore = false;
                this.searchError = '';
                this.loadingSearch = false;
                return;
            }
            this.searchDebounceTimer = setTimeout(() => {
                this.searchDebounceTimer = null;
                this.runGlobalSearch({ page: 1 });
            }, 220);
        },

        async runGlobalSearch({ page = 1, append = false } = {}) {
            const q = String(this.globalSearchQuery || '').trim();
            if (!q && !this.hasActiveSearchFilters()) {
                this.searchResults = [];
                this.searchTotal = 0;
                this.searchPage = 1;
                this.searchHasMore = false;
                this.searchError = '';
                this.loadingSearch = false;
                return;
            }

            const seq = ++this.searchRequestSeq;
            this.loadingSearch = true;
            this.searchError = '';

            const params = new URLSearchParams();
            if (q) params.set('q', q);
            if (this.searchScope && this.searchScope !== 'all') params.set('scope', this.searchScope);
            if (this.searchFilters.fromUserId) params.set('from_user_id', String(this.searchFilters.fromUserId));
            if (this.searchFilters.inTarget) {
                const [inType, inId] = String(this.searchFilters.inTarget).split(':');
                if ((inType === 'channel' || inType === 'dm') && inId) {
                    params.set('in_type', inType);
                    params.set('in_id', inId);
                }
            }
            if (this.searchFilters.afterDate) params.set('after', this.searchFilters.afterDate);
            if (this.searchFilters.beforeDate) params.set('before', this.searchFilters.beforeDate);
            params.set('page', String(page));
            params.set('per_page', '15');

            try {
                const data = await this.fetchJson(`${baseUrl}/search?${params.toString()}`, {}, true);
                if (seq !== this.searchRequestSeq) return;
                const incoming = Array.isArray(data?.results) ? data.results : [];
                if (append) {
                    const existingIds = new Set(this.searchResults.map((r) => r.id));
                    this.searchResults = [...this.searchResults, ...incoming.filter((r) => !existingIds.has(r.id))];
                } else {
                    this.searchResults = incoming;
                }
                this.searchTotal = Number(data?.total ?? this.searchResults.length);
                this.searchPage = Number(data?.page ?? page);
                this.searchHasMore = Boolean(data?.has_more);
            } catch (err) {
                if (seq !== this.searchRequestSeq) return;
                this.searchError = err?.message || 'Unable to search messages.';
            } finally {
                if (seq === this.searchRequestSeq) {
                    this.loadingSearch = false;
                }
            }
        },

        async loadMoreSearchResults() {
            if (this.loadingSearch || !this.searchHasMore) return;
            await this.runGlobalSearch({ page: this.searchPage + 1, append: true });
        },

        navigableSearchItems() {
            const items = [];
            this.globalMatchingChannels().forEach((ch) => items.push({ kind: 'channel', item: ch }));
            this.globalMatchingConversations().forEach((dm) => items.push({ kind: 'dm', item: dm }));
            (this.searchResults || []).forEach((res) => items.push({ kind: 'message', item: res }));
            return items;
        },

        async handleGlobalSearchKeydown(event) {
            if (!event) return;
            const total = this.navigableSearchItems().length;

            if (event.key === 'ArrowDown') {
                if (typeof event.preventDefault === 'function') event.preventDefault();
                if (total > 0) {
                    this.searchFocused = true;
                    this.searchActiveIndex = (this.searchActiveIndex + 1) % total;
                }
                return;
            }
            if (event.key === 'ArrowUp') {
                if (typeof event.preventDefault === 'function') event.preventDefault();
                if (total > 0) {
                    this.searchFocused = true;
                    this.searchActiveIndex = this.searchActiveIndex <= 0 ? total - 1 : this.searchActiveIndex - 1;
                }
                return;
            }
            if (event.key === 'Escape') {
                if (typeof event.preventDefault === 'function') event.preventDefault();
                this.closeGlobalSearch();
                return;
            }
            if (event.key === 'Enter') {
                if (typeof event.preventDefault === 'function') event.preventDefault();
                const items = this.navigableSearchItems();
                if (this.searchActiveIndex >= 0 && items[this.searchActiveIndex]) {
                    const entry = items[this.searchActiveIndex];
                    if (entry.kind === 'channel') {
                        await this.selectChannel(entry.item);
                        this.closeGlobalSearch();
                    } else if (entry.kind === 'dm') {
                        await this.selectDm(entry.item);
                        this.closeGlobalSearch();
                    } else if (entry.kind === 'message') {
                        await this.openSearchResult(entry.item);
                    }
                    return;
                }
                if (this.searchDebounceTimer) {
                    clearTimeout(this.searchDebounceTimer);
                    this.searchDebounceTimer = null;
                }
                await this.runGlobalSearch({ page: 1 });
            }
        },

        async openSearchResult(res) {
            if (!res || !res.id) return;
            this.closeGlobalSearch();
            await this.jumpToSentMessage({
                id: res.id,
                parent_id: res.parent_id || null,
                channel_id: res.channel_id || null,
                conversation_id: res.conversation_id || null,
            });
        },

        formatSearchExcerpt(res) {
            if (!res) return '';
            return String(res.body || res.forward_metadata?.body || '').trim();
        },

        openAppShortcutsModal(msg) {
            if (!msg || !msg.id) return;
            this.activeMoreMenuId = null;
            this.activeAppsMenuId = null;
            this.activeReminderMenuId = null;
            this.appShortcutTargetMessage = msg;
            this.selectedAppActionId = null;
            this.appActionInput = '';
            this.appActionResult = '';
            this.appActionError = '';
            this.showAppShortcutsModal = true;
        },

        closeAppShortcutsModal() {
            this.showAppShortcutsModal = false;
            this.appShortcutTargetMessage = null;
            this.selectedAppActionId = null;
            this.appActionInput = '';
            this.appActionResult = '';
            this.appActionError = '';
        },

        async triggerAppShortcutFromMenu(msg, action) {
            if (!msg || !action) return;
            if (action.requires_input) {
                this.openAppShortcutsModal(msg);
                this.selectedAppActionId = action.id;
                return;
            }
            await this.executeAppShortcut(msg, action, '');
        },

        async executeAppShortcut(msg, action, input = '') {
            if (!msg || !msg.id || !action || !action.id || this.executingAppActionId !== null) return;
            this.executingAppActionId = action.id;
            this.appActionError = '';
            this.appActionResult = '';
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/apps/${encodeURIComponent(action.id)}`, {
                    method: 'POST',
                    body: JSON.stringify({
                        input: String(input || '').trim() || null,
                    }),
                });
                const summary = data?.result?.summary || `Ran ${action.label}`;
                this.appActionResult = summary;
                this.selectedAppActionId = null;
                this.appActionInput = '';
                this.showToast(summary);
                return data;
            } catch (err) {
                this.appActionError = err?.message || 'Unable to run app shortcut.';
                return null;
            } finally {
                this.executingAppActionId = null;
            }
        },

        toggleMessageReactionPicker(msg) {
            if (!msg) return;
            this.activeMoreMenuId = null;
            if (this.activeReactionPickerId === msg.id) {
                this.closeReactionPicker();
            } else {
                this.activeReactionPickerId = msg.id;
                this.showFullReactionPicker = false;
            }
        },

        openReactionPicker(msg) {
            if (!msg) return;
            this.activeMoreMenuId = null;
            this.activeReactionPickerId = msg.id;
            this.showFullReactionPicker = false;
        },

        closeReactionPicker() {
            this.activeReactionPickerId = null;
            this.showFullReactionPicker = false;
        },

        toggleMoreMenu(msg) {
            if (!msg) return;
            this.closeReactionPicker();
            this.activeReminderMenuId = null;
            this.activeMoreMenuId = this.activeMoreMenuId === msg.id ? null : msg.id;
        },

        isMessageSaved(msg) {
            if (!msg || !msg.id) return false;
            return Boolean(msg.is_saved) || this.savedMessageIds.includes(Number(msg.id));
        },

        async openSavedView() {
            await this.flushActiveDraft();
            this.viewingSaved = true;
            this.viewingDrafts = false;
            this.composingNew = false;
            this.showDetailsDrawer = false;
            this.sidebarOpen = false;
            this.loadingSaved = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/saved`);
                this.savedItems = Array.isArray(data?.saved) ? data.saved : [];
                this.savedMessageIds = this.savedItems.map((m) => Number(m.id));
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.loadingSaved = false;
            }
        },

        async toggleSaveMessage(msg) {
            if (!msg || !msg.id) return;
            const msgId = Number(msg.id);
            const wasSaved = this.isMessageSaved(msg);
            const nextSaved = !wasSaved;

            // Optimistic update
            const prevIds = [...this.savedMessageIds];
            const prevSavedItems = [...this.savedItems];
            if (nextSaved) {
                if (!this.savedMessageIds.includes(msgId)) {
                    this.savedMessageIds = [msgId, ...this.savedMessageIds];
                }
            } else {
                this.savedMessageIds = this.savedMessageIds.filter((id) => id !== msgId);
                this.savedItems = this.savedItems.filter((item) => Number(item.id) !== msgId);
            }
            this.applySavedFlagToMessage(msgId, nextSaved);

            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msgId}/save`, { method: 'POST' });
                const serverSaved = typeof data?.saved === 'boolean' ? data.saved : nextSaved;
                this.applySavedFlagToMessage(msgId, serverSaved);
                if (serverSaved && !this.savedMessageIds.includes(msgId)) {
                    this.savedMessageIds = [msgId, ...this.savedMessageIds];
                } else if (!serverSaved) {
                    this.savedMessageIds = this.savedMessageIds.filter((id) => id !== msgId);
                    this.savedItems = this.savedItems.filter((item) => Number(item.id) !== msgId);
                }
                this.showToast(serverSaved ? 'Added to saved items' : 'Removed from saved items');
            } catch (_) {
                this.savedMessageIds = prevIds;
                this.savedItems = prevSavedItems;
                this.applySavedFlagToMessage(msgId, wasSaved);
            }
        },

        applySavedFlagToMessage(messageId, saved) {
            this.messages = this.messages.map((m) => (m.id === messageId ? { ...m, is_saved: saved } : m));
            this.pinnedItems = this.pinnedItems.map((p) => (p.id === messageId ? { ...p, is_saved: saved } : p));
            this.sentMessages = this.sentMessages.map((sm) => (sm.id === messageId ? { ...sm, is_saved: saved } : sm));
            if (this.activeThreadParent?.id === messageId) {
                this.activeThreadParent = { ...this.activeThreadParent, is_saved: saved };
            }
            this.threadReplies = this.threadReplies.map((r) => (r.id === messageId ? { ...r, is_saved: saved } : r));
        },

        async markMessageUnread(msg) {
            if (!msg || !msg.id) return;
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/unread`, { method: 'POST' });
                const count = Math.max(1, Number(data?.unread_count ?? 1));
                const anchorId = Number(data?.unread_from_message_id ?? msg.id);
                this.unreadFromMessageId = anchorId;

                if (msg.channel_id) {
                    this.channels = this.channels.map((c) => (c.id === msg.channel_id ? { ...c, unread_count: count } : c));
                    if (this.activeType === 'channel' && this.activeId === msg.channel_id && this.activeItem) {
                        this.activeItem = { ...this.activeItem, unread_count: count };
                    }
                } else if (msg.conversation_id) {
                    this.conversations = this.conversations.map((d) => (d.id === msg.conversation_id ? { ...d, unread_count: count } : d));
                    if (this.activeType === 'dm' && this.activeId === msg.conversation_id && this.activeItem) {
                        this.activeItem = { ...this.activeItem, unread_count: count };
                    }
                }
                this.showToast('Marked unread from here');
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        reminderPresets() {
            const now = new Date();
            const fmtTime = (d) => d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            const in20 = new Date(now.getTime() + 20 * 60 * 1000);
            const in1h = new Date(now.getTime() + 60 * 60 * 1000);
            const in3h = new Date(now.getTime() + 3 * 60 * 60 * 1000);

            const tomorrow = new Date(now);
            tomorrow.setDate(now.getDate() + 1);
            tomorrow.setHours(9, 0, 0, 0);

            const nextWeek = new Date(now);
            const diff = (8 - nextWeek.getDay()) % 7 || 7;
            nextWeek.setDate(nextWeek.getDate() + diff);
            nextWeek.setHours(9, 0, 0, 0);

            return [
                { label: `In 20 minutes (${fmtTime(in20)})`, iso: in20.toISOString() },
                { label: `In 1 hour (${fmtTime(in1h)})`, iso: in1h.toISOString() },
                { label: `In 3 hours (${fmtTime(in3h)})`, iso: in3h.toISOString() },
                { label: 'Tomorrow at 9:00 AM', iso: tomorrow.toISOString() },
                { label: 'Next Monday at 9:00 AM', iso: nextWeek.toISOString() },
            ];
        },

        openCustomReminderModal(msg) {
            if (!msg) return;
            this.remindingMessage = msg;
            this.customReminderError = '';
            this.customReminderAt = this.formatIsoForDateTimeLocal(null);
            this.showReminderModal = true;
        },

        closeCustomReminderModal() {
            this.showReminderModal = false;
            this.remindingMessage = null;
            this.customReminderError = '';
        },

        async submitCustomReminderModal() {
            if (!this.remindingMessage) return;
            const parsed = this.parseLocalDateTimeToIso(this.customReminderAt);
            if (parsed.error) {
                this.customReminderError = parsed.error;
                return;
            }
            const targetMsg = this.remindingMessage;
            const ok = await this.createReminder(targetMsg, parsed.iso);
            if (ok) {
                this.closeCustomReminderModal();
            }
        },

        async createReminder(msg, iso) {
            if (!msg || !msg.id || !iso || this.savingReminder) return false;
            const parsed = new Date(iso);
            if (Number.isNaN(parsed.getTime()) || parsed.getTime() <= Date.now()) {
                this.customReminderError = 'Reminder time must be in the future.';
                this.showToast('Reminder time must be in the future.', 'error');
                return false;
            }
            const normalizedIso = parsed.toISOString();
            this.savingReminder = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/reminders`, {
                    method: 'POST',
                    body: JSON.stringify({
                        remind_at: normalizedIso,
                        ...(this.localIanaTimezone() ? { timezone: this.localIanaTimezone() } : {}),
                    }),
                });
                if (data?.reminder) {
                    this.reminders = [...this.reminders.filter((r) => r.id !== data.reminder.id), data.reminder];
                }
                this.showToast(`Reminder set for ${this.formatScheduledDateTime(normalizedIso)}`);
                return true;
            } catch (err) {
                this.customReminderError = err?.message || 'Failed to set reminder.';
                return false;
            } finally {
                this.savingReminder = false;
            }
        },

        syncDueReminderToasts() {
            for (const rem of (this.dueReminders || [])) {
                if (rem?.id && !this.deliveredReminderIds.has(rem.id)) {
                    this.deliveredReminderIds.add(rem.id);
                    this.showToast(`Reminder: ${rem.sender_name || 'Message'} — ${String(rem.message_body || '').slice(0, 60)}`);
                }
            }
        },

        async dismissReminder(rem) {
            if (!rem || !rem.id) return;
            const prev = [...this.dueReminders];
            this.dueReminders = this.dueReminders.filter((r) => r.id !== rem.id);
            try {
                await this.fetchJson(`${baseUrl}/reminders/${rem.id}/dismiss`, { method: 'POST' });
            } catch (_) {
                this.dueReminders = prev;
            }
        },

        async jumpToReminderMessage(rem) {
            if (!rem) return;
            await this.jumpToSentMessage({
                id: rem.message_id,
                parent_id: rem.parent_id || null,
                channel_id: rem.channel_id || null,
                conversation_id: rem.conversation_id || null,
            });
        },

        async toggleThreadSubscription(msg) {
            if (!msg || !msg.id) return;
            const targetId = Number(msg.parent_id || msg.id);
            const prev = Boolean(msg.thread_subscribed);
            const next = !prev;

            this.applyThreadSubscriptionFlag(targetId, next);
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${targetId}/thread-subscription`, {
                    method: 'POST',
                    body: JSON.stringify({ subscribed: next }),
                });
                const saved = typeof data?.subscribed === 'boolean' ? data.subscribed : next;
                this.applyThreadSubscriptionFlag(targetId, saved);
                this.showToast(saved ? 'Notifications turned on for replies' : 'Reply notifications turned off');
            } catch (_) {
                this.applyThreadSubscriptionFlag(targetId, prev);
            }
        },

        applyThreadSubscriptionFlag(targetId, subscribed) {
            this.messages = this.messages.map((m) => (m.id === targetId ? { ...m, thread_subscribed: subscribed } : m));
            this.pinnedItems = this.pinnedItems.map((p) => (p.id === targetId ? { ...p, thread_subscribed: subscribed } : p));
            if (this.activeThreadParent?.id === targetId) {
                this.activeThreadParent = { ...this.activeThreadParent, thread_subscribed: subscribed };
            }
        },

        messageDeepLinkUrl(msg) {
            if (!msg || !msg.id) return '';
            const origin = typeof window !== 'undefined' && window.location?.origin && window.location.origin !== 'null'
                ? window.location.origin
                : '';
            const pathname = typeof window !== 'undefined' && window.location?.pathname
                ? window.location.pathname
                : baseUrl;
            const base = origin ? `${origin}${pathname}` : pathname;
            const params = new URLSearchParams();
            if (msg.channel_id) {
                params.set('channel', String(msg.channel_id));
            } else if (msg.conversation_id) {
                params.set('dm', String(msg.conversation_id));
            }
            params.set('message', String(msg.id));
            return `${base}?${params.toString()}#relay-msg-${msg.id}`;
        },

        async copyTextToClipboard(text) {
            if (typeof navigator !== 'undefined' && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                try {
                    await navigator.clipboard.writeText(text);
                    return true;
                } catch (_) {
                    // Fall through to execCommand fallback
                }
            }
            if (typeof document !== 'undefined' && typeof document.createElement === 'function' && document.body) {
                try {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    ta.setAttribute('readonly', '');
                    ta.style.position = 'fixed';
                    ta.style.opacity = '0';
                    document.body.appendChild(ta);
                    ta.select();
                    const copied = typeof document.execCommand === 'function' ? document.execCommand('copy') : false;
                    document.body.removeChild(ta);
                    return Boolean(copied);
                } catch (_) {
                    return false;
                }
            }
            return false;
        },

        async copyMessageLink(msg) {
            if (!msg || !msg.id) return;
            const url = this.messageDeepLinkUrl(msg);
            const copied = await this.copyTextToClipboard(url);
            if (copied) {
                this.showToast('Message link copied');
            } else {
                this.showToast('Unable to access clipboard — link: ' + url, 'error');
            }
        },

        isTypingInEditableTarget(event) {
            const checkEl = (el) => {
                if (!el || typeof el !== 'object') return false;
                const tag = String(el.tagName || '').toUpperCase();
                if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
                if (el.isContentEditable) return true;
                return false;
            };
            if (checkEl(event?.target)) return true;
            if (typeof document !== 'undefined' && checkEl(document.activeElement)) return true;
            return false;
        },

        hasOpenOverlayOrModal() {
            return Boolean(
                this.showSettingsModal ||
                this.showProfileModal ||
                this.showStatusModal ||
                this.showInviteModal ||
                this.showChannelModal ||
                this.showCustomScheduleModal ||
                this.showBrowseChannelsModal ||
                this.showLeaveChannelModal ||
                this.showChannelMembersModal ||
                this.showGroupMembersModal ||
                this.showForwardModal ||
                this.showReminderModal ||
                this.showCodeChannelModal ||
                this.showAppShortcutsModal ||
                this.showDeleteMessageModal ||
                this.showDetailsDrawer ||
                this.searchFocused ||
                this.showMentionPicker ||
                this.showEmojiPicker
            );
        },

        getShortcutTargetMessage() {
            const targetId = this.activeMoreMenuId || this.activeReactionPickerId || (() => {
                if (typeof document !== 'undefined' && document.activeElement && typeof document.activeElement.closest === 'function') {
                    const row = document.activeElement.closest('[data-message-id]');
                    if (row) return Number(row.getAttribute('data-message-id'));
                }
                return this.focusedMessageId || this.hoveredMessageId || null;
            })();

            if (!targetId) return null;
            return this.messages.find((m) => m.id === targetId)
                || this.threadReplies.find((r) => r.id === targetId)
                || null;
        },

        handleGlobalKeydown(event) {
            if (!event || !event.key) return;
            const keyLower = String(event.key).toLowerCase();

            // Cmd/Ctrl+K focuses Global Search (unless another blocking modal is open)
            if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && keyLower === 'k') {
                const anyNonSearchModal = Boolean(
                    this.showSettingsModal ||
                    this.showProfileModal ||
                    this.showStatusModal ||
                    this.showInviteModal ||
                    this.showChannelModal ||
                    this.showCustomScheduleModal ||
                    this.showBrowseChannelsModal ||
                    this.showLeaveChannelModal ||
                    this.showChannelMembersModal ||
                    this.showGroupMembersModal ||
                    this.showForwardModal ||
                    this.showReminderModal ||
                    this.showCodeChannelModal ||
                    this.showAppShortcutsModal ||
                    this.showDeleteMessageModal ||
                    this.showDetailsDrawer
                );
                if (!anyNonSearchModal) {
                    if (typeof event.preventDefault === 'function') event.preventDefault();
                    this.openGlobalSearch();
                    this.$nextTick(() => this.$refs.globalSearchInput?.focus?.());
                }
                return;
            }

            if (this.isTypingInEditableTarget(event)) return;
            if (this.hasOpenOverlayOrModal()) return;
            if (this.editingMessageId !== null || this.editingScheduledId !== null) return;

            const isSaveCombo = (event.ctrlKey || event.metaKey) && event.shiftKey && keyLower === 's';
            const isPlainU = !event.ctrlKey && !event.metaKey && !event.altKey && keyLower === 'u';
            const isPlainL = !event.ctrlKey && !event.metaKey && !event.altKey && keyLower === 'l';

            if (!isSaveCombo && !isPlainU && !isPlainL) return;

            const target = this.getShortcutTargetMessage();
            if (!target) return;

            if (typeof event.preventDefault === 'function') {
                event.preventDefault();
            }
            this.activeMoreMenuId = null;
            this.activeReminderMenuId = null;

            if (isSaveCombo) {
                this.toggleSaveMessage(target);
            } else if (isPlainU) {
                this.markMessageUnread(target);
            } else if (isPlainL) {
                this.copyMessageLink(target);
            }
        },

        resolveInitialDeepLink() {
            if (initial?.deep_link_error) {
                this.showToast(initial.deep_link_error, 'error');
                return false;
            }

            let target = initial?.deep_link || null;
            if (!target && typeof window !== 'undefined' && window.location) {
                const params = new URLSearchParams(window.location.search || '');
                const msgParam = Number(params.get('message') || 0);
                const hashMatch = String(window.location.hash || '').match(/^#relay-msg-(\d+)$/);
                const messageId = msgParam > 0 ? msgParam : (hashMatch ? Number(hashMatch[1]) : 0);
                if (messageId > 0) {
                    const channelId = Number(params.get('channel') || 0) || null;
                    const dmId = Number(params.get('dm') || 0) || null;
                    target = { message_id: messageId, parent_id: null, channel_id: channelId, conversation_id: dmId };
                }
            }

            if (!target || !target.message_id) return false;

            const type = target.channel_id ? 'channel' : (target.conversation_id ? 'dm' : null);
            const targetObj = type === 'channel'
                ? (this.channels.find((c) => c.id === target.channel_id) || this.browsableChannels.find((c) => c.id === target.channel_id))
                : (type === 'dm' ? this.conversations.find((d) => d.id === target.conversation_id) : null);

            if (!type || !targetObj) {
                this.showToast('Linked message could not be found or is inaccessible.', 'error');
                return false;
            }

            this.jumpToSentMessage({
                id: target.message_id,
                parent_id: target.parent_id || null,
                channel_id: target.channel_id || null,
                conversation_id: target.conversation_id || null,
            });
            return true;
        },

        isReactionPending(messageId, emoji) {
            return Boolean(this.pendingReactionKeys[`${messageId}:${emoji}`]);
        },

        reactionPillAriaLabel(r) {
            const count = Number(r?.count || 0);
            const unit = count === 1 ? 'reaction' : 'reactions';
            return `${r?.emoji || ''} ${count} ${unit}${r?.reacted ? ', active' : ''}`;
        },

        normalizeReactionsForViewer(reactions) {
            const viewerId = Number(this.currentUser?.id || 0);
            return (Array.isArray(reactions) ? reactions : []).map((r) => {
                const userIds = Array.isArray(r.user_ids) ? r.user_ids.map((id) => Number(id)) : [];
                return {
                    emoji: String(r.emoji || ''),
                    count: Number(r.count ?? userIds.length),
                    user_ids: userIds,
                    reacted: viewerId > 0 && userIds.length > 0 ? userIds.includes(viewerId) : Boolean(r.reacted),
                };
            }).filter((r) => r.emoji && r.count > 0);
        },

        computeOptimisticReactions(currentReactions, emoji) {
            const viewerId = Number(this.currentUser?.id || 0);
            const list = (Array.isArray(currentReactions) ? currentReactions : []).map((r) => ({
                ...r,
                user_ids: Array.isArray(r.user_ids) ? [...r.user_ids] : [],
            }));
            const idx = list.findIndex((r) => r.emoji === emoji);

            if (idx === -1) {
                list.push({
                    emoji,
                    count: 1,
                    user_ids: viewerId > 0 ? [viewerId] : [],
                    reacted: true,
                });
                return list;
            }

            const target = list[idx];
            if (target.reacted) {
                const nextCount = Math.max(0, Number(target.count || 0) - 1);
                if (nextCount === 0) {
                    list.splice(idx, 1);
                } else {
                    list[idx] = {
                        ...target,
                        count: nextCount,
                        user_ids: viewerId > 0 ? target.user_ids.filter((id) => id !== viewerId) : target.user_ids,
                        reacted: false,
                    };
                }
            } else {
                const nextUserIds = viewerId > 0 && !target.user_ids.includes(viewerId)
                    ? [...target.user_ids, viewerId]
                    : target.user_ids;
                list[idx] = {
                    ...target,
                    count: Number(target.count || 0) + 1,
                    user_ids: nextUserIds,
                    reacted: true,
                };
            }

            return list;
        },

        applyMessageReactions(messageId, reactions) {
            const normalized = this.normalizeReactionsForViewer(reactions);
            this.messages = this.messages.map((m) => (m.id === messageId ? { ...m, reactions: normalized } : m));
            this.pinnedItems = this.pinnedItems.map((p) => (p.id === messageId ? { ...p, reactions: normalized } : p));
            this.sentMessages = this.sentMessages.map((sm) => (sm.id === messageId ? { ...sm, reactions: normalized } : sm));
            if (this.activeThreadParent?.id === messageId) {
                this.activeThreadParent = { ...this.activeThreadParent, reactions: normalized };
            }
            this.threadReplies = this.threadReplies.map((r) => (r.id === messageId ? { ...r, reactions: normalized } : r));
        },

        async toggleReaction(msg, rawEmoji) {
            const emoji = String(rawEmoji || '').trim();
            if (!msg || !msg.id || !emoji) return;
            const key = `${msg.id}:${emoji}`;
            if (this.pendingReactionKeys[key]) return;

            const snapshot = JSON.parse(JSON.stringify(Array.isArray(msg.reactions) ? msg.reactions : []));
            const optimistic = this.computeOptimisticReactions(snapshot, emoji);

            this.pendingReactionKeys = { ...this.pendingReactionKeys, [key]: true };
            this.applyMessageReactions(msg.id, optimistic);

            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/reactions`, {
                    method: 'POST',
                    body: JSON.stringify({ emoji }),
                });
                if (Array.isArray(data?.reactions)) {
                    this.applyMessageReactions(msg.id, data.reactions);
                }
            } catch (_) {
                this.applyMessageReactions(msg.id, snapshot);
            } finally {
                const nextPending = { ...this.pendingReactionKeys };
                delete nextPending[key];
                this.pendingReactionKeys = nextPending;
            }
        },

        handleIncomingReactionUpdate(messageId, reactions) {
            if (!messageId || !Array.isArray(reactions)) return;
            const hasPending = Object.keys(this.pendingReactionKeys).some((k) => k.startsWith(`${messageId}:`));
            if (hasPending) return;
            this.applyMessageReactions(messageId, reactions);
        },

        replyToMessage(msg) {
            if (!msg) return;
            this.closeReactionPicker();
            this.activeMoreMenuId = null;
            if (this.activeType === 'channel' && this.activeItem && !this.activeItem.can_post) {
                this.showToast('This channel is read-only.', 'error');
                return;
            }
            this.replyingToMessage = msg;
            this.$nextTick(() => {
                if (this.$refs?.composerInput && typeof this.$refs.composerInput.focus === 'function') {
                    this.$refs.composerInput.focus();
                }
            });
        },

        cancelReplyToMessage() {
            this.replyingToMessage = null;
        },

        composeBodyWithReply(rawBody) {
            if (!this.replyingToMessage) return rawBody;
            const senderName = this.replyingToMessage.sender?.name || 'User';
            const snippet = String(this.replyingToMessage.body || '').replace(/\s+/g, ' ').trim().slice(0, 140);
            return `> **${senderName}**: ${snippet}\n\n${rawBody}`;
        },

        applyParentThreadSummary(parentId, summary) {
            if (!parentId || !summary) return;
            const patch = {
                reply_count: Number(summary.reply_count ?? 0),
                reply_participants: Array.isArray(summary.reply_participants) ? summary.reply_participants : [],
                last_reply_at: summary.last_reply_at ?? null,
            };
            this.messages = this.messages.map((m) => (m.id === parentId ? { ...m, ...patch } : m));
            this.pinnedItems = this.pinnedItems.map((p) => (p.id === parentId ? { ...p, ...patch } : p));
            if (this.activeThreadParent?.id === parentId) {
                this.activeThreadParent = { ...this.activeThreadParent, ...patch };
            }
        },

        isThreadNearBottom() {
            const el = this.$refs?.threadFeed;
            if (!el) return true;
            const remaining = (el.scrollHeight || 0) - ((el.scrollTop || 0) + (el.clientHeight || 0));
            return remaining < 80;
        },

        scrollThreadToBottom() {
            this.$nextTick(() => {
                const el = this.$refs?.threadFeed;
                if (el) {
                    el.scrollTop = el.scrollHeight;
                }
            });
        },

        async openThread(msg) {
            if (!msg || !msg.id) return;
            this.closeReactionPicker();
            this.activeMoreMenuId = null;

            const seq = ++this.threadRequestSeq;
            const isSameParent = this.activeThreadParent?.id === msg.id;
            this.activeThreadParent = { ...msg };
            if (!isSameParent) {
                this.threadReplies = [];
                this.threadHasMoreOlder = false;
                this.threadDraft = '';
            }
            this.loadingThread = true;
            this.threadError = '';

            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/replies`, {}, true);
                if (seq !== this.threadRequestSeq || this.activeThreadParent?.id !== msg.id) return;

                if (data?.parent) {
                    this.activeThreadParent = data.parent;
                    this.applyParentThreadSummary(msg.id, data.parent);
                }
                this.threadReplies = Array.isArray(data?.replies) ? data.replies : [];
                this.threadHasMoreOlder = Boolean(data?.has_more_older);
                this.threadCanPost = typeof data?.can_post === 'boolean' ? data.can_post : true;
                this.scrollThreadToBottom();
                this.$nextTick(() => {
                    this.$refs?.threadComposerInput?.focus?.();
                });
            } catch (err) {
                if (seq !== this.threadRequestSeq || this.activeThreadParent?.id !== msg.id) return;
                this.threadError = err?.message || 'Failed to load thread replies.';
            } finally {
                if (seq === this.threadRequestSeq) {
                    this.loadingThread = false;
                }
            }
        },

        closeThread() {
            this.threadRequestSeq++;
            this.activeThreadParent = null;
            this.threadReplies = [];
            this.loadingThread = false;
            this.loadingOlderThreadReplies = false;
            this.threadHasMoreOlder = false;
            this.threadCanPost = true;
            this.threadError = '';
            this.threadDraft = '';
            this.sendingThreadReply = false;
        },

        async loadOlderThreadReplies() {
            if (!this.activeThreadParent || !this.threadHasMoreOlder || this.loadingOlderThreadReplies || this.threadReplies.length === 0) return;
            const parentId = this.activeThreadParent.id;
            const beforeId = this.threadReplies[0].id;
            const seq = this.threadRequestSeq;
            const feedEl = this.$refs?.threadFeed;
            const prevScrollHeight = feedEl?.scrollHeight || 0;
            const prevScrollTop = feedEl?.scrollTop || 0;

            this.loadingOlderThreadReplies = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${parentId}/replies?before_id=${encodeURIComponent(beforeId)}`);
                if (seq !== this.threadRequestSeq || this.activeThreadParent?.id !== parentId) return;

                const older = Array.isArray(data?.replies) ? data.replies : [];
                const existingIds = new Set(this.threadReplies.map((r) => r.id));
                this.threadReplies = [...older.filter((r) => !existingIds.has(r.id)), ...this.threadReplies];
                this.threadHasMoreOlder = Boolean(data?.has_more_older);

                this.$nextTick(() => {
                    if (feedEl) {
                        const delta = (feedEl.scrollHeight || 0) - prevScrollHeight;
                        feedEl.scrollTop = prevScrollTop + delta;
                    }
                });
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.loadingOlderThreadReplies = false;
            }
        },

        async sendThreadReply() {
            const body = this.threadDraft.trim();
            if (!body || !this.activeThreadParent || this.sendingThreadReply || !this.threadCanPost) return;

            const parentId = this.activeThreadParent.id;
            this.sendingThreadReply = true;

            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${parentId}/replies`, {
                    method: 'POST',
                    body: JSON.stringify({ body }),
                });

                if (data?.reply) {
                    if (this.activeThreadParent?.id === parentId && !this.threadReplies.some((r) => r.id === data.reply.id)) {
                        this.threadReplies = [...this.threadReplies, data.reply];
                        this.scrollThreadToBottom();
                    }
                    this.sentMessages = [data.reply, ...this.sentMessages.filter((sm) => sm.id !== data.reply.id)].slice(0, 50);
                }
                if (data?.parent_summary) {
                    this.applyParentThreadSummary(parentId, data.parent_summary);
                }
                this.threadDraft = '';
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.sendingThreadReply = false;
            }
        },

        handleIncomingThreadReply(event) {
            if (!event || !event.parent_id) return;
            const parentId = Number(event.parent_id);

            this.applyParentThreadSummary(parentId, {
                reply_count: event.reply_count,
                reply_participants: event.reply_participants,
                last_reply_at: event.last_reply_at,
            });

            if (this.activeThreadParent?.id === parentId && event.reply) {
                if (!this.threadReplies.some((r) => r.id === event.reply.id)) {
                    const shouldScroll = this.isThreadNearBottom();
                    this.threadReplies = [...this.threadReplies, event.reply];
                    if (shouldScroll) {
                        this.scrollThreadToBottom();
                    }
                }
            }

            if (event.reply?.sender_id !== this.currentUser?.id) {
                const parent = this.messages.find((m) => m.id === parentId) || this.activeThreadParent;
                if (parent?.thread_subscribed) {
                    const senderName = event.reply?.sender?.name || 'Someone';
                    this.showToast(`New thread reply from ${senderName}`);
                }
            }
        },

        async silentRefreshThreadReplies() {
            if (!this.activeThreadParent || this.loadingThread) return;
            const parentId = this.activeThreadParent.id;
            const seq = this.threadRequestSeq;
            const lastId = this.threadReplies.length > 0 ? this.threadReplies[this.threadReplies.length - 1].id : 0;
            const url = lastId > 0
                ? `${baseUrl}/messages/${parentId}/replies?after_id=${encodeURIComponent(lastId)}`
                : `${baseUrl}/messages/${parentId}/replies`;

            try {
                const data = await this.fetchJson(url, {}, true);
                if (seq !== this.threadRequestSeq || this.activeThreadParent?.id !== parentId) return;

                if (data?.parent) {
                    this.applyParentThreadSummary(parentId, data.parent);
                }
                const incoming = Array.isArray(data?.replies) ? data.replies : [];
                if (incoming.length > 0) {
                    const existingIds = new Set(this.threadReplies.map((r) => r.id));
                    const fresh = incoming.filter((r) => !existingIds.has(r.id));
                    if (fresh.length > 0) {
                        const shouldScroll = this.isThreadNearBottom();
                        this.threadReplies = [...this.threadReplies, ...fresh];
                        if (shouldScroll) {
                            this.scrollThreadToBottom();
                        }
                    }
                }
            } catch (_) {
                // Ignore transient polling errors
            }
        },

        openForwardModal(msg) {
            if (!msg) return;
            this.closeReactionPicker();
            this.activeMoreMenuId = null;
            this.forwardingMessage = msg;
            this.selectedForwardTarget = null;
            this.forwardNote = '';
            this.forwardTargetQuery = '';
            this.forwardError = '';
            this.showForwardModal = true;
        },

        closeForwardModal() {
            this.showForwardModal = false;
            this.forwardingMessage = null;
            this.selectedForwardTarget = null;
            this.forwardNote = '';
            this.forwardTargetQuery = '';
            this.forwardError = '';
        },

        forwardPreviewAuthorId() {
            return this.forwardingMessage?.forward_metadata?.sender_id || this.forwardingMessage?.sender_id || 1;
        },

        forwardPreviewAuthorName() {
            return this.forwardingMessage?.forward_metadata?.sender_name || this.forwardingMessage?.sender?.name || 'User';
        },

        forwardPreviewAuthorInitials() {
            return this.forwardingMessage?.forward_metadata?.sender_initials || this.forwardingMessage?.sender?.initials || '?';
        },

        forwardPreviewTimestamp() {
            return this.forwardingMessage?.forward_metadata?.original_created_at || this.forwardingMessage?.created_at || '';
        },

        forwardPreviewBody() {
            if (!this.forwardingMessage) return '';
            if (this.forwardingMessage.body) return this.forwardingMessage.body;
            return this.forwardingMessage.forward_metadata?.body || '';
        },

        forwardPreviewAttachments() {
            const fmAtt = this.forwardingMessage?.forward_metadata?.attachments;
            const msgAtt = this.forwardingMessage?.attachments;
            if (Array.isArray(msgAtt) && msgAtt.length > 0) return msgAtt;
            return Array.isArray(fmAtt) ? fmAtt : [];
        },

        forwardTargets() {
            const q = this.forwardTargetQuery.trim().toLowerCase();
            const targets = [];
            (this.channels || []).forEach((ch) => {
                if (!ch.can_post || ch.is_archived) return;
                const label = `# ${ch.name}`;
                if (!q || label.toLowerCase().includes(q)) {
                    targets.push({
                        type: 'channel',
                        id: ch.id,
                        label,
                        kindLabel: ch.visibility === 'private' ? 'Private channel' : 'Channel',
                    });
                }
            });
            (this.conversations || []).forEach((dm) => {
                const label = this.dmTitle(dm);
                if (!q || label.toLowerCase().includes(q)) {
                    targets.push({
                        type: 'dm',
                        id: dm.id,
                        label,
                        kindLabel: dm.is_group ? `Group · ${dm.participant_count} members` : 'Direct Message',
                    });
                }
            });
            return targets;
        },

        async submitForwardMessage(target) {
            if (!target || !this.forwardingMessage || this.forwardingBusy) return;
            this.forwardingBusy = true;
            this.forwardError = '';

            const payload = {
                note: this.forwardNote.trim() || null,
                channel_id: target.type === 'channel' ? target.id : null,
                conversation_id: target.type === 'dm' ? target.id : null,
            };

            try {
                const data = await this.fetchJson(`${baseUrl}/messages/${this.forwardingMessage.id}/forward`, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                }, true);

                if (data?.message) {
                    const isCurrent = !this.composingNew && !this.viewingDrafts && this.activeType === target.type && this.activeId === target.id;
                    if (isCurrent && !this.hasMoreNewer && !this.messages.some((m) => m.id === data.message.id)) {
                        this.messages.push(data.message);
                        this.scrollToBottom();
                    }
                    if (target.type === 'dm') {
                        const dm = this.conversations.find((c) => c.id === target.id);
                        if (dm) {
                            dm.last_message = {
                                body: data.message.body || (data.message.forward_metadata?.body || 'Forwarded message'),
                                sender_id: data.message.sender_id,
                                created_at: data.message.created_at,
                            };
                            dm.last_message_at = data.message.created_at;
                        }
                    }
                    this.sentMessages = [data.message, ...this.sentMessages.filter((sm) => sm.id !== data.message.id)].slice(0, 50);
                }
                this.closeForwardModal();
                this.showToast(`Forwarded to ${target.label}`);
            } catch (err) {
                const msg = err?.message || 'Unable to forward message to this conversation.';
                this.forwardError = msg;
                this.showToast(msg, 'error');
            } finally {
                this.forwardingBusy = false;
            }
        },

        autoResize(el) {
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 144) + 'px';
        },

        initEcho() {
            if (!broadcastConfig.enabled || !reverbKey || typeof Echo === 'undefined' || typeof Pusher === 'undefined') {
                return;
            }

            const useTLS = (reverbScheme || 'https') === 'https';
            if (window.location.protocol === 'https:' && !useTLS) {
                console.warn('[Relay] Page is HTTPS but REVERB_SCHEME is http; skipping ws:// WebSocket and using live sync.');
                return;
            }

            try {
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
            } catch (err) {
                console.warn('[Relay] Echo initialization failed, using live sync:', err);
                this.echo = null;
                this.echoConnected = false;
            }
        },

        startLiveSync() {
            if (this.liveSyncInterval) {
                clearInterval(this.liveSyncInterval);
            }
            this.liveSyncInterval = setInterval(async () => {
                if (document.hidden) return;

                const scheduledEpochBefore = this.scheduledSyncEpoch;
                try {
                    const data = await this.fetchJson(`${baseUrl}/bootstrap`, {}, true);
                    const scheduledDispatched = this.mergeBootstrap(data, scheduledEpochBefore);

                    if ((!this.echoConnected || scheduledDispatched) && !this.composingNew && this.activeItem && !this.hasMoreNewer) {
                        await this.silentRefreshActiveMessages();
                    }
                    if (!this.echoConnected && !this.composingNew && this.activeThreadParent) {
                        await this.silentRefreshThreadReplies();
                    }
                } catch (_) {
                    // Ignore transient polling errors
                }
            }, 3000);
        },

        startPresenceHeartbeat() {
            const intervalMs = Math.max(10, Number(presenceConfig?.heartbeat_interval_seconds || 25)) * 1000;
            if (this.heartbeatInterval) {
                clearInterval(this.heartbeatInterval);
            }

            this._boundMarkInteraction = () => {
                this.lastInteractionAt = Date.now();
            };
            this._boundVisibilityChange = () => {
                if (!document.hidden) {
                    this.lastInteractionAt = Date.now();
                    this.sendPresenceHeartbeat(true);
                }
            };
            this._boundPageHide = () => {
                this.flushActiveDraftOnUnload();
                this.markPresenceOffline();
            };

            ['mousemove', 'keydown', 'mousedown', 'touchstart'].forEach((evt) => {
                window.addEventListener(evt, this._boundMarkInteraction, { passive: true });
            });

            document.addEventListener('visibilitychange', this._boundVisibilityChange);
            window.addEventListener('pagehide', this._boundPageHide);

            this.heartbeatInterval = setInterval(() => {
                if (document.hidden) return;
                const isRecentlyActive = (Date.now() - this.lastInteractionAt) < 120000;
                this.sendPresenceHeartbeat(isRecentlyActive);
            }, intervalMs);
        },

        async sendPresenceHeartbeat(active = true) {
            try {
                const data = await this.fetchJson(`${baseUrl}/presence/heartbeat`, {
                    method: 'POST',
                    body: JSON.stringify({ active }),
                }, true);
                if (data?.presence) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence);
                }
            } catch (_) {
                // Ignore transient heartbeat errors
            }
        },

        markPresenceOffline() {
            const url = `${baseUrl}/presence/offline`;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
                const form = new FormData();
                form.append('_token', csrf);
                navigator.sendBeacon(url, form);
                return;
            }
            if (typeof fetch === 'function') {
                fetch(url, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({}),
                }).catch(() => {});
            }
        },

        applyPresenceUpdate(userId, presenceData, profileData = null) {
            if (!userId || !presenceData) return;
            this.presences = {
                ...this.presences,
                [userId]: {
                    ...(this.presences[userId] || {}),
                    ...presenceData,
                },
            };

            if (this.currentUser && this.currentUser.id === userId) {
                this.currentUser = {
                    ...this.currentUser,
                    ...(profileData || {}),
                    ...presenceData,
                };
            }

            if (profileData) {
                this.conversations = this.conversations.map((dm) => {
                    if (!dm.is_group && dm.other_user?.id === userId) {
                        return {
                            ...dm,
                            display_name: profileData.name || dm.display_name,
                            other_user: { ...dm.other_user, ...profileData },
                        };
                    }
                    return dm;
                });

                this.messages = this.messages.map((m) => (
                    m.sender_id === userId
                        ? { ...m, sender: { ...m.sender, ...profileData } }
                        : m
                ));
            }
        },

        mergeBootstrap(data, scheduledEpochBefore = null) {
            let scheduledDispatched = false;
            if (data.current_user) {
                this.currentUser = data.current_user;
            }
            if (data.presences && typeof data.presences === 'object') {
                this.presences = { ...this.presences, ...data.presences };
            }
            if (data.workspace) {
                this.workspace = data.workspace;
            }
            if (Array.isArray(data.workspaces)) {
                this.workspaces = data.workspaces;
            }
            if (Array.isArray(data.departments)) {
                this.departments = data.departments;
            }
            if (Array.isArray(data.channels)) {
                this.channels = data.channels;
                if (this.activeType === 'channel') {
                    const found = this.channels.find((c) => c.id === this.activeId);
                    if (found) {
                        this.activeItem = found;
                    } else if (this.composingNew || this.viewingDrafts) {
                        this.activeItem = null;
                        this.activeId = null;
                        this.activeType = null;
                        this.messages = [];
                    } else {
                        this.selectFallbackThread();
                    }
                }
            }
            if (Array.isArray(data.browsable_channels)) {
                this.browsableChannels = data.browsable_channels;
            }
            if (Array.isArray(data.conversations)) {
                this.conversations = data.conversations;
                if (this.activeType === 'dm') {
                    const found = this.conversations.find((d) => d.id === this.activeId);
                    if (found) {
                        this.activeItem = found;
                    } else if (this.composingNew || this.viewingDrafts) {
                        this.activeItem = null;
                        this.activeId = null;
                        this.activeType = null;
                        this.messages = [];
                    } else {
                        this.selectFallbackThread();
                    }
                }
            }
            if (this.messages.length > 0) {
                const profileLookup = {};
                if (data.current_user?.id) {
                    profileLookup[data.current_user.id] = data.current_user;
                }
                if (Array.isArray(data.conversations)) {
                    data.conversations.forEach((dm) => {
                        if (!dm.is_group && dm.other_user?.id) {
                            profileLookup[dm.other_user.id] = dm.other_user;
                        }
                        if (Array.isArray(dm.participants)) {
                            dm.participants.forEach((p) => {
                                if (p?.id) profileLookup[p.id] = p;
                            });
                        }
                    });
                }
                if (Object.keys(profileLookup).length > 0) {
                    this.messages = this.messages.map((m) => (
                        profileLookup[m.sender_id]
                            ? { ...m, sender: { ...m.sender, ...profileLookup[m.sender_id] } }
                            : m
                    ));
                }
            }
            if (Array.isArray(data.drafts)) {
                this.drafts = data.drafts.filter((d) => !this.sendingDraftIds[d.id] && !this.deletingDraftIds[d.id]);
            }
            if (Array.isArray(data.scheduled) && (scheduledEpochBefore === null || scheduledEpochBefore === this.scheduledSyncEpoch)) {
                scheduledDispatched = this.reconcileServerScheduled(data.scheduled);
            }
            if (Array.isArray(data.saved_message_ids)) {
                this.savedMessageIds = data.saved_message_ids.map((id) => Number(id));
            }
            if (Array.isArray(data.reminders)) {
                this.reminders = data.reminders;
            }
            if (Array.isArray(data.due_reminders)) {
                this.dueReminders = data.due_reminders;
                this.syncDueReminderToasts();
            }
            this.subscribeAll();
            return scheduledDispatched;
        },

        async silentRefreshActiveMessages() {
            if (!this.activeItem || this.hasMoreNewer) return;
            const expectedKey = this.activeThreadKey();
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages?peek=1`
                : `${baseUrl}/dms/${this.activeId}/messages?peek=1`;
            const data = await this.fetchJson(url, {}, true);
            if (expectedKey !== this.activeThreadKey()) return;
            const incoming = data.messages || [];
            if (incoming.length === 0) return;

            const incomingById = new Map(incoming.map((m) => [m.id, m]));
            const existingIds = new Set(this.messages.map((m) => m.id));

            this.messages = this.messages.map((existing) => {
                const fresh = incomingById.get(existing.id);
                if (!fresh) return existing;
                const hasPending = Object.keys(this.pendingReactionKeys).some((k) => k.startsWith(`${existing.id}:`));
                const nextReactions = hasPending ? existing.reactions : this.normalizeReactionsForViewer(fresh.reactions);
                if (
                    existing.body !== fresh.body ||
                    existing.edited_at !== fresh.edited_at ||
                    existing.is_pinned !== fresh.is_pinned ||
                    Number(existing.reply_count || 0) !== Number(fresh.reply_count || 0) ||
                    existing.last_reply_at !== fresh.last_reply_at ||
                    JSON.stringify(existing.reactions || []) !== JSON.stringify(nextReactions)
                ) {
                    return {
                        ...existing,
                        body: fresh.body,
                        mentions: fresh.mentions,
                        edited_at: fresh.edited_at,
                        is_pinned: fresh.is_pinned,
                        reactions: nextReactions,
                        reply_count: Number(fresh.reply_count || 0),
                        reply_participants: Array.isArray(fresh.reply_participants) ? fresh.reply_participants : [],
                        last_reply_at: fresh.last_reply_at ?? null,
                    };
                }
                return existing;
            });

            let added = false;
            const feedEl = this.$refs?.messageFeed;
            const wasNearBottom = !feedEl || (((feedEl.scrollHeight || 0) - ((feedEl.scrollTop || 0) + (feedEl.clientHeight || 0))) < 80);
            for (const msg of incoming) {
                if (!existingIds.has(msg.id)) {
                    this.messages.push(msg);
                    added = true;
                }
            }
            if (added && wasNearBottom) {
                this.scrollToBottom();
            }
        },

        subscribeAll() {
            if (!this.echo) return;
            const prefix = broadcastConfig.channel_prefix || 'relay';

            if (!this.presenceJoined && typeof this.echo.join === 'function') {
                this.presenceJoined = true;
                this.echo.join(`${prefix}.presence`)
                    .here((members) => {
                        members.forEach((m) => {
                            if (m?.id && (!this.presences[m.id] || this.presences[m.id].presence === 'offline')) {
                                this.applyPresenceUpdate(m.id, { presence: 'active' });
                            }
                        });
                    })
                    .joining((member) => {
                        if (member?.id) {
                            const existing = this.presences[member.id];
                            if (!existing || existing.presence === 'offline') {
                                this.applyPresenceUpdate(member.id, { presence: 'active' });
                            }
                        }
                    })
                    .leaving((member) => {
                        if (member?.id) {
                            this.applyPresenceUpdate(member.id, { presence: 'offline' });
                        }
                    })
                    .listen('.presence.updated', (e) => {
                        this.applyPresenceUpdate(e.user_id, e.presence, e.profile);
                    });
            }

            this.channels.forEach((ch) => {
                const name = `${prefix}.channel.${ch.id}`;
                if (this.subscribedChannels.has(name)) return;
                this.subscribedChannels.add(name);
                this.echo.private(name)
                    .listen('.message.sent', (e) => {
                        this.handleIncomingMessage('channel', ch.id, e.message);
                    })
                    .listen('.message.reaction.updated', (e) => {
                        this.handleIncomingReactionUpdate(e.message_id, e.reactions);
                    })
                    .listen('.message.reply.created', (e) => {
                        this.handleIncomingThreadReply(e);
                    });
            });

            this.conversations.forEach((dm) => {
                const name = `${prefix}.dm.${dm.id}`;
                if (this.subscribedChannels.has(name)) return;
                this.subscribedChannels.add(name);
                this.echo.private(name)
                    .listen('.message.sent', (e) => {
                        this.handleIncomingMessage('dm', dm.id, e.message);
                    })
                    .listen('.message.reaction.updated', (e) => {
                        this.handleIncomingReactionUpdate(e.message_id, e.reactions);
                    })
                    .listen('.message.reply.created', (e) => {
                        this.handleIncomingThreadReply(e);
                    });
            });
        },

        handleIncomingMessage(type, targetId, message) {
            if (message && message.parent_id) {
                return;
            }
            if (type === 'dm') {
                const dm = this.conversations.find((i) => i.id === targetId);
                if (dm && message) {
                    dm.last_message = {
                        body: message.body,
                        sender_id: message.sender_id,
                        created_at: message.created_at,
                    };
                    dm.last_message_at = message.created_at;
                }
            }
            if (!this.composingNew && this.activeType === type && this.activeId === targetId) {
                if (!this.hasMoreNewer && !this.messages.some((m) => m.id === message.id)) {
                    this.messages.push(message);
                    this.scrollToBottom();
                }
                const readUrl = type === 'channel'
                    ? `${baseUrl}/channels/${targetId}/read`
                    : `${baseUrl}/dms/${targetId}/read`;
                this.fetchJson(readUrl, { method: 'POST' }, true).catch(() => {});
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
                return this.activeItem.name;
            }
            return this.dmTitle(this.activeItem);
        },

        resetThreadViewState() {
            this.hasMoreOlder = false;
            this.hasMoreNewer = false;
            this.loadingOlderMessages = false;
            this.loadingNewerMessages = false;
            this.jumpingToMessageId = null;
            this.pinnedItems = [];
            this.pinsLoadedKey = null;
            this.pinsError = '';
            this.highlightedMessageId = null;
            this.cancelEditScheduledItem();
            this.activeRescheduleMenuId = null;
            this.closeReactionPicker();
            this.activeMoreMenuId = null;
            this.replyingToMessage = null;
            this.unreadFromMessageId = null;
            this.closeThread();
            if (this.highlightTimer) {
                clearTimeout(this.highlightTimer);
                this.highlightTimer = null;
            }
            if (this.searchDebounceTimer) {
                clearTimeout(this.searchDebounceTimer);
                this.searchDebounceTimer = null;
            }
        },

        async selectChannel(channel) {
            const switchingThread = this.activeType !== 'channel' || this.activeId !== channel.id;
            if (switchingThread && this.activeItem && (this.draftDirty || this.draft.trim().length > 0 || this.activeDraftId)) {
                await this.flushActiveDraft();
            }
            this.viewingSaved = false;
            this.viewingDrafts = false;
            this.composingNew = false;
            this.closeMentionPicker();
            this.activeTab = 'messages';
            this.activeType = 'channel';
            this.activeId = channel.id;
            this.activeItem = channel;
            this.sidebarOpen = false;
            this.unreadFromMessageId = null;
            channel.unread_count = 0;
            this.resetThreadViewState();
            if (switchingThread) {
                this.hydrateThreadDraft('channel', channel.id);
            }

            if (this.showDetailsDrawer) {
                this.loadDrawerMembers();
            }

            await this.loadMessages(`${baseUrl}/channels/${channel.id}/messages`);
            this.loadPinsForActive(true);
        },

        async selectDm(dm) {
            const switchingThread = this.activeType !== 'dm' || this.activeId !== dm.id;
            if (switchingThread && this.activeItem && (this.draftDirty || this.draft.trim().length > 0 || this.activeDraftId)) {
                await this.flushActiveDraft();
            }
            this.viewingSaved = false;
            this.viewingDrafts = false;
            this.composingNew = false;
            this.closeMentionPicker();
            this.activeTab = 'messages';
            this.activeType = 'dm';
            this.activeId = dm.id;
            this.activeItem = dm;
            this.sidebarOpen = false;
            this.unreadFromMessageId = null;
            dm.unread_count = 0;
            this.resetThreadViewState();
            if (switchingThread) {
                this.hydrateThreadDraft('dm', dm.id);
            }

            if (this.showDetailsDrawer) {
                this.loadDrawerMembers();
            }

            await this.loadMessages(`${baseUrl}/dms/${dm.id}/messages`);
            this.loadPinsForActive(true);
        },

        async loadMessages(url) {
            const seq = ++this.messagesRequestSeq;
            this.loadingMessages = true;
            this.messages = [];
            this.hasMoreOlder = false;
            this.hasMoreNewer = false;
            try {
                const data = await this.fetchJson(url);
                if (seq !== this.messagesRequestSeq) return;
                this.messages = data.messages || [];
                this.hasMoreOlder = Boolean(data.has_more_older);
                this.hasMoreNewer = Boolean(data.has_more_newer);
                if (this.activeType === 'channel' && typeof data.can_post === 'boolean' && this.activeItem) {
                    this.activeItem.can_post = data.can_post;
                }
                this.scrollToBottom();
            } catch (_) {
                if (seq !== this.messagesRequestSeq) return;
                this.messages = [];
            } finally {
                if (seq === this.messagesRequestSeq) {
                    this.loadingMessages = false;
                }
            }
        },

        async loadOlderMessages() {
            if (!this.activeItem || !this.hasMoreOlder || this.loadingOlderMessages || this.messages.length === 0) return;
            const beforeId = this.messages[0].id;
            const expectedKey = this.activeThreadKey();
            const seq = this.messagesRequestSeq;
            this.loadingOlderMessages = true;

            const feedEl = this.$refs?.messageFeed;
            const prevScrollHeight = feedEl?.scrollHeight || 0;
            const prevScrollTop = feedEl?.scrollTop || 0;

            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages?before_id=${encodeURIComponent(beforeId)}`
                : `${baseUrl}/dms/${this.activeId}/messages?before_id=${encodeURIComponent(beforeId)}`;

            try {
                const data = await this.fetchJson(url);
                if (seq !== this.messagesRequestSeq || expectedKey !== this.activeThreadKey()) return;
                const older = Array.isArray(data.messages) ? data.messages : [];
                const existingIds = new Set(this.messages.map((m) => m.id));
                const merged = [...older.filter((m) => !existingIds.has(m.id)), ...this.messages];
                this.messages = merged;
                this.hasMoreOlder = Boolean(data.has_more_older);

                this.$nextTick(() => {
                    if (feedEl) {
                        const delta = (feedEl.scrollHeight || 0) - prevScrollHeight;
                        feedEl.scrollTop = prevScrollTop + delta;
                    }
                });
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.loadingOlderMessages = false;
            }
        },

        async loadNewerMessages() {
            if (!this.activeItem || !this.hasMoreNewer || this.loadingNewerMessages || this.messages.length === 0) return;
            const afterId = this.messages[this.messages.length - 1].id;
            const expectedKey = this.activeThreadKey();
            const seq = this.messagesRequestSeq;
            this.loadingNewerMessages = true;

            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages?after_id=${encodeURIComponent(afterId)}`
                : `${baseUrl}/dms/${this.activeId}/messages?after_id=${encodeURIComponent(afterId)}`;

            try {
                const data = await this.fetchJson(url);
                if (seq !== this.messagesRequestSeq || expectedKey !== this.activeThreadKey()) return;
                const newer = Array.isArray(data.messages) ? data.messages : [];
                const existingIds = new Set(this.messages.map((m) => m.id));
                this.messages = [...this.messages, ...newer.filter((m) => !existingIds.has(m.id))];
                this.hasMoreNewer = Boolean(data.has_more_newer);
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.loadingNewerMessages = false;
            }
        },

        async jumpToLatestMessages() {
            if (!this.activeItem) return;
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages`
                : `${baseUrl}/dms/${this.activeId}/messages`;
            await this.loadMessages(url);
        },

        async sendMessage() {
            const rawBody = this.draft.trim();
            if (!rawBody || !this.activeItem || this.sending) return;

            const body = this.composeBodyWithReply(rawBody);
            if (this.draftAutoSaveTimer) {
                clearTimeout(this.draftAutoSaveTimer);
                this.draftAutoSaveTimer = null;
            }
            this.draftDirty = false;
            const mentions = this.activeComposerMentions();

            this.sending = true;
            const url = this.activeType === 'channel'
                ? `${baseUrl}/channels/${this.activeId}/messages`
                : `${baseUrl}/dms/${this.activeId}/messages`;

            try {
                const data = await this.fetchJson(url, {
                    method: 'POST',
                    body: JSON.stringify({ body, mentions }),
                });
                if (this.hasMoreNewer) {
                    await this.jumpToLatestMessages();
                } else if (data.message && !this.messages.some((m) => m.id === data.message.id)) {
                    this.messages.push(data.message);
                }
                if (data.message) {
                    if (this.activeType === 'dm') {
                        const dm = this.conversations.find((c) => c.id === this.activeId);
                        if (dm) {
                            dm.last_message = {
                                body: data.message.body,
                                sender_id: data.message.sender_id,
                                created_at: data.message.created_at,
                            };
                            dm.last_message_at = data.message.created_at;
                        }
                    }
                    this.sentMessages = [data.message, ...this.sentMessages.filter((sm) => sm.id !== data.message.id)].slice(0, 50);
                }
                if (this.activeDraftId) {
                    const deletedId = this.activeDraftId;
                    await this.fetchJson(`${baseUrl}/drafts/${deletedId}`, { method: 'DELETE' }, true).catch(() => {});
                    this.drafts = this.drafts.filter((d) => d.id !== deletedId);
                    this.activeDraftId = null;
                }
                this.draft = '';
                this.composerMentions = [];
                this.replyingToMessage = null;
                this.unreadFromMessageId = null;
                this.draftSaveStatus = '';
                this.closeMentionPicker();
                if (this.$refs.composerInput) {
                    this.$refs.composerInput.style.height = 'auto';
                }
                this.scrollToBottom();
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.sending = false;
            }
        },

        quickCreateChannel() {
            this.showQuickCreateMenu = false;
            if (!this.currentUser?.is_admin) {
                this.showToast('Only workspace admins can create channels.', 'error');
                return;
            }
            this.openCreateChannelModal();
        },

        quickStartDmOrGroup() {
            this.showQuickCreateMenu = false;
            this.openNewMessageView();
        },

        quickInviteMember() {
            this.showQuickCreateMenu = false;
            if (!this.currentUser?.can_invite) {
                this.showToast('Only workspace admins can invite members.', 'error');
                return;
            }
            this.openInviteModal();
        },

        async openNewMessageView() {
            await this.flushActiveDraft();
            this.viewingSaved = false;
            this.viewingDrafts = false;
            this.composingNew = true;
            this.sidebarOpen = false;
            this.userSearch = '';
            this.newMessageCategory = 'all';
            this.selectedGroupUsers = [];
            this.groupChatName = '';
            await this.searchUsers();
            this.$nextTick(() => this.$refs.newMsgInput?.focus());
        },

        async searchUsers() {
            const seq = ++this.userSearchSeq;
            this.searchingUsers = true;
            const q = encodeURIComponent(this.userSearch.replace(/^@/, '').trim());
            try {
                const data = await this.fetchJson(`${baseUrl}/users?q=${q}`);
                if (seq !== this.userSearchSeq) return;
                this.userResults = data.users || [];
            } catch (_) {
                if (seq === this.userSearchSeq) {
                    this.userResults = [];
                }
            } finally {
                if (seq === this.userSearchSeq) {
                    this.searchingUsers = false;
                }
            }
        },

        isGroupUserSelected(userId) {
            return this.selectedGroupUsers.some((u) => u.id === userId);
        },

        toggleGroupUserSelection(user) {
            if (this.isGroupUserSelected(user.id)) {
                this.selectedGroupUsers = this.selectedGroupUsers.filter((u) => u.id !== user.id);
            } else {
                this.selectedGroupUsers = [...this.selectedGroupUsers, user];
            }
        },

        upsertAndSelectConversation(conversation, deduplicated = false) {
            const idx = this.conversations.findIndex((c) => c.id === conversation.id);
            if (idx !== -1) {
                this.conversations[idx] = conversation;
            } else {
                this.conversations.unshift(conversation);
                this.subscribeAll();
            }
            if (deduplicated) {
                this.showToast(`Opened existing conversation "${this.dmTitle(conversation)}"`);
            }
            return this.selectDm(this.conversations.find((c) => c.id === conversation.id) || conversation);
        },

        async startSelectedConversation() {
            if (this.selectedGroupUsers.length === 0 || this.startingConversation) return;
            if (this.selectedGroupUsers.length === 1) {
                await this.startDmWith(this.selectedGroupUsers[0]);
                return;
            }

            this.startingConversation = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/dms`, {
                    method: 'POST',
                    body: JSON.stringify({
                        user_ids: this.selectedGroupUsers.map((u) => u.id),
                        name: this.groupChatName.trim() || null,
                    }),
                });
                this.composingNew = false;
                this.selectedGroupUsers = [];
                this.groupChatName = '';

                await this.upsertAndSelectConversation(data.conversation, Boolean(data.deduplicated));
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.startingConversation = false;
            }
        },

        async startDmWith(user) {
            if (this.startingConversation) return;
            this.startingConversation = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/dms`, {
                    method: 'POST',
                    body: JSON.stringify({ user_id: user.id }),
                });
                this.composingNew = false;
                this.selectedGroupUsers = [];
                this.groupChatName = '';

                await this.upsertAndSelectConversation(data.conversation, false);
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.startingConversation = false;
            }
        },

        async startDepartmentConversation(dept) {
            if (!dept || this.startingConversation) return;
            this.startingConversation = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/dms`, {
                    method: 'POST',
                    body: JSON.stringify({
                        department_id: dept.id,
                        name: dept.name,
                    }),
                });
                this.composingNew = false;
                this.selectedGroupUsers = [];
                this.groupChatName = '';

                await this.upsertAndSelectConversation(data.conversation, Boolean(data.deduplicated));
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.startingConversation = false;
            }
        },

        async openOrJoinChannelFromComposer(channel) {
            if (!channel || this.startingConversation) return;
            if (channel.is_member) {
                await this.selectChannel(channel);
                return;
            }
            this.startingConversation = true;
            try {
                await this.joinChannel(channel, true);
            } finally {
                this.startingConversation = false;
            }
        },

        async openBrowseChannelsModal() {
            this.showBrowseChannelsModal = true;
            this.browseChannelQuery = '';
            this.browseChannelFilter = 'all';
            await this.loadBrowseChannels();
        },

        async loadBrowseChannels() {
            this.loadingBrowseChannels = true;
            this.browseChannelsError = '';
            try {
                const data = await this.fetchJson(`${baseUrl}/channels/browse`, {}, true);
                this.browsableChannels = data.channels || [];
            } catch (err) {
                this.browseChannelsError = err?.message || 'Failed to load channels.';
            } finally {
                this.loadingBrowseChannels = false;
            }
        },

        filteredBrowseChannels() {
            const q = this.browseChannelQuery.trim().toLowerCase();
            return this.browsableChannels.filter((ch) => {
                if (this.browseChannelFilter === 'public' && ch.visibility !== 'public') return false;
                if (this.browseChannelFilter === 'private' && ch.visibility !== 'private') return false;
                if (this.browseChannelFilter === 'joined' && !ch.is_member) return false;
                if (!q) return true;
                return ch.name.toLowerCase().includes(q) || (ch.description || '').toLowerCase().includes(q);
            });
        },

        syncChannelIntoState(updatedChannel) {
            if (!updatedChannel) return;
            const sortByName = (list) => [...list].sort((a, b) => a.name.localeCompare(b.name));

            if (updatedChannel.is_member) {
                const exists = this.channels.some((c) => c.id === updatedChannel.id);
                if (exists) {
                    this.channels = this.channels.map((c) => (c.id === updatedChannel.id ? updatedChannel : c));
                } else {
                    this.channels = sortByName([...this.channels, updatedChannel]);
                }
            } else {
                this.channels = this.channels.filter((c) => c.id !== updatedChannel.id);
            }

            const brIdx = this.browsableChannels.findIndex((c) => c.id === updatedChannel.id);
            if (brIdx !== -1) {
                this.browsableChannels = this.browsableChannels.map((c) => (c.id === updatedChannel.id ? updatedChannel : c));
            } else {
                this.browsableChannels = sortByName([...this.browsableChannels, updatedChannel]);
            }

            if (this.activeType === 'channel' && this.activeId === updatedChannel.id) {
                this.activeItem = updatedChannel;
            }
        },

        async joinChannel(channel, closeModalAfter = true) {
            if (!channel || this.channelActionLoadingId === channel.id) return;
            this.channelActionLoadingId = channel.id;
            try {
                const data = await this.fetchJson(`${baseUrl}/channels/${channel.id}/join`, {
                    method: 'POST',
                });
                if (data.channel) {
                    this.syncChannelIntoState(data.channel);
                    this.subscribeAll();
                    if (closeModalAfter) {
                        this.showBrowseChannelsModal = false;
                        await this.selectChannel(data.channel);
                    }
                    this.showToast(`Joined #${data.channel.name}`);
                }
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.channelActionLoadingId = null;
            }
        },

        async openChannelFromBrowser(channel) {
            this.showBrowseChannelsModal = false;
            const sidebarCh = this.channels.find((c) => c.id === channel.id) || channel;
            await this.selectChannel(sidebarCh);
        },

        openLeaveChannelModal(channel) {
            if (!channel) return;
            this.leaveModalChannel = channel;
            this.showLeaveChannelModal = true;
        },

        selectFallbackThread() {
            if (this.channels.length > 0) {
                this.selectChannel(this.channels[0]);
            } else if (this.conversations.length > 0) {
                this.selectDm(this.conversations[0]);
            } else {
                this.activeItem = null;
                this.activeId = null;
                this.activeType = null;
                this.messages = [];
            }
        },

        async confirmLeaveChannel() {
            const channel = this.leaveModalChannel;
            if (!channel || this.leavingChannel) return;
            this.leavingChannel = true;
            try {
                await this.fetchJson(`${baseUrl}/channels/${channel.id}/leave`, {
                    method: 'POST',
                });
                const leftName = channel.name;
                this.channels = this.channels.filter((c) => c.id !== channel.id);
                this.browsableChannels = this.browsableChannels.map((c) => (
                    c.id === channel.id
                        ? { ...c, is_member: false, member_role: null, can_join: c.visibility === 'public' || this.currentUser.is_admin, can_leave: false, member_count: Math.max(0, (c.member_count || 1) - 1) }
                        : c
                ));
                if (this.activeType === 'channel' && this.activeId === channel.id) {
                    if (this.draftAutoSaveTimer) {
                        clearTimeout(this.draftAutoSaveTimer);
                        this.draftAutoSaveTimer = null;
                    }
                    this.draftDirty = false;
                    this.activeItem = null;
                    this.activeType = null;
                    this.activeId = null;
                    this.selectFallbackThread();
                }
                this.showLeaveChannelModal = false;
                this.leaveModalChannel = null;
                this.showToast(`Left #${leftName}`);
            } catch (err) {
                if (this.leaveModalChannel) {
                    this.leaveModalChannel = {
                        ...this.leaveModalChannel,
                        can_leave: false,
                        leave_blocked_reason: err?.message || 'Unable to leave this channel.',
                    };
                }
            } finally {
                this.leavingChannel = false;
            }
        },

        async openChannelMembersModal(channel) {
            if (!channel) return;
            this.channelMembersTarget = channel;
            this.channelMembersList = [];
            this.channelMembersCanManage = false;
            this.channelMembersError = '';
            this.showChannelMembersModal = true;
            this.loadingChannelMembers = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/channels/${channel.id}/members`, {}, true);
                this.channelMembersList = data.members || [];
                this.channelMembersCanManage = Boolean(data.can_manage_roles);
            } catch (err) {
                this.channelMembersList = [];
                this.channelMembersError = err?.message || 'Failed to load channel members.';
            } finally {
                this.loadingChannelMembers = false;
            }
        },

        async openDetailsDrawer() {
            if (!this.activeItem) return;
            this.showDetailsDrawer = true;
            await this.loadDrawerMembers();
            this.$nextTick(() => this.$refs.detailsDrawerCloseBtn?.focus?.());
        },

        closeDetailsDrawer() {
            this.showDetailsDrawer = false;
        },

        detailsDrawerSubtitle() {
            if (!this.activeItem) return '';
            if (this.activeType === 'channel') {
                const vis = this.activeItem.visibility === 'private' ? 'Private channel' : 'Public channel';
                const count = this.activeItem.member_count ?? this.drawerMembers.length;
                return `${vis} · ${count} member${count === 1 ? '' : 's'}`;
            }
            if (this.activeItem.is_group) {
                const count = this.activeItem.participant_count || (this.drawerMembersList().length);
                return `Group DM · ${count} members`;
            }
            return `Direct message · ${this.presenceLabel(this.activeItem.other_user?.id)}`;
        },

        async loadDrawerMembers() {
            if (!this.activeItem) return;
            this.drawerMembersError = '';

            if (this.activeType !== 'channel') {
                this.drawerMembers = [];
                this.drawerMembersCanManage = false;
                this.loadingDrawerMembers = false;
                return;
            }

            const expectedId = this.activeId;
            this.loadingDrawerMembers = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/channels/${expectedId}/members`, {}, true);
                if (this.activeType !== 'channel' || this.activeId !== expectedId) return;
                this.drawerMembers = data.members || [];
                this.drawerMembersCanManage = Boolean(data.can_manage_roles);
            } catch (err) {
                if (this.activeType !== 'channel' || this.activeId !== expectedId) return;
                this.drawerMembers = [];
                this.drawerMembersError = err?.message || 'Failed to load channel members.';
            } finally {
                if (this.activeType === 'channel' && this.activeId === expectedId) {
                    this.loadingDrawerMembers = false;
                }
            }
        },

        drawerMembersList() {
            if (!this.activeItem) return [];
            if (this.activeType === 'channel') {
                return this.drawerMembers;
            }
            if (this.activeItem.is_group) {
                const createdBy = this.activeItem.created_by;
                const me = {
                    ...this.currentUser,
                    role: createdBy && createdBy === this.currentUser.id ? 'owner' : 'member',
                };
                const others = (this.activeItem.participants || []).map((p) => ({
                    ...p,
                    role: createdBy && createdBy === p.id ? 'owner' : 'member',
                }));
                return [me, ...others];
            }
            const other = this.activeItem.other_user;
            const list = [];
            if (other) {
                list.push({
                    ...other,
                    role: other.is_admin ? 'admin' : 'member',
                });
            }
            list.push({
                ...this.currentUser,
                role: this.currentUser?.is_admin ? 'admin' : 'member',
            });
            return list;
        },

        drawerMembersCount() {
            if (!this.activeItem) return 0;
            if (this.activeType === 'channel') {
                return this.drawerMembers.length || this.activeItem.member_count || 0;
            }
            return this.drawerMembersList().length;
        },

        currentNotificationLevel() {
            return this.activeItem?.notification_level || 'all';
        },

        applyNotificationLevelLocally(type, id, level) {
            if (type === 'channel') {
                this.channels = this.channels.map((c) => (c.id === id ? { ...c, notification_level: level } : c));
                this.browsableChannels = this.browsableChannels.map((c) => (c.id === id ? { ...c, notification_level: level } : c));
                if (this.activeType === 'channel' && this.activeId === id && this.activeItem) {
                    this.activeItem = { ...this.activeItem, notification_level: level };
                }
            } else if (type === 'dm') {
                this.conversations = this.conversations.map((d) => (d.id === id ? { ...d, notification_level: level } : d));
                if (this.activeType === 'dm' && this.activeId === id && this.activeItem) {
                    this.activeItem = { ...this.activeItem, notification_level: level };
                }
            }
        },

        async setNotificationPreference(level) {
            if (!this.activeItem || this.savingNotificationPref) return;
            const allowed = ['all', 'mentions', 'muted'];
            if (!allowed.includes(level)) return;

            const type = this.activeType;
            const id = this.activeId;
            const previousLevel = this.currentNotificationLevel();
            if (previousLevel === level) return;

            this.savingNotificationPref = true;
            this.applyNotificationLevelLocally(type, id, level);

            const url = type === 'channel'
                ? `${baseUrl}/channels/${id}/notifications`
                : `${baseUrl}/dms/${id}/notifications`;

            try {
                const data = await this.fetchJson(url, {
                    method: 'POST',
                    body: JSON.stringify({ notification_level: level }),
                });
                const savedLevel = data?.notification_level || level;
                this.applyNotificationLevelLocally(type, id, savedLevel);
                const label = savedLevel === 'muted'
                    ? 'Conversation muted'
                    : (savedLevel === 'mentions' ? 'Notifications set to mentions only' : 'Notifications set to all messages');
                this.showToast(label);
            } catch (_) {
                this.applyNotificationLevelLocally(type, id, previousLevel);
            } finally {
                this.savingNotificationPref = false;
            }
        },

        async toggleMuteConversation() {
            const nextLevel = this.currentNotificationLevel() === 'muted' ? 'all' : 'muted';
            await this.setNotificationPreference(nextLevel);
        },

        async updateChannelMemberRole(member, nextRole) {
            const channel = (this.showDetailsDrawer && this.activeType === 'channel')
                ? this.activeItem
                : this.channelMembersTarget;
            if (!channel || !member || this.updatingMemberRoleId === member.id) return;
            const prevRole = member.role;
            if (prevRole === nextRole) return;

            this.updatingMemberRoleId = member.id;
            member.role = nextRole;
            try {
                const data = await this.fetchJson(`${baseUrl}/channels/${channel.id}/members/${member.id}/role`, {
                    method: 'POST',
                    body: JSON.stringify({ role: nextRole }),
                });
                if (data.channel) {
                    this.syncChannelIntoState(data.channel);
                    if (this.channelMembersTarget?.id === data.channel.id) {
                        this.channelMembersTarget = data.channel;
                    }
                }
                this.channelMembersList = this.channelMembersList.map((m) => (m.id === member.id ? { ...m, role: nextRole } : m));
                this.drawerMembers = this.drawerMembers.map((m) => (m.id === member.id ? { ...m, role: nextRole } : m));
                this.showToast(`Updated ${member.name}'s role to ${nextRole}`);
            } catch (_) {
                member.role = prevRole;
            } finally {
                this.updatingMemberRoleId = null;
            }
        },

        async toggleAvailability() {
            const current = this.userPresence(this.currentUser.id);
            const next = current === 'away' ? 'active' : 'away';
            await this.setAvailability(next);
        },

        async setAvailability(mode) {
            const snapshotUser = { ...this.currentUser };
            const snapshotPresence = { ...(this.presences[this.currentUser.id] || {}) };

            this.applyPresenceUpdate(this.currentUser.id, {
                presence: mode,
                availability: mode,
                is_manual_away: mode === 'away',
            });
            this.showProfileMenu = false;

            try {
                const data = await this.fetchJson(`${baseUrl}/presence/availability`, {
                    method: 'POST',
                    body: JSON.stringify({ availability: mode }),
                });
                if (data.presence) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence, data.current_user || null);
                }
            } catch (err) {
                this.currentUser = snapshotUser;
                this.presences = { ...this.presences, [this.currentUser.id]: snapshotPresence };
            }
        },

        openStatusModal() {
            this.showProfileMenu = false;
            this.statusForm = {
                emoji: this.currentUser.status_emoji || '',
                text: this.currentUser.status_text || '',
                expiresIn: 'never',
            };
            this.showStatusModal = true;
        },

        async saveCustomStatus() {
            const snapshotUser = { ...this.currentUser };
            const snapshotPresence = { ...(this.presences[this.currentUser.id] || {}) };
            const emoji = this.statusForm.emoji.trim() || null;
            const text = this.statusForm.text.trim() || null;

            this.applyPresenceUpdate(this.currentUser.id, {
                status_emoji: emoji,
                status_text: text,
                status_expires_at: null,
            });
            this.showStatusModal = false;

            try {
                const data = await this.fetchJson(`${baseUrl}/presence/status`, {
                    method: 'POST',
                    body: JSON.stringify({
                        status_emoji: emoji,
                        status_text: text,
                        expires_in: this.statusForm.expiresIn,
                    }),
                });
                if (data.presence) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence, data.current_user || null);
                }
                this.showToast('Status updated');
            } catch (err) {
                this.currentUser = snapshotUser;
                this.presences = { ...this.presences, [this.currentUser.id]: snapshotPresence };
            }
        },

        async clearCustomStatus() {
            const snapshotUser = { ...this.currentUser };
            const snapshotPresence = { ...(this.presences[this.currentUser.id] || {}) };

            this.applyPresenceUpdate(this.currentUser.id, {
                status_emoji: null,
                status_text: null,
                status_expires_at: null,
            });

            try {
                const data = await this.fetchJson(`${baseUrl}/presence/status`, {
                    method: 'DELETE',
                });
                if (data.presence) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence, data.current_user || null);
                }
                this.showToast('Status cleared');
            } catch (err) {
                this.currentUser = snapshotUser;
                this.presences = { ...this.presences, [this.currentUser.id]: snapshotPresence };
            }
        },

        async pauseNotifications(duration) {
            const snapshotUser = { ...this.currentUser };
            const snapshotPresence = { ...(this.presences[this.currentUser.id] || {}) };
            const isResuming = duration === 'resume';

            this.applyPresenceUpdate(this.currentUser.id, {
                notifications_paused: !isResuming,
            });
            this.showNotificationPauseOptions = false;
            this.showProfileMenu = false;

            try {
                const data = await this.fetchJson(`${baseUrl}/presence/notifications`, {
                    method: 'POST',
                    body: JSON.stringify({ duration }),
                });
                if (data.presence) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence, data.current_user || null);
                }
                this.showToast(isResuming ? 'Notifications resumed' : 'Notifications paused');
            } catch (err) {
                this.currentUser = snapshotUser;
                this.presences = { ...this.presences, [this.currentUser.id]: snapshotPresence };
            }
        },

        openSettingsPage(tab = 'general') {
            this.showWorkspaceMenu = false;
            this.showProfileMenu = false;
            this.settingsError = '';
            this.settingsTab = tab || 'general';
            if (this.settingsTab === 'profile') {
                this.hydrateProfileForm();
            } else if (this.settingsTab === 'notifications') {
                const me = this.presences[this.currentUser.id] || {};
                this.statusForm = {
                    emoji: me.status_emoji || '',
                    text: me.status_text || '',
                    expiresIn: 'never',
                };
            }
            this.showSettingsModal = true;
        },

        closeSettingsPage() {
            this.showSettingsModal = false;
            this.settingsError = '';
        },

        applyThemeVariables(theme) {
            if (typeof document === 'undefined' || !document.documentElement?.style) return;
            const root = document.documentElement.style;
            if (theme?.primary_color) root.setProperty('--relay-primary', theme.primary_color);
            if (theme?.sidebar_bg) root.setProperty('--relay-sidebar-bg', theme.sidebar_bg);
            if (theme?.sidebar_text) root.setProperty('--relay-sidebar-text', theme.sidebar_text);
            if (theme?.accent_color) root.setProperty('--relay-accent', theme.accent_color);
        },

        selectThemePreset(preset) {
            if (!preset) return;
            this.themeForm = {
                preset: preset.id,
                sidebar_bg: preset.sidebar_bg,
                sidebar_text: preset.sidebar_text,
                primary_color: preset.primary_color,
                accent_color: preset.accent_color,
            };
            this.applyThemeVariables(this.themeForm);
        },

        async resetThemeToDefault() {
            this.themeForm = {
                preset: 'default',
                sidebar_bg: this.defaultTheme.sidebar_bg,
                sidebar_text: this.defaultTheme.sidebar_text,
                primary_color: this.defaultTheme.primary_color,
                accent_color: this.defaultTheme.accent_color,
            };
            this.applyThemeVariables(this.themeForm);
            this.savingSettings = true;
            this.settingsError = '';
            try {
                await this.fetchJson(`${baseUrl}/settings`, {
                    method: 'POST',
                    body: JSON.stringify({ reset_theme: true }),
                });
                this.showToast('Theme reset to workspace default');
            } catch (err) {
                this.settingsError = err?.message || 'Unable to reset theme.';
            } finally {
                this.savingSettings = false;
            }
        },

        async saveSettings(section = 'all') {
            if (this.savingSettings) return;
            this.savingSettings = true;
            this.settingsError = '';
            const payload = {};
            if (section === 'theme' || section === 'all') {
                payload.theme = { ...this.themeForm };
                this.applyThemeVariables(this.themeForm);
            }
            if (section === 'general' || section === 'all') {
                payload.general = { ...this.generalSettings };
                this.showFormattingBar = this.generalSettings.show_formatting_bar !== false;
            }
            try {
                const data = await this.fetchJson(`${baseUrl}/settings`, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                if (data?.preferences?.theme) {
                    this.themeForm = { ...this.themeForm, ...data.preferences.theme };
                    this.applyThemeVariables(this.themeForm);
                }
                if (data?.preferences?.general) {
                    this.generalSettings = { ...this.generalSettings, ...data.preferences.general };
                }
                this.showToast(section === 'theme' ? 'Theme saved' : 'Settings saved');
            } catch (err) {
                this.settingsError = err?.message || 'Unable to save settings.';
            } finally {
                this.savingSettings = false;
            }
        },

        hydrateProfileForm() {
            if (this.profileForm.avatarPreview && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this.profileForm.avatarPreview);
            }
            this.profileForm = {
                displayName: this.currentUser.name || '',
                avatarFile: null,
                avatarPreview: null,
                removeAvatar: false,
            };
        },

        openProfileModal() {
            this.showProfileMenu = false;
            this.hydrateProfileForm();
            this.settingsTab = 'profile';
            this.showProfileModal = false;
            this.showSettingsModal = true;
        },

        handleAvatarSelected(event) {
            const file = event.target?.files?.[0];
            if (!file) return;
            if (this.profileForm.avatarPreview && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this.profileForm.avatarPreview);
            }
            this.profileForm.avatarFile = file;
            this.profileForm.removeAvatar = false;
            if (typeof URL !== 'undefined' && typeof URL.createObjectURL === 'function') {
                this.profileForm.avatarPreview = URL.createObjectURL(file);
            }
        },

        removeAvatarPreview() {
            if (this.profileForm.avatarPreview && typeof URL !== 'undefined' && typeof URL.revokeObjectURL === 'function') {
                URL.revokeObjectURL(this.profileForm.avatarPreview);
            }
            this.profileForm.avatarFile = null;
            this.profileForm.avatarPreview = null;
            this.profileForm.removeAvatar = true;
        },

        async saveProfile() {
            const displayName = this.profileForm.displayName.trim();
            if (!displayName || this.savingProfile) return;

            this.savingProfile = true;
            try {
                const form = new FormData();
                form.append('display_name', displayName);
                if (this.profileForm.avatarFile) {
                    form.append('avatar', this.profileForm.avatarFile);
                }
                if (this.profileForm.removeAvatar) {
                    form.append('remove_avatar', '1');
                }

                const data = await this.fetchJson(`${baseUrl}/profile`, {
                    method: 'POST',
                    body: form,
                });

                if (data.current_user) {
                    this.applyPresenceUpdate(this.currentUser.id, data.presence || {}, data.current_user);
                }
                this.showProfileModal = false;
                this.showSettingsModal = false;
                this.showToast('Profile updated');
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.savingProfile = false;
            }
        },

        async signOut() {
            this.showProfileMenu = false;
            try {
                const data = await this.fetchJson(logoutUrl, { method: 'POST' });
                if (data?.redirect && typeof window !== 'undefined') {
                    window.location.assign(data.redirect);
                }
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        async switchWorkspace(ws) {
            this.showWorkspaceMenu = false;
            if (!ws || ws.is_current) return;

            try {
                const data = await this.fetchJson(`${baseUrl}/workspace/switch`, {
                    method: 'POST',
                    body: JSON.stringify({ workspace_id: ws.id }),
                });

                if (data.redirect && typeof window !== 'undefined') {
                    window.location.assign(data.redirect);
                    return;
                }

                if (data.workspace) {
                    this.workspace = data.workspace;
                }
                if (Array.isArray(data.workspaces)) {
                    this.workspaces = data.workspaces;
                }
                const refreshed = await this.fetchJson(`${baseUrl}/bootstrap`);
                this.mergeBootstrap(refreshed);
                this.showToast(`Switched to ${ws.name}`);
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        async openInviteModal() {
            this.inviteForm = { email: '', role: 'member', note: '' };
            this.showInviteModal = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/invites`, {}, true);
                this.pendingInvites = data.invitations || [];
            } catch (_) {
                this.pendingInvites = [];
            }
        },

        async submitInvite() {
            if (!this.inviteForm.email.trim() || this.sendingInvite) return;
            this.sendingInvite = true;
            try {
                const data = await this.fetchJson(`${baseUrl}/invites`, {
                    method: 'POST',
                    body: JSON.stringify({
                        email: this.inviteForm.email.trim(),
                        role: this.inviteForm.role,
                        note: this.inviteForm.note.trim() || null,
                    }),
                });
                if (data.invitation) {
                    this.pendingInvites.unshift(data.invitation);
                }
                this.inviteForm.email = '';
                this.inviteForm.note = '';
                this.showToast('Invitation sent');
            } catch (_) {
                // Error toast handled by fetchJson
            } finally {
                this.sendingInvite = false;
            }
        },

        async revokeInvite(inv) {
            try {
                const data = await this.fetchJson(`${baseUrl}/invites/${inv.id}`, {
                    method: 'DELETE',
                });
                if (data.invitation) {
                    this.pendingInvites = this.pendingInvites.map((i) => (i.id === inv.id ? data.invitation : i));
                }
                this.showToast('Invitation revoked');
            } catch (_) {
                // Error toast handled by fetchJson
            }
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
            try {
                const data = await this.fetchJson(`${baseUrl}/users`);
                this.allUsers = data.users || [];
            } catch (_) {
                this.allUsers = [];
            }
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

            try {
                if (isEdit) {
                    await this.fetchJson(`${baseUrl}/admin/channels/${this.channelForm.id}`, {
                        method: 'PATCH',
                        body: JSON.stringify(payload),
                    });
                    const updated = await this.fetchJson(`${baseUrl}/admin/channels/${this.channelForm.id}/permissions`, {
                        method: 'PUT',
                        body: JSON.stringify({ permissions: payload.permissions }),
                    });
                    this.syncChannelIntoState(updated.channel);
                } else {
                    const created = await this.fetchJson(`${baseUrl}/admin/channels`, {
                        method: 'POST',
                        body: JSON.stringify(payload),
                    });
                    this.syncChannelIntoState(created.channel);
                    this.subscribeAll();
                    await this.selectChannel(created.channel);
                }

                this.showChannelModal = false;
            } catch (_) {
                // Error toast handled by fetchJson
            }
        },

        async archiveChannel(channelId) {
            try {
                await this.fetchJson(`${baseUrl}/admin/channels/${channelId}/archive`, {
                    method: 'POST',
                });
                this.channels = this.channels.filter((c) => c.id !== channelId);
                this.browsableChannels = this.browsableChannels.filter((c) => c.id !== channelId);
                if (this.activeType === 'channel' && this.activeId === channelId) {
                    if (this.draftAutoSaveTimer) {
                        clearTimeout(this.draftAutoSaveTimer);
                        this.draftAutoSaveTimer = null;
                    }
                    this.draftDirty = false;
                    this.activeItem = null;
                    this.activeType = null;
                    this.activeId = null;
                    this.selectFallbackThread();
                }
                this.showChannelModal = false;
            } catch (_) {
                // Error toast handled by fetchJson
            }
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
            const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData;
            const headers = {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf || '',
                ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
                ...(options.headers || {}),
            };
            let res;
            try {
                res = await fetch(url, {
                    ...options,
                    headers,
                });
            } catch (networkErr) {
                if (!silent) {
                    this.showToast(networkErr?.message || 'Network error — please try again', 'error');
                }
                throw networkErr;
            }
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                if (!silent) {
                    this.showToast(err.message || `Request failed (${res.status})`, 'error');
                }
                const error = new Error(err.message || 'Request failed');
                error.status = res.status;
                error.data = err;
                throw error;
            }
            return res.json();
        },
    };
}
</script>
@endsection
