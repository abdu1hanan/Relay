@extends('relay::layouts.app')

@section('content')
<div
    x-data="relayApp()"
    x-init="init()"
    style="background-color: var(--relay-sidebar-bg);"
    class="flex h-screen w-screen flex-col overflow-hidden select-none"
>
    <!-- Top Global Bar -->
    <header class="flex h-11 shrink-0 items-center justify-between px-3">
        <div class="flex items-center gap-2 lg:w-64">
            <button
                @click="sidebarOpen = !sidebarOpen"
                class="rounded-md p-1.5 text-white/60 transition duration-150 hover:bg-white/10 hover:text-white lg:hidden"
                aria-label="Toggle sidebar"
            >
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
        </div>

        <!-- Centered Quick Search -->
        <div class="relative mx-auto w-full max-w-xl px-2" @click.away="searchFocused = false">
            <div class="relative">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-white/45" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input
                    type="text"
                    x-model="sidebarFilter"
                    @focus="searchFocused = true"
                    placeholder="Search {{ $theme['app_name'] ?? 'Relay' }}..."
                    class="h-7 w-full rounded-md border border-white/10 bg-white/[0.08] pl-8 pr-3 text-xs text-white placeholder-white/50 transition duration-150 focus:border-white/25 focus:bg-white/[0.12] focus:outline-none"
                />
            </div>

            <!-- Quick Jump Dropdown -->
            <div
                x-show="searchFocused && sidebarFilter.trim().length > 0"
                x-cloak
                x-transition:enter="transition ease-out duration-150"
                x-transition:enter-start="opacity-0 -translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="relay-scroll absolute left-2 right-2 top-9 z-50 max-h-72 overflow-y-auto rounded-xl border border-white/10 bg-[#1e2025] p-1.5 shadow-2xl"
            >
                <template x-for="ch in filteredChannels()" :key="'qs-ch-' + ch.id">
                    <button
                        @click="selectChannel(ch); searchFocused = false; sidebarFilter = '';"
                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs text-zinc-200 transition hover:bg-white/10"
                    >
                        <span class="font-mono text-zinc-400" x-text="ch.visibility === 'private' ? '🔒' : '#'"></span>
                        <span class="font-medium" x-text="ch.name"></span>
                    </button>
                </template>
                <template x-for="dm in filteredConversations()" :key="'qs-dm-' + dm.id">
                    <button
                        @click="selectDm(dm); searchFocused = false; sidebarFilter = '';"
                        class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-xs text-zinc-200 transition hover:bg-white/10"
                    >
                        <span
                            :style="`background-color: ${avatarColor(dm.other_user.id)}`"
                            class="flex h-4 w-4 items-center justify-center rounded text-[9px] font-bold text-white"
                            x-text="dm.other_user.initials"
                        ></span>
                        <span class="font-medium" x-text="dm.other_user.name"></span>
                    </button>
                </template>
                <div
                    x-show="filteredChannels().length === 0 && filteredConversations().length === 0"
                    class="px-3 py-4 text-center text-xs text-zinc-500"
                >
                    No matching channels or people
                </div>
            </div>
        </div>

        <div class="hidden items-center justify-end lg:flex lg:w-64"></div>
    </header>

    <!-- Workspace Body -->
    <div class="flex flex-1 overflow-hidden px-1.5 pb-1.5 gap-1.5">
        <!-- Far-Left Icon Rail -->
        <nav class="hidden w-14 shrink-0 flex-col items-center justify-between py-2 sm:flex">
            <div class="flex flex-col items-center gap-3.5">
                <!-- App Badge -->
                <div
                    style="background-color: var(--relay-primary);"
                    class="flex h-9 w-9 items-center justify-center rounded-xl text-sm font-bold text-white shadow-md ring-1 ring-white/15 transition-transform duration-150 hover:scale-105"
                    title="{{ $theme['app_name'] ?? 'Relay' }}"
                >
                    {{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}
                </div>

                <!-- Home Tab -->
                <button
                    @click="railTab = 'home'"
                    class="group flex flex-col items-center gap-1"
                >
                    <div
                        :class="railTab === 'home' ? 'bg-white/15 text-white shadow-xs' : 'text-white/55 group-hover:bg-white/10 group-hover:text-white'"
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5v-6h-6v6H4a1 1 0 01-1-1v-9.5z"/>
                        </svg>
                    </div>
                    <span :class="railTab === 'home' ? 'text-white' : 'text-white/50'" class="text-[10px] font-medium">Home</span>
                </button>

                <!-- DMs Tab -->
                <button
                    @click="railTab = 'dms'"
                    class="group flex flex-col items-center gap-1"
                >
                    <div
                        :class="railTab === 'dms' ? 'bg-white/15 text-white shadow-xs' : 'text-white/55 group-hover:bg-white/10 group-hover:text-white'"
                        class="flex h-9 w-9 items-center justify-center rounded-xl transition-all duration-150 active:scale-95"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 8h10M7 12h6m-8 8l3.5-3H19a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v9a2 2 0 002 2h0v3z"/>
                        </svg>
                    </div>
                    <span :class="railTab === 'dms' ? 'text-white' : 'text-white/50'" class="text-[10px] font-medium">DMs</span>
                </button>
            </div>

            <div class="flex flex-col items-center gap-3">
                <!-- Quick New Message -->
                <button
                    @click="openNewMessageView()"
                    class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-white/75 transition-all duration-150 hover:bg-white/20 hover:text-white active:scale-95"
                    title="New message"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                </button>

                <!-- Current User Avatar -->
                <div class="relative" :title="currentUser.name">
                    <template x-if="currentUser.avatar">
                        <img :src="currentUser.avatar" :alt="currentUser.name" class="h-9 w-9 rounded-xl object-cover ring-1 ring-white/15" />
                    </template>
                    <template x-if="!currentUser.avatar">
                        <div
                            :style="`background-color: ${avatarColor(currentUser.id)}`"
                            class="flex h-9 w-9 items-center justify-center rounded-xl text-xs font-semibold text-white ring-1 ring-white/15"
                            x-text="currentUser.initials"
                        ></div>
                    </template>
                    <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-[#121316] bg-emerald-400"></span>
                </div>
            </div>
        </nav>

        <!-- Mobile Sidebar Backdrop -->
        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity.duration.200ms
            @click="sidebarOpen = false"
            class="fixed inset-0 z-20 bg-black/60 backdrop-blur-[2px] lg:hidden"
        ></div>

        <!-- Inner Rounded Workspace Shell -->
        <div class="flex flex-1 overflow-hidden rounded-xl border border-white/[0.08] bg-[#1a1d21] shadow-2xl">
            <!-- Channel & DM Sidebar -->
            <aside
                :class="[sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0', railTab === 'dms' ? 'w-80' : 'w-64']"
                class="fixed inset-y-0 left-0 z-30 flex flex-col border-r border-white/[0.07] bg-[#15171b] transition-all duration-200 ease-out lg:static lg:shrink-0"
            >
                <!-- Home Sidebar View -->
                <div x-show="railTab === 'home'" class="flex flex-1 flex-col overflow-hidden">
                <!-- Sidebar Header -->
                <div class="flex h-12 shrink-0 items-center justify-between border-b border-white/[0.06] px-4">
                    <span class="truncate text-[15px] font-bold tracking-tight text-white">
                        {{ $theme['app_name'] ?? 'Relay' }}
                    </span>
                    <div class="flex items-center gap-1">
                        <template x-if="currentUser.is_admin">
                            <button
                                @click="openCreateChannelModal()"
                                class="rounded-md p-1.5 text-zinc-400 transition duration-150 hover:bg-white/10 hover:text-white active:scale-95"
                                title="Create Channel"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.85" d="M12 4v16m8-8H4"/>
                                </svg>
                            </button>
                        </template>
                        <button
                            @click="openNewMessageView()"
                            :class="composingNew ? 'bg-white/15 text-white' : 'text-zinc-400 hover:bg-white/10 hover:text-white'"
                            class="rounded-md p-1.5 transition duration-150 active:scale-95"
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
                        placeholder="Find a conversation..."
                        class="w-full rounded-lg border border-white/[0.08] bg-white/[0.04] px-3 py-1.5 text-xs text-zinc-100 placeholder-zinc-500 transition duration-150 focus:border-white/20 focus:bg-white/[0.08] focus:outline-none"
                    />
                </div>

                <!-- Scrollable Lists -->
                <div class="relay-scroll flex-1 overflow-y-auto px-2 py-2 space-y-4">
                    <!-- Drafts & sent (separated with hr) -->
                    <div>
                        <button
                            @click="openDraftsView()"
                            :style="viewingDrafts ? 'background-color: var(--relay-primary);' : ''"
                            :class="viewingDrafts ? 'text-white font-medium shadow-xs' : 'text-zinc-300 hover:bg-white/[0.06] hover:text-white'"
                            class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13.5px] transition-all duration-150 active:scale-[0.99]"
                        >
                            <span class="flex items-center gap-2">
                                <svg class="h-4 w-4 shrink-0 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                </svg>
                                <span>Drafts &amp; sent</span>
                            </span>
                            <span
                                x-show="(drafts.length + scheduled.length) > 0"
                                class="flex items-center gap-1 text-[11px] font-medium text-zinc-400"
                            >
                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                </svg>
                                <span x-text="drafts.length + scheduled.length"></span>
                            </span>
                        </button>
                        <hr class="mt-3 border-white/[0.07]" />
                    </div>

                    <!-- Channels -->
                    <div x-show="railTab === 'home'" x-transition.opacity.duration.150ms>
                        <div class="group mb-1 flex items-center justify-between rounded-md px-2 py-1 transition hover:bg-white/[0.05]">
                            <button
                                @click="channelsExpanded = !channelsExpanded"
                                class="flex flex-1 items-center gap-1.5 text-left text-[12px] font-medium text-zinc-400 transition group-hover:text-zinc-200"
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
                            <template x-if="currentUser.is_admin">
                                <button
                                    @click.stop="openCreateChannelModal()"
                                    class="rounded p-0.5 text-zinc-400 opacity-0 transition duration-150 hover:bg-white/10 hover:text-white group-hover:opacity-100"
                                    title="Create channel"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                    </svg>
                                </button>
                            </template>
                        </div>

                        <div x-show="channelsExpanded" x-transition.opacity.duration.150ms class="space-y-0.5">
                            <template x-for="channel in filteredChannels()" :key="'ch-' + channel.id">
                                <button
                                    @click="selectChannel(channel)"
                                    :style="!composingNew && activeType === 'channel' && activeId === channel.id ? 'background-color: var(--relay-primary);' : ''"
                                    :class="!composingNew && activeType === 'channel' && activeId === channel.id
                                        ? 'text-white font-medium shadow-xs'
                                        : 'text-zinc-400 hover:bg-white/[0.06] hover:text-zinc-100'"
                                    class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13.5px] transition-all duration-150 active:scale-[0.99]"
                                >
                                    <span class="flex items-center gap-2 min-w-0">
                                        <template x-if="channel.visibility === 'private'">
                                            <svg class="h-3.5 w-3.5 shrink-0 opacity-75" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                            </svg>
                                        </template>
                                        <template x-if="channel.visibility !== 'private'">
                                            <span class="w-3.5 shrink-0 text-center font-mono text-[13px] opacity-75">#</span>
                                        </template>
                                        <span class="truncate" x-text="channel.name"></span>
                                    </span>
                                    <span class="ml-2 flex shrink-0 items-center gap-1.5">
                                        <svg
                                            x-show="hasDraftFor('channel', channel.id)"
                                            class="h-3 w-3 text-zinc-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Has draft"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                        <span
                                            x-show="channel.unread_count > 0"
                                            style="background-color: var(--relay-accent);"
                                            class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none text-white"
                                            x-text="channel.unread_count"
                                        ></span>
                                    </span>
                                </button>
                            </template>

                            <template x-if="currentUser.is_admin">
                                <button
                                    @click="openCreateChannelModal()"
                                    class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-[13px] text-zinc-500 transition duration-150 hover:bg-white/[0.05] hover:text-zinc-200"
                                >
                                    <span class="flex h-4 w-4 items-center justify-center rounded bg-white/[0.08] text-xs">+</span>
                                    <span>Add channel</span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Direct Messages -->
                    <div>
                        <div class="group mb-1 flex items-center justify-between rounded-md px-2 py-1 transition hover:bg-white/[0.05]">
                            <button
                                @click="dmsExpanded = !dmsExpanded"
                                class="flex flex-1 items-center gap-1.5 text-left text-[12px] font-medium text-zinc-400 transition group-hover:text-zinc-200"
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
                                class="rounded p-0.5 text-zinc-400 opacity-0 transition duration-150 hover:bg-white/10 hover:text-white group-hover:opacity-100"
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
                                    :style="!composingNew && activeType === 'dm' && activeId === dm.id ? 'background-color: var(--relay-primary);' : ''"
                                    :class="!composingNew && activeType === 'dm' && activeId === dm.id
                                        ? 'text-white font-medium shadow-xs'
                                        : 'text-zinc-400 hover:bg-white/[0.06] hover:text-zinc-100'"
                                    class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13.5px] transition-all duration-150 active:scale-[0.99]"
                                >
                                    <span class="flex items-center gap-2.5 min-w-0">
                                        <span class="relative shrink-0">
                                            <span
                                                :style="`background-color: ${avatarColor(dm.other_user.id)}`"
                                                class="flex h-5 w-5 items-center justify-center rounded-md text-[10px] font-semibold text-white"
                                                x-text="dm.other_user.initials"
                                            ></span>
                                            <span class="absolute -bottom-0.5 -right-0.5 h-2 w-2 rounded-full border border-[#15171b] bg-emerald-400"></span>
                                        </span>
                                        <span class="truncate" x-text="dm.other_user.name"></span>
                                    </span>
                                    <span class="ml-2 flex shrink-0 items-center gap-1.5">
                                        <svg
                                            x-show="hasDraftFor('dm', dm.id)"
                                            class="h-3 w-3 text-zinc-400"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                                            title="Has draft"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                        </svg>
                                        <span
                                            x-show="dm.unread_count > 0"
                                            style="background-color: var(--relay-accent);"
                                            class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none text-white"
                                            x-text="dm.unread_count"
                                        ></span>
                                    </span>
                                </button>
                            </template>

                            <button
                                @click="openNewMessageView()"
                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-[13px] text-zinc-500 transition duration-150 hover:bg-white/[0.05] hover:text-zinc-200"
                            >
                                <span class="flex h-4 w-4 items-center justify-center rounded bg-white/[0.08] text-xs">+</span>
                                <span>New message</span>
                            </button>
                        </div>
                    </div>
                </div>
                </div>

                <!-- Dedicated DMs Inbox View (railTab === 'dms') -->
                <div x-show="railTab === 'dms'" x-cloak class="flex flex-1 flex-col overflow-hidden">
                    <div class="flex h-12 shrink-0 items-center justify-between border-b border-white/[0.06] px-4">
                        <span class="text-[15px] font-bold tracking-tight text-white">Direct messages</span>
                        <div class="flex items-center gap-2.5">
                            <label class="flex cursor-pointer items-center gap-1.5 text-xs text-zinc-400">
                                <span>Unreads</span>
                                <button
                                    type="button"
                                    @click="dmUnreadsOnly = !dmUnreadsOnly"
                                    :class="dmUnreadsOnly ? 'bg-[#007a5a]' : 'bg-white/15'"
                                    class="relative inline-flex h-4 w-7 items-center rounded-full transition-colors duration-150"
                                >
                                    <span
                                        :class="dmUnreadsOnly ? 'translate-x-3.5' : 'translate-x-0.5'"
                                        class="inline-block h-3 w-3 transform rounded-full bg-white transition-transform duration-150"
                                    ></span>
                                </button>
                            </label>
                            <button
                                @click="openNewMessageView()"
                                class="rounded-md p-1.5 text-zinc-400 transition hover:bg-white/10 hover:text-white"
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
                            class="w-full rounded-lg border border-white/[0.08] bg-white/[0.04] px-3 py-1.5 text-xs text-zinc-100 placeholder-zinc-500 transition focus:border-white/20 focus:bg-white/[0.08] focus:outline-none"
                        />
                    </div>

                    <div class="relay-scroll flex-1 divide-y divide-white/[0.06] overflow-y-auto">
                        <template x-for="dm in dmsInboxList()" :key="'inbox-dm-' + dm.id">
                            <button
                                @click="selectDm(dm)"
                                :class="!composingNew && !viewingDrafts && activeType === 'dm' && activeId === dm.id ? 'bg-white/[0.08]' : 'hover:bg-white/[0.04]'"
                                class="flex w-full items-start gap-3 px-4 py-3 text-left transition-colors duration-150"
                            >
                                <div class="relative mt-0.5 shrink-0">
                                    <template x-if="dm.other_user.avatar">
                                        <img :src="dm.other_user.avatar" :alt="dm.other_user.name" class="h-9 w-9 rounded-lg object-cover" />
                                    </template>
                                    <template x-if="!dm.other_user.avatar">
                                        <div
                                            :style="`background-color: ${avatarColor(dm.other_user.id)}`"
                                            class="flex h-9 w-9 items-center justify-center rounded-lg text-xs font-semibold text-white"
                                            x-text="dm.other_user.initials"
                                        ></div>
                                    </template>
                                    <span class="absolute -bottom-0.5 -right-0.5 h-2.5 w-2.5 rounded-full border-2 border-[#15171b] bg-emerald-400"></span>
                                </div>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="truncate text-[13.5px] font-semibold text-white" x-text="dm.other_user.name"></span>
                                        <span class="shrink-0 text-[11px] text-zinc-500" x-text="formatLocalShortDateOrTime(dm.last_message?.created_at)"></span>
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between gap-2">
                                        <p class="truncate text-xs text-zinc-400">
                                            <template x-if="dm.last_message">
                                                <span>
                                                    <span x-show="dm.last_message.sender_id === currentUser.id" class="text-zinc-500">You: </span>
                                                    <span x-text="dm.last_message.body"></span>
                                                </span>
                                            </template>
                                            <template x-if="!dm.last_message">
                                                <span class="italic text-zinc-500">No messages yet</span>
                                            </template>
                                        </p>
                                        <span
                                            x-show="dm.unread_count > 0"
                                            style="background-color: var(--relay-accent);"
                                            class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-semibold tabular-nums leading-none text-white"
                                            x-text="dm.unread_count"
                                        ></span>
                                    </div>
                                </div>
                            </button>
                        </template>

                        <div x-show="dmsInboxList().length === 0" class="px-4 py-12 text-center text-xs text-zinc-500">
                            No direct messages found.
                        </div>
                    </div>
                </div>
            </aside>

            <!-- Main Chat Canvas -->
            <main class="flex flex-1 flex-col bg-[#1a1d21] min-w-0">
                <!-- Drafts & Sent Full-Pane View -->
                <template x-if="viewingDrafts">
                    <div class="flex flex-1 flex-col overflow-hidden" x-transition.opacity.duration.150ms>
                        <header class="flex h-12 shrink-0 items-center justify-between border-b border-white/[0.07] px-5">
                            <h1 class="text-[15px] font-bold text-white">Drafts &amp; sent</h1>
                            <button
                                @click="openNewMessageView()"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.04] px-2.5 py-1 text-xs font-medium text-zinc-300 transition hover:bg-white/10 hover:text-white"
                            >
                                New message
                            </button>
                        </header>

                        <!-- Tabs: Drafts | Scheduled | Sent -->
                        <div class="flex shrink-0 items-center gap-4 border-b border-white/[0.07] px-5">
                            <button
                                @click="draftsTab = 'drafts'"
                                :class="draftsTab === 'drafts' ? 'border-white text-white' : 'border-transparent text-zinc-400 hover:text-zinc-200'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Drafts <span class="ml-1 text-zinc-500" x-text="drafts.length"></span>
                            </button>
                            <button
                                @click="draftsTab = 'scheduled'"
                                :class="draftsTab === 'scheduled' ? 'border-white text-white' : 'border-transparent text-zinc-400 hover:text-zinc-200'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Scheduled <span class="ml-1 text-zinc-500" x-text="scheduled.length"></span>
                            </button>
                            <button
                                @click="draftsTab = 'sent'"
                                :class="draftsTab === 'sent' ? 'border-white text-white' : 'border-transparent text-zinc-400 hover:text-zinc-200'"
                                class="border-b-2 py-2.5 text-xs font-medium transition"
                            >
                                Sent
                            </button>
                        </div>

                        <div class="relay-scroll flex-1 overflow-y-auto p-5 space-y-3">
                            <!-- Drafts List -->
                            <template x-if="draftsTab === 'drafts'">
                                <div class="space-y-2.5">
                                    <div x-show="drafts.length === 0" class="py-16 text-center text-xs text-zinc-500">
                                        No saved drafts yet.
                                    </div>
                                    <template x-for="d in drafts" :key="'dr-' + d.id">
                                        <div class="flex items-center justify-between gap-4 rounded-xl border border-white/10 bg-[#15171b] p-4 transition hover:border-white/20">
                                            <div class="min-w-0 flex-1 cursor-pointer" @click="openDraftInThread(d)">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-xs font-semibold text-white" x-text="draftTargetLabel(d)"></span>
                                                    <span class="text-[11px] text-zinc-500" x-text="formatLocalTime(d.updated_at)"></span>
                                                </div>
                                                <p class="mt-1 truncate text-sm text-zinc-300" x-text="d.body"></p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <button @click="openDraftInThread(d)" class="rounded-lg border border-white/10 px-2.5 py-1 text-xs text-zinc-300 hover:bg-white/10">Edit</button>
                                                <button @click="sendDraftItemNow(d)" style="background-color: #007a5a;" class="rounded-lg px-2.5 py-1 text-xs font-medium text-white hover:opacity-90">Send</button>
                                                <button @click="deleteDraftItem(d)" class="rounded-lg px-2 py-1 text-xs text-zinc-400 hover:bg-red-500/15 hover:text-red-400">Delete</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <!-- Scheduled List -->
                            <template x-if="draftsTab === 'scheduled'">
                                <div class="space-y-2.5">
                                    <div x-show="scheduled.length === 0" class="py-16 text-center text-xs text-zinc-500">
                                        No scheduled messages. Use the dropdown next to Send to schedule one.
                                    </div>
                                    <template x-for="s in scheduled" :key="'sc-' + s.id">
                                        <div class="flex items-center justify-between gap-4 rounded-xl border border-white/10 bg-[#15171b] p-4 transition hover:border-white/20">
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-2">
                                                    <span class="text-xs font-semibold text-white" x-text="draftTargetLabel(s)"></span>
                                                    <span class="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[10px] font-medium text-indigo-300" x-text="'Scheduled: ' + formatLocalDateTime(s.scheduled_at)"></span>
                                                </div>
                                                <p class="mt-1 truncate text-sm text-zinc-300" x-text="s.body"></p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <button @click="sendDraftItemNow(s)" style="background-color: #007a5a;" class="rounded-lg px-2.5 py-1 text-xs font-medium text-white hover:opacity-90">Send now</button>
                                                <button @click="deleteDraftItem(s)" class="rounded-lg px-2 py-1 text-xs text-zinc-400 hover:bg-red-500/15 hover:text-red-400">Cancel</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <!-- Sent List -->
                            <template x-if="draftsTab === 'sent'">
                                <div class="space-y-2.5">
                                    <div x-show="sentMessages.length === 0" class="py-16 text-center text-xs text-zinc-500">
                                        No sent messages yet.
                                    </div>
                                    <template x-for="sm in sentMessages" :key="'sm-' + sm.id">
                                        <div class="rounded-xl border border-white/10 bg-[#15171b] p-4">
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-semibold text-white" x-text="draftTargetLabel(sm)"></span>
                                                <span class="text-[11px] text-zinc-500" x-text="formatLocalDateLabel(sm.created_at) + ' · ' + formatLocalTime(sm.created_at)"></span>
                                            </div>
                                            <p class="mt-1 text-sm text-zinc-300" x-text="sm.body"></p>
                                        </div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- Inline "New message" View (Slack-style) -->
                <template x-if="!viewingDrafts && composingNew">
                    <div class="flex flex-1 flex-col overflow-hidden" x-transition.opacity.duration.150ms>
                        <header class="flex h-12 shrink-0 items-center justify-between border-b border-white/[0.07] px-5">
                            <h1 class="text-[15px] font-bold text-white">New message</h1>
                            <button
                                @click="composingNew = false"
                                class="rounded-lg p-1 text-zinc-400 transition hover:bg-white/10 hover:text-white"
                                title="Close"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </header>

                        <!-- To: Input Bar -->
                        <div class="relative border-b border-white/[0.07] px-5 py-2.5">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-medium text-zinc-400">To:</span>
                                <input
                                    type="text"
                                    x-ref="newMsgInput"
                                    x-model="userSearch"
                                    @input.debounce.200ms="searchUsers()"
                                    @keydown.escape="composingNew = false"
                                    placeholder="#a-channel, @somebody, or somebody@example.com"
                                    class="w-full bg-transparent text-sm text-white placeholder-zinc-500 focus:outline-none"
                                />
                            </div>
                        </div>

                        <!-- Matching Channels & People List -->
                        <div class="relay-scroll flex-1 overflow-y-auto p-4">
                            <div class="mx-auto max-w-3xl rounded-xl border border-white/10 bg-[#15171b] p-1.5 shadow-xl">
                                <template x-for="ch in newMessageChannels()" :key="'nm-ch-' + ch.id">
                                    <button
                                        @click="selectChannel(ch)"
                                        class="flex w-full items-center justify-between rounded-lg px-3.5 py-2.5 text-left transition duration-100 hover:bg-white/[0.07]"
                                    >
                                        <span class="flex items-center gap-2.5">
                                            <span class="flex h-6 w-6 items-center justify-center rounded-md bg-white/[0.08] font-mono text-xs text-zinc-300" x-text="ch.visibility === 'private' ? '🔒' : '#'"></span>
                                            <span class="text-sm font-medium text-white" x-text="ch.name"></span>
                                        </span>
                                        <span class="rounded border border-white/10 px-1.5 py-0.5 text-[10px] text-zinc-400">Channel</span>
                                    </button>
                                </template>

                                <template x-for="u in userResults" :key="'nm-u-' + u.id">
                                    <button
                                        @click="startDmWith(u)"
                                        class="flex w-full items-center justify-between rounded-lg px-3.5 py-2.5 text-left transition duration-100 hover:bg-white/[0.07]"
                                    >
                                        <span class="flex items-center gap-2.5 min-w-0">
                                            <template x-if="u.avatar">
                                                <img :src="u.avatar" :alt="u.name" class="h-6 w-6 shrink-0 rounded-md object-cover" />
                                            </template>
                                            <template x-if="!u.avatar">
                                                <span
                                                    :style="`background-color: ${avatarColor(u.id)}`"
                                                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-[10px] font-semibold text-white"
                                                    x-text="u.initials"
                                                ></span>
                                            </template>
                                            <span class="truncate text-sm font-medium text-white" x-text="u.name"></span>
                                            <span class="truncate text-xs text-zinc-400" x-text="u.email || ''"></span>
                                        </span>
                                        <span class="rounded border border-white/10 px-1.5 py-0.5 text-[10px] text-zinc-400">Person</span>
                                    </button>
                                </template>

                                <div
                                    x-show="newMessageChannels().length === 0 && userResults.length === 0"
                                    class="py-10 text-center text-xs text-zinc-500"
                                >
                                    No matching channels or people found.
                                </div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Active Channel / DM View -->
                <template x-if="!viewingDrafts && !composingNew">
                    <div class="flex flex-1 flex-col overflow-hidden">
                        <!-- Channel / DM Header -->
                        <header class="flex h-12 shrink-0 items-center justify-between border-b border-white/[0.07] px-4 lg:px-5">
                            <template x-if="activeItem">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <template x-if="activeType === 'channel'">
                                        <span class="text-base font-semibold text-zinc-400" x-text="activeItem.visibility === 'private' ? '🔒' : '#'"></span>
                                    </template>
                                    <template x-if="activeType === 'dm'">
                                        <div
                                            :style="`background-color: ${avatarColor(activeItem.other_user?.id || 1)}`"
                                            class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-[10px] font-semibold text-white"
                                            x-text="activeItem.other_user?.initials || '?'"
                                        ></div>
                                    </template>

                                    <h1 class="truncate text-[15px] font-bold tracking-tight text-white" x-text="activeTitle()"></h1>

                                    <template x-if="activeType === 'channel' && activeItem.post_policy === 'admins_only'">
                                        <span class="shrink-0 rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-medium text-amber-300 ring-1 ring-amber-500/30">
                                            Announcements
                                        </span>
                                    </template>

                                    <p
                                        x-show="activeType === 'channel' && activeItem.description"
                                        class="hidden truncate pl-1 text-xs text-zinc-400 md:block"
                                        x-text="activeItem.description"
                                    ></p>
                                </div>
                            </template>

                            <template x-if="!activeItem">
                                <h1 class="text-[15px] font-bold text-white">{{ $theme['app_name'] ?? 'Relay' }}</h1>
                            </template>

                            <div class="flex items-center gap-2">
                                <template x-if="currentUser.is_admin && activeType === 'channel' && activeItem">
                                    <button
                                        @click="openEditChannelModal(activeItem)"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.04] px-2.5 py-1 text-xs font-medium text-zinc-300 transition duration-150 hover:bg-white/10 hover:text-white active:scale-95"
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
                        <div x-show="activeItem" class="flex shrink-0 items-center gap-1 border-b border-white/[0.07] px-4 lg:px-5">
                            <button
                                @click="activeTab = 'messages'"
                                :class="activeTab === 'messages' ? 'border-white text-white' : 'border-transparent text-zinc-400 hover:text-zinc-200'"
                                class="flex items-center gap-1.5 border-b-2 px-2.5 py-2 text-xs font-medium transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                </svg>
                                <span>Messages</span>
                            </button>
                            <button
                                @click="activeTab = 'pins'"
                                :class="activeTab === 'pins' ? 'border-white text-white' : 'border-transparent text-zinc-400 hover:text-zinc-200'"
                                class="flex items-center gap-1.5 border-b-2 px-2.5 py-2 text-xs font-medium transition"
                            >
                                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 3l5 5-4 4v5l-3-3-6 6-2-2 6-6-3-3h5l4-4z"/>
                                </svg>
                                <span>Pins</span>
                                <span
                                    x-show="pinnedMessages().length > 0"
                                    class="rounded-full bg-white/10 px-1.5 py-0.2 text-[10px] tabular-nums text-zinc-300"
                                    x-text="pinnedMessages().length"
                                ></span>
                            </button>
                        </div>

                        <!-- Empty State -->
                        <div x-show="!activeItem" class="flex flex-1 flex-col items-center justify-center p-8 text-center">
                            <div
                                style="background-color: var(--relay-primary);"
                                class="mb-4 flex h-12 w-12 items-center justify-center rounded-2xl text-xl font-bold text-white shadow-lg"
                            >
                                {{ mb_strtoupper(mb_substr($theme['app_name'] ?? 'Relay', 0, 1)) }}
                            </div>
                            <h2 class="text-base font-semibold text-white">Welcome to {{ $theme['app_name'] ?? 'Relay' }}</h2>
                            <p class="mt-1 max-w-xs text-xs text-zinc-400">
                                Select a channel or start a direct message from the sidebar.
                            </p>
                        </div>

                        <!-- Pins Tab View -->
                        <div
                            x-show="activeItem && activeTab === 'pins'"
                            class="relay-scroll flex-1 overflow-y-auto p-5"
                        >
                            <div x-show="pinnedMessages().length === 0" class="flex flex-col items-center justify-center py-16 text-center">
                                <p class="text-sm font-medium text-zinc-300">No pinned messages yet</p>
                                <p class="mt-1 text-xs text-zinc-500">Hover any message and click the pin icon to pin it here.</p>
                            </div>

                            <div class="mx-auto max-w-3xl space-y-3">
                                <template x-for="pmsg in pinnedMessages()" :key="'pin-' + pmsg.id">
                                    <div class="rounded-xl border border-white/10 bg-[#15171b] p-4">
                                        <div class="flex items-start justify-between gap-3">
                                            <div class="flex items-center gap-2.5">
                                                <div
                                                    :style="`background-color: ${avatarColor(pmsg.sender_id)}`"
                                                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-[11px] font-semibold text-white"
                                                    x-text="pmsg.sender.initials"
                                                ></div>
                                                <div>
                                                    <span class="text-sm font-semibold text-white" x-text="pmsg.sender.name"></span>
                                                    <span class="ml-2 text-[11px] text-zinc-500" x-text="formatLocalDateLabel(pmsg.created_at) + ' · ' + formatLocalTime(pmsg.created_at)"></span>
                                                </div>
                                            </div>
                                            <button
                                                @click="togglePinMessage(pmsg)"
                                                class="rounded-md border border-white/10 px-2 py-1 text-[11px] text-zinc-400 transition hover:bg-white/10 hover:text-white"
                                            >
                                                Unpin
                                            </button>
                                        </div>
                                        <div class="mt-2.5 text-[14px] leading-relaxed text-zinc-200"><span class="whitespace-pre-wrap break-words" x-html="formatMessageBody(pmsg.body)"></span></div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Message Feed -->
                        <div
                            x-show="activeItem && activeTab === 'messages'"
                            x-ref="messageFeed"
                            class="relay-scroll flex-1 overflow-y-auto py-4"
                        >
                            <div x-show="loadingMessages" class="flex items-center justify-center py-12 text-xs text-zinc-500">
                                Loading messages...
                            </div>

                            <div x-show="!loadingMessages && messages.length === 0" class="flex flex-col items-center justify-center py-16 text-center">
                                <p class="text-sm font-medium text-zinc-300">No messages yet</p>
                                <p class="mt-1 text-xs text-zinc-500">Start the conversation below.</p>
                            </div>

                            <div>
                                <template x-for="(msg, index) in messages" :key="'msg-' + msg.id">
                                    <div class="relay-msg-enter">
                                        <!-- Date Divider Pill -->
                                        <div x-show="shouldShowDateDivider(index)" class="my-4 flex items-center gap-3 px-5">
                                            <div class="h-px flex-1 bg-white/[0.08]"></div>
                                            <span class="rounded-full border border-white/10 bg-[#1a1d21] px-3 py-0.5 text-[11px] font-medium text-zinc-300" x-text="formatLocalDateLabel(msg.created_at)"></span>
                                            <div class="h-px flex-1 bg-white/[0.08]"></div>
                                        </div>

                                        <!-- Message Row -->
                                        <div
                                            :class="isGroupedWithPrevious(index) ? 'py-0.5' : 'mt-2.5 py-1.5'"
                                            class="group relative flex items-start gap-3 px-5 transition-colors duration-100 hover:bg-white/[0.03]"
                                        >
                                            <!-- Hover Action Pill (Top-Right) -->
                                            <div class="pointer-events-none absolute right-5 -top-3 z-10 flex items-center gap-0.5 rounded-lg border border-white/10 bg-[#222529] p-0.5 opacity-0 shadow-lg transition-all duration-150 group-hover:pointer-events-auto group-hover:opacity-100">
                                                <button
                                                    @click="togglePinMessage(msg)"
                                                    :class="msg.is_pinned ? 'text-amber-400' : 'text-zinc-400 hover:text-white'"
                                                    class="rounded-md p-1.5 transition hover:bg-white/10"
                                                    :title="msg.is_pinned ? 'Unpin message' : 'Pin message'"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 3l5 5-4 4v5l-3-3-6 6-2-2 6-6-3-3h5l4-4z"/>
                                                    </svg>
                                                </button>

                                                <button
                                                    @click="copyMessage(msg)"
                                                    class="rounded-md p-1.5 text-zinc-400 transition hover:bg-white/10 hover:text-white"
                                                    :title="copiedId === msg.id ? 'Copied!' : 'Copy text'"
                                                >
                                                    <template x-if="copiedId === msg.id">
                                                        <svg class="h-3.5 w-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                    </template>
                                                    <template x-if="copiedId !== msg.id">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                                        </svg>
                                                    </template>
                                                </button>

                                                <template x-if="msg.sender_id === currentUser.id">
                                                    <button
                                                        @click="startEditMessage(msg)"
                                                        class="rounded-md p-1.5 text-zinc-400 transition hover:bg-white/10 hover:text-white"
                                                        title="Edit message"
                                                    >
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                                        </svg>
                                                    </button>
                                                </template>

                                                <template x-if="msg.sender_id === currentUser.id || currentUser.is_admin">
                                                    <button
                                                        @click="deleteMessage(msg)"
                                                        class="rounded-md p-1.5 text-zinc-400 transition hover:bg-red-500/15 hover:text-red-400"
                                                        title="Delete message"
                                                    >
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                        </svg>
                                                    </button>
                                                </template>
                                            </div>

                                            <!-- Left Avatar or Hover Timestamp -->
                                            <template x-if="!isGroupedWithPrevious(index)">
                                                <div class="mt-0.5 w-9 shrink-0">
                                                    <template x-if="msg.sender.avatar">
                                                        <img :src="msg.sender.avatar" :alt="msg.sender.name" class="h-9 w-9 rounded-lg object-cover" />
                                                    </template>
                                                    <template x-if="!msg.sender.avatar">
                                                        <div
                                                            :style="`background-color: ${avatarColor(msg.sender_id)}`"
                                                            class="flex h-9 w-9 items-center justify-center rounded-lg text-white shadow-xs"
                                                            :title="msg.sender.name"
                                                        >
                                                            <span class="text-xs font-semibold" x-text="msg.sender.initials"></span>
                                                        </div>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="isGroupedWithPrevious(index)">
                                                <div class="flex w-9 shrink-0 items-center justify-end pt-1">
                                                    <span class="hidden whitespace-nowrap text-[10px] tabular-nums text-zinc-500 group-hover:inline" x-text="formatLocalTime(msg.created_at)"></span>
                                                </div>
                                            </template>

                                            <!-- Message Content or Inline Edit Box -->
                                            <div class="min-w-0 flex-1">
                                                <div x-show="!isGroupedWithPrevious(index)" class="flex items-baseline gap-2">
                                                    <span class="text-[14px] font-semibold text-white" x-text="msg.sender.name"></span>
                                                    <span class="text-[11px] tabular-nums text-zinc-500" x-text="formatLocalTime(msg.created_at)"></span>
                                                    <span x-show="msg.is_pinned" class="rounded bg-amber-500/15 px-1.5 py-0.2 text-[10px] font-medium text-amber-300">Pinned</span>
                                                </div>

                                                <!-- Normal Rendered Message -->
                                                <template x-if="editingMessageId !== msg.id">
                                                    <div class="mt-0.5 break-words text-[14px] leading-relaxed text-zinc-200 select-text"><span class="whitespace-pre-wrap" x-html="formatMessageBody(msg.body)"></span><span x-show="msg.edited_at" class="ml-1 text-[11px] text-zinc-500">(edited)</span></div>
                                                </template>

                                                <!-- Inline Edit Form -->
                                                <template x-if="editingMessageId === msg.id">
                                                    <div class="mt-1 rounded-xl border border-white/15 bg-[#222529] p-2.5">
                                                        <textarea
                                                            x-model="editingBody"
                                                            @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); saveEditMessage(msg); }"
                                                            @keydown.escape="cancelEditMessage()"
                                                            rows="2"
                                                            class="w-full resize-none bg-transparent text-sm text-white focus:outline-none"
                                                        ></textarea>
                                                        <div class="mt-2 flex items-center justify-end gap-2">
                                                            <button
                                                                type="button"
                                                                @click="cancelEditMessage()"
                                                                class="rounded-lg border border-white/10 px-2.5 py-1 text-xs text-zinc-300 hover:bg-white/5"
                                                            >
                                                                Cancel
                                                            </button>
                                                            <button
                                                                type="button"
                                                                @click="saveEditMessage(msg)"
                                                                style="background-color: var(--relay-primary);"
                                                                class="rounded-lg px-2.5 py-1 text-xs font-medium text-white hover:opacity-90"
                                                            >
                                                                Save Changes
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Slack-Style Rich Composer -->
                        <div x-show="activeItem && activeTab === 'messages'" class="shrink-0 px-4 pb-4 pt-1 lg:px-5">
                            <template x-if="activeType === 'channel' && activeItem && !activeItem.can_post">
                                <div class="rounded-xl border border-white/[0.08] bg-[#222529] px-4 py-3 text-center text-xs text-zinc-400">
                                    This channel is read-only. Only authorized members can post here.
                                </div>
                            </template>

                            <template x-if="activeType === 'dm' || (activeType === 'channel' && activeItem && activeItem.can_post)">
                                <form
                                    @submit.prevent="sendMessage()"
                                    class="relative rounded-xl border border-white/10 bg-[#222529] transition duration-150 focus-within:border-white/25 focus-within:shadow-lg"
                                >
                                    <!-- Formatting Toolbar (toggled by Aa) -->
                                    <div
                                        x-show="showFormattingBar"
                                        x-transition.opacity.duration.150ms
                                        class="flex flex-wrap items-center gap-0.5 px-2.5 pt-2 pb-0.5"
                                    >
                                        <button type="button" @click="wrapSelection('**', '**')" class="flex h-7 w-7 items-center justify-center rounded-md text-xs font-bold text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Bold">B</button>
                                        <button type="button" @click="wrapSelection('*', '*')" class="flex h-7 w-7 items-center justify-center rounded-md font-serif text-xs italic text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Italic">I</button>
                                        <button type="button" @click="wrapSelection('__', '__')" class="flex h-7 w-7 items-center justify-center rounded-md text-xs underline underline-offset-2 text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Underline">U</button>
                                        <button type="button" @click="wrapSelection('~~', '~~')" class="flex h-7 w-7 items-center justify-center rounded-md text-xs line-through text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Strikethrough">S</button>
                                        <span class="mx-1.5 h-4 w-px bg-white/10"></span>
                                        <button type="button" @click="insertLink()" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Link">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="prefixLine('1. ')" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Ordered list">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M4 14h2l-2 3h2"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="prefixLine('- ')" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Bulleted list">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M9 6h11M9 12h11M9 18h11M5 6h.01M5 12h.01M5 18h.01"/>
                                            </svg>
                                        </button>
                                        <span class="mx-1.5 h-4 w-px bg-white/10"></span>
                                        <button type="button" @click="prefixLine('> ')" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Blockquote">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M4 6v12M9 7h11M9 12h9M9 17h11"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="wrapSelection('`', '`')" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Inline code">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/>
                                            </svg>
                                        </button>
                                        <button type="button" @click="wrapSelection('```\n', '\n```')" class="flex h-7 w-7 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/10 hover:text-zinc-100" title="Code block">
                                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                            </svg>
                                        </button>
                                    </div>

                                    <!-- Textarea -->
                                    <div class="px-3.5 pt-2.5 pb-1">
                                        <textarea
                                            x-ref="composerInput"
                                            x-model="draft"
                                            @input="autoResize($event.target)"
                                            @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendMessage(); }"
                                            rows="1"
                                            :placeholder="composerPlaceholder()"
                                            class="relay-scroll max-h-36 min-h-[36px] w-full resize-none bg-transparent text-[14px] text-zinc-100 placeholder-zinc-500 focus:outline-none"
                                        ></textarea>
                                    </div>

                                    <!-- Bottom Action Bar -->
                                    <div class="relative flex items-center justify-between px-2.5 py-1.5">
                                        <div class="flex items-center gap-0.5">
                                            <!-- Toggle Formatting (Aa) -->
                                            <button
                                                type="button"
                                                @click="showFormattingBar = !showFormattingBar"
                                                :class="showFormattingBar ? 'bg-white/15 text-white' : 'text-zinc-400 hover:bg-white/10 hover:text-white'"
                                                class="rounded-md px-2 py-1 text-xs font-semibold underline decoration-zinc-500 underline-offset-2 transition"
                                                title="Toggle formatting"
                                            >
                                                Aa
                                            </button>

                                            <!-- Emoji Picker Button -->
                                            <div class="relative" @click.away="showEmojiPicker = false">
                                                <button
                                                    type="button"
                                                    @click="showEmojiPicker = !showEmojiPicker; showMentionPicker = false"
                                                    :class="showEmojiPicker ? 'bg-white/15 text-white' : 'text-zinc-400 hover:bg-white/10 hover:text-white'"
                                                    class="rounded-md p-1.5 transition"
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
                                                        class="relay-emoji dark"
                                                        @emoji-click="insertAtCursor($event.detail.unicode); showEmojiPicker = false"
                                                    ></emoji-picker>
                                                </div>
                                            </div>

                                            <!-- @ Mention Button -->
                                            <div class="relative" @click.away="showMentionPicker = false">
                                                <button
                                                    type="button"
                                                    @click="toggleMentionPicker()"
                                                    :class="showMentionPicker ? 'bg-white/15 text-white' : 'text-zinc-400 hover:bg-white/10 hover:text-white'"
                                                    class="rounded-md px-2 py-1 text-xs font-semibold transition"
                                                    title="Mention someone"
                                                >
                                                    @
                                                </button>

                                                <div
                                                    x-show="showMentionPicker"
                                                    x-cloak
                                                    x-transition.opacity.duration.150ms
                                                    class="relay-scroll absolute bottom-9 left-0 z-40 max-h-52 w-56 overflow-y-auto rounded-xl border border-white/10 bg-[#1e2025] p-1.5 shadow-2xl"
                                                >
                                                    <template x-for="u in allUsers" :key="'m-' + u.id">
                                                        <button
                                                            type="button"
                                                            @click="insertAtCursor('@' + u.name + ' '); showMentionPicker = false"
                                                            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs text-zinc-200 transition hover:bg-white/10"
                                                        >
                                                            <span
                                                                :style="`background-color: ${avatarColor(u.id)}`"
                                                                class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-[9px] font-semibold text-white"
                                                                x-text="u.initials"
                                                            ></span>
                                                            <span class="truncate" x-text="u.name"></span>
                                                        </button>
                                                    </template>
                                                    <div x-show="allUsers.length === 0" class="px-3 py-2 text-xs text-zinc-500">
                                                        No users available
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1.5">
                                            <!-- Draft Pencil Icon + Popover -->
                                            <div
                                                class="relative"
                                                x-show="currentThreadDrafts().length > 0 || draft.trim().length > 0"
                                                @click.away="showDraftPopover = false"
                                            >
                                                <button
                                                    type="button"
                                                    @click="showDraftPopover = !showDraftPopover; showScheduleMenu = false"
                                                    :class="currentThreadDrafts().length > 0 ? 'text-sky-400 hover:bg-white/10' : 'text-zinc-400 hover:bg-white/10 hover:text-white'"
                                                    class="rounded-md p-1.5 transition"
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
                                                    class="absolute bottom-9 right-0 z-40 w-64 overflow-hidden rounded-xl border border-white/10 bg-[#1e2025] shadow-2xl"
                                                >
                                                    <div x-show="currentThreadDrafts().length > 0" class="border-b border-white/[0.08] p-1.5">
                                                        <p class="px-2.5 py-1 text-[11px] font-medium text-zinc-400">Drafts in this conversation</p>
                                                        <template x-for="td in currentThreadDrafts()" :key="'td-' + td.id">
                                                            <button
                                                                type="button"
                                                                @click="loadDraftIntoComposer(td); showDraftPopover = false"
                                                                class="flex w-full items-center gap-2 rounded-lg px-2.5 py-1.5 text-left text-xs text-sky-400 transition hover:bg-white/10"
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
                                                            class="w-full rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-white transition hover:bg-white/10 disabled:opacity-40"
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
                                                    :style="draft.trim() ? 'background-color: #007a5a;' : ''"
                                                    :class="draft.trim() ? 'text-white hover:opacity-90' : 'text-zinc-500 bg-transparent'"
                                                    class="inline-flex h-7 w-7 items-center justify-center rounded-l-lg transition duration-150 active:scale-95 disabled:cursor-not-allowed"
                                                    title="Send message"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 24 24">
                                                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                                                    </svg>
                                                </button>
                                                <button
                                                    type="button"
                                                    :disabled="sending || !draft.trim()"
                                                    @click="showScheduleMenu = !showScheduleMenu; showDraftPopover = false"
                                                    :style="draft.trim() ? 'background-color: #007a5a;' : ''"
                                                    :class="draft.trim() ? 'border-l border-black/20 text-white hover:opacity-90' : 'text-zinc-500 bg-transparent'"
                                                    class="inline-flex h-7 w-5 items-center justify-center rounded-r-lg transition duration-150 disabled:cursor-not-allowed"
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
                                                    class="absolute bottom-9 right-0 z-40 w-60 overflow-hidden rounded-xl border border-white/10 bg-[#1e2025] shadow-2xl"
                                                >
                                                    <div class="p-1.5 space-y-0.5">
                                                        <p class="px-2.5 py-1 text-[11px] font-medium text-zinc-400">Schedule message</p>
                                                        <template x-for="opt in schedulePresets()" :key="opt.label">
                                                            <button
                                                                type="button"
                                                                @click="scheduleMessageAt(opt.iso); showScheduleMenu = false"
                                                                class="flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-zinc-200 transition hover:bg-white/10"
                                                                x-text="opt.label"
                                                            ></button>
                                                        </template>
                                                    </div>
                                                    <div class="border-t border-white/[0.08] p-1.5">
                                                        <button
                                                            type="button"
                                                            @click="openCustomScheduleModal(); showScheduleMenu = false"
                                                            class="w-full rounded-lg px-2.5 py-1.5 text-left text-xs font-medium text-zinc-200 transition hover:bg-white/10"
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
                </template>
            </main>
        </div>
    </div>

    <!-- Custom Schedule Time Modal -->
    <div
        x-show="showCustomScheduleModal"
        x-cloak
        x-transition.opacity.duration.150ms
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/65 p-4 backdrop-blur-[2px]"
    >
        <div @click.away="showCustomScheduleModal = false" class="w-full max-w-sm rounded-2xl border border-white/10 bg-[#1e2025] p-5 shadow-2xl">
            <h3 class="text-sm font-semibold text-white">Schedule message</h3>
            <p class="mt-1 text-xs text-zinc-400">Choose a date and time to send this message.</p>
            <input
                type="datetime-local"
                x-model="customScheduleAt"
                class="mt-3 w-full rounded-xl border border-white/10 bg-[#15171b] px-3 py-2 text-sm text-white focus:border-white/25 focus:outline-none"
            />
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" @click="showCustomScheduleModal = false" class="rounded-xl border border-white/10 px-3.5 py-1.5 text-xs text-zinc-300 hover:bg-white/5">Cancel</button>
                <button
                    type="button"
                    @click="if (customScheduleAt) { scheduleMessageAt(new Date(customScheduleAt).toISOString()); showCustomScheduleModal = false; }"
                    style="background-color: #007a5a;"
                    class="rounded-xl px-3.5 py-1.5 text-xs font-medium text-white hover:opacity-90"
                >
                    Schedule
                </button>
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
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/65 p-4 backdrop-blur-[2px]"
    >
        <div
            @click.away="showChannelModal = false"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            class="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#1e2025] shadow-2xl"
        >
            <div class="flex items-center justify-between border-b border-white/[0.08] px-5 py-3.5">
                <h3 class="text-sm font-semibold text-white" x-text="channelForm.id ? 'Channel settings' : 'Create a channel'"></h3>
                <button @click="showChannelModal = false" class="rounded-lg p-1 text-zinc-400 transition hover:bg-white/10 hover:text-white">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form @submit.prevent="saveChannel()" class="relay-scroll flex-1 overflow-y-auto p-5 space-y-4">
                <div>
                    <label class="block text-xs font-medium text-zinc-400">Name</label>
                    <input
                        type="text"
                        required
                        x-model="channelForm.name"
                        placeholder="e.g. announcements, dev-team"
                        class="mt-1.5 w-full rounded-xl border border-white/10 bg-white/[0.05] px-3.5 py-2 text-sm text-white placeholder-zinc-500 focus:border-white/25 focus:outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-400">Description</label>
                    <input
                        type="text"
                        x-model="channelForm.description"
                        placeholder="What is this channel about?"
                        class="mt-1.5 w-full rounded-xl border border-white/10 bg-white/[0.05] px-3.5 py-2 text-sm text-white placeholder-zinc-500 focus:border-white/25 focus:outline-none"
                    />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-400">Visibility</label>
                        <select x-model="channelForm.visibility" class="mt-1.5 w-full rounded-xl border border-white/10 bg-[#15171b] px-3 py-2 text-sm text-white focus:border-white/25 focus:outline-none">
                            <option value="public">Public (Everyone)</option>
                            <option value="private">Private (Permissions)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-400">Who can post</label>
                        <select x-model="channelForm.post_policy" class="mt-1.5 w-full rounded-xl border border-white/10 bg-[#15171b] px-3 py-2 text-sm text-white focus:border-white/25 focus:outline-none">
                            <option value="all_members">All Members</option>
                            <option value="admins_only">Admins Only</option>
                            <option value="selected">Selected Permissions</option>
                        </select>
                    </div>
                </div>

                <!-- Granular Permissions -->
                <div x-show="channelForm.visibility === 'private' || channelForm.post_policy === 'selected'" class="border-t border-white/[0.08] pt-4">
                    <div class="mb-2.5 flex items-center justify-between">
                        <span class="text-xs font-medium text-zinc-300">Access &amp; posting rules</span>
                        <button type="button" @click="addPermissionRow()" class="text-xs font-medium text-indigo-400 hover:text-indigo-300">
                            + Add rule
                        </button>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(perm, idx) in channelForm.permissions" :key="'perm-' + idx">
                            <div class="flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.03] p-2">
                                <select x-model="perm.target_type" class="rounded-lg border border-white/10 bg-[#15171b] px-2 py-1 text-xs text-white">
                                    <option value="role">Role</option>
                                    <option value="department">Department</option>
                                    <option value="user">User</option>
                                </select>

                                <select x-model.number="perm.target_id" class="flex-1 rounded-lg border border-white/10 bg-[#15171b] px-2 py-1 text-xs text-white">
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

                                <label class="flex items-center gap-1 text-xs text-zinc-300">
                                    <input type="checkbox" x-model="perm.can_view" class="rounded border-white/20 bg-transparent" /> View
                                </label>
                                <label class="flex items-center gap-1 text-xs text-zinc-300">
                                    <input type="checkbox" x-model="perm.can_post" class="rounded border-white/20 bg-transparent" /> Post
                                </label>

                                <button type="button" @click="channelForm.permissions.splice(idx, 1)" class="px-1 text-sm text-zinc-500 hover:text-red-400">
                                    &times;
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-white/[0.08] pt-4">
                    <button
                        x-show="channelForm.id"
                        type="button"
                        @click="archiveChannel(channelForm.id)"
                        class="text-xs font-medium text-red-400 hover:text-red-300"
                    >
                        Archive channel
                    </button>
                    <div class="ml-auto flex items-center gap-2">
                        <button type="button" @click="showChannelModal = false" class="rounded-xl border border-white/10 px-4 py-2 text-xs font-medium text-zinc-300 transition hover:bg-white/5">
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

    const avatarPalette = [
        '#4f46e5', '#0284c7', '#059669', '#d97706',
        '#dc2626', '#7c3aed', '#db2777', '#0d9488',
    ];

    return {
        currentUser: initial.current_user,
        channels: initial.channels || [],
        conversations: initial.conversations || [],
        roles: roles || [],
        departments: departments || [],
        allUsers: [],
        sidebarOpen: false,
        sidebarFilter: '',
        dmFilter: '',
        dmUnreadsOnly: false,
        searchFocused: false,
        railTab: 'home',
        channelsExpanded: true,
        dmsExpanded: true,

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
        draftsTab: 'drafts',
        drafts: initial.drafts || [],
        scheduled: initial.scheduled || [],
        sentMessages: [],
        activeDraftId: null,
        showDraftPopover: false,
        showScheduleMenu: false,
        showCustomScheduleModal: false,
        customScheduleAt: '',
        userSearch: '',
        userResults: [],

        editingMessageId: null,
        editingBody: '',
        copiedId: null,

        showFormattingBar: true,
        showEmojiPicker: false,
        showMentionPicker: false,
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

        init() {
            this.initEcho();

            if (this.channels.length > 0) {
                this.selectChannel(this.channels[0]);
            } else if (this.conversations.length > 0) {
                this.selectDm(this.conversations[0]);
            }

            if (Array.isArray(data.drafts)) {
                this.drafts = data.drafts;
            }
            if (Array.isArray(data.scheduled)) {
                this.scheduled = data.scheduled;
            }
            this.subscribeAll();
            this.startLiveSync();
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
            return this.conversations.filter((d) => (d.other_user?.name || '').toLowerCase().includes(q));
        },

        dmsInboxList() {
            const q = this.dmFilter.trim().toLowerCase();
            return this.conversations.filter((d) => {
                if (this.dmUnreadsOnly && !(d.unread_count > 0)) return false;
                if (!q) return true;
                return (d.other_user?.name || '').toLowerCase().includes(q);
            });
        },

        newMessageChannels() {
            const q = this.userSearch.trim().replace(/^#/, '').toLowerCase();
            if (!q) return this.channels.slice(0, 5);
            return this.channels.filter((c) => c.name.toLowerCase().includes(q));
        },

        formatLocalTime(iso) {
            if (!iso) return '';
            return new Date(iso).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        },

        formatLocalDateLabel(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            const now = new Date();
            const startOf = (dt) => new Date(dt.getFullYear(), dt.getMonth(), dt.getDate()).getTime();
            const diffDays = Math.round((startOf(now) - startOf(d)) / 86400000);
            if (diffDays === 0) return 'Today';
            if (diffDays === 1) return 'Yesterday';
            return d.toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
        },

        formatLocalDateTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            return d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ', ' + this.formatLocalTime(iso);
        },

        formatLocalShortDateOrTime(iso) {
            if (!iso) return '';
            const label = this.formatLocalDateLabel(iso);
            if (label === 'Today') return this.formatLocalTime(iso);
            if (label === 'Yesterday') return 'Yesterday';
            return new Date(iso).toLocaleDateString([], { month: 'short', day: 'numeric' });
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
            return `Message ${this.activeItem.other_user?.name || ''}`;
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
                return dm ? dm.other_user.name : 'Direct Message';
            }
            return 'Message';
        },

        async openDraftsView() {
            this.viewingDrafts = true;
            this.composingNew = false;
            this.sidebarOpen = false;
            const data = await this.fetchJson(`${baseUrl}/drafts`);
            this.drafts = data.drafts || [];
            this.scheduled = data.scheduled || [];
            this.sentMessages = data.sent || [];
        },

        async saveCurrentAsDraft() {
            const body = this.draft.trim();
            if (!body || !this.activeItem) return;
            const payload = {
                body,
                status: 'draft',
                channel_id: this.activeType === 'channel' ? this.activeId : null,
                conversation_id: this.activeType === 'dm' ? this.activeId : null,
            };
            const data = this.activeDraftId
                ? await this.fetchJson(`${baseUrl}/drafts/${this.activeDraftId}`, { method: 'PATCH', body: JSON.stringify({ body }) })
                : await this.fetchJson(`${baseUrl}/drafts`, { method: 'POST', body: JSON.stringify(payload) });

            if (data.draft) {
                this.drafts = this.drafts.filter((d) => d.id !== data.draft.id);
                this.drafts.unshift(data.draft);
            }
            this.draft = '';
            this.activeDraftId = null;
        },

        loadDraftIntoComposer(d) {
            this.draft = d.body;
            this.activeDraftId = d.id;
            this.$nextTick(() => this.$refs.composerInput?.focus());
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

        async sendDraftItemNow(item) {
            await this.fetchJson(`${baseUrl}/drafts/${item.id}/send`, { method: 'POST' });
            this.drafts = this.drafts.filter((d) => d.id !== item.id);
            this.scheduled = this.scheduled.filter((s) => s.id !== item.id);
            if (this.viewingDrafts) {
                await this.openDraftsView();
            }
        },

        async deleteDraftItem(item) {
            await this.fetchJson(`${baseUrl}/drafts/${item.id}`, { method: 'DELETE' });
            this.drafts = this.drafts.filter((d) => d.id !== item.id);
            this.scheduled = this.scheduled.filter((s) => s.id !== item.id);
        },

        schedulePresets() {
            const now = new Date();
            const laterToday = new Date(now);
            laterToday.setHours(now.getHours() < 17 ? 17 : 21, 0, 0, 0);
            if (laterToday <= now) {
                laterToday.setHours(now.getHours() + 1, 0, 0, 0);
            }

            const tomorrow = new Date(now);
            tomorrow.setDate(now.getDate() + 1);
            tomorrow.setHours(9, 0, 0, 0);

            const monday = new Date(now);
            const diff = (8 - monday.getDay()) % 7 || 7;
            monday.setDate(monday.getDate() + diff);
            monday.setHours(9, 0, 0, 0);

            const fmtTime = (d) => d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            return [
                { label: `Later today at ${fmtTime(laterToday)}`, iso: laterToday.toISOString() },
                { label: 'Tomorrow at 9:00 AM', iso: tomorrow.toISOString() },
                { label: 'Monday at 9:00 AM', iso: monday.toISOString() },
            ];
        },

        openCustomScheduleModal() {
            const d = new Date(Date.now() + 60 * 60 * 1000);
            const pad = (n) => String(n).padStart(2, '0');
            this.customScheduleAt = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
            this.showCustomScheduleModal = true;
        },

        async scheduleMessageAt(iso) {
            const body = this.draft.trim();
            if (!body || !this.activeItem) return;
            const payload = {
                body,
                status: 'scheduled',
                scheduled_at: iso,
                channel_id: this.activeType === 'channel' ? this.activeId : null,
                conversation_id: this.activeType === 'dm' ? this.activeId : null,
            };
            const data = await this.fetchJson(`${baseUrl}/drafts`, {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            if (data.draft) {
                this.scheduled.push(data.draft);
            }
            if (this.activeDraftId) {
                await this.fetchJson(`${baseUrl}/drafts/${this.activeDraftId}`, { method: 'DELETE' }, true);
                this.drafts = this.drafts.filter((d) => d.id !== this.activeDraftId);
                this.activeDraftId = null;
            }
            this.draft = '';
        },

        pinnedMessages() {
            return this.messages.filter((m) => Boolean(m.is_pinned));
        },

        async togglePinMessage(msg) {
            const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}/pin`, {
                method: 'POST',
            });
            if (data.message) {
                const idx = this.messages.findIndex((m) => m.id === msg.id);
                if (idx !== -1) this.messages[idx] = data.message;
            }
        },

        insertLink() {
            const url = prompt('Enter URL (https://...):');
            if (!url) return;
            this.wrapSelection('[', `](${url})`);
        },

        formatMessageBody(body) {
            const escaped = String(body || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');

            return escaped
                .replace(/```([\s\S]*?)```/g, '<pre class="my-1 overflow-x-auto rounded-lg bg-black/40 p-2.5 font-mono text-xs text-zinc-200"><code>$1</code></pre>')
                .replace(/`([^`]+)`/g, '<code class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[12.5px] text-amber-300">$1</code>')
                .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener" class="text-indigo-400 underline hover:text-indigo-300">$1</a>')
                .replace(/\*\*([^*]+)\*\*/g, '<strong class="font-semibold text-white">$1</strong>')
                .replace(/__([^_]+)__/g, '<span class="underline">$1</span>')
                .replace(/\*([^*]+)\*/g, '<em class="italic">$1</em>')
                .replace(/~~([^~]+)~~/g, '<del class="line-through opacity-75">$1</del>')
                .replace(/^&gt;\s?(.*)$/gm, '<span class="block border-l-2 border-zinc-500 pl-2.5 text-zinc-300">$1</span>');
        },

        wrapSelection(prefix, suffix) {
            const el = this.$refs.composerInput;
            if (!el) return;
            const start = el.selectionStart ?? this.draft.length;
            const end = el.selectionEnd ?? this.draft.length;
            const selected = this.draft.slice(start, end) || 'text';
            this.draft = this.draft.slice(0, start) + prefix + selected + suffix + this.draft.slice(end);
            this.$nextTick(() => {
                el.focus();
                el.setSelectionRange(start + prefix.length, start + prefix.length + selected.length);
            });
        },

        prefixLine(prefix) {
            const el = this.$refs.composerInput;
            this.draft = this.draft ? `${this.draft}\n${prefix}` : prefix;
            this.$nextTick(() => el?.focus());
        },

        insertAtCursor(text) {
            const el = this.$refs.composerInput;
            if (!el) {
                this.draft += text;
                return;
            }
            const start = el.selectionStart ?? this.draft.length;
            const end = el.selectionEnd ?? this.draft.length;
            this.draft = this.draft.slice(0, start) + text + this.draft.slice(end);
            this.$nextTick(() => {
                el.focus();
                const pos = start + text.length;
                el.setSelectionRange(pos, pos);
            });
        },

        async toggleMentionPicker() {
            this.showEmojiPicker = false;
            this.showMentionPicker = !this.showMentionPicker;
            if (this.showMentionPicker) {
                await this.ensureAllUsersLoaded();
            }
        },

        copyMessage(msg) {
            navigator.clipboard?.writeText(msg.body || '');
            this.copiedId = msg.id;
            setTimeout(() => {
                if (this.copiedId === msg.id) this.copiedId = null;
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
            const data = await this.fetchJson(`${baseUrl}/messages/${msg.id}`, {
                method: 'PATCH',
                body: JSON.stringify({ body }),
            });
            if (data.message) {
                const idx = this.messages.findIndex((m) => m.id === msg.id);
                if (idx !== -1) this.messages[idx] = data.message;
            }
            this.cancelEditMessage();
        },

        async deleteMessage(msg) {
            await this.fetchJson(`${baseUrl}/messages/${msg.id}`, {
                method: 'DELETE',
            });
            this.messages = this.messages.filter((m) => m.id !== msg.id);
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
            setInterval(async () => {
                if (document.hidden) return;

                try {
                    const data = await this.fetchJson(`${baseUrl}/bootstrap`, {}, true);
                    this.mergeBootstrap(data);

                    if (!this.echoConnected && !this.composingNew && this.activeItem) {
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
            if (Array.isArray(data.drafts)) {
                this.drafts = data.drafts;
            }
            if (Array.isArray(data.scheduled)) {
                this.scheduled = data.scheduled;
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
            if (!this.composingNew && this.activeType === type && this.activeId === targetId) {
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
                return this.activeItem.name;
            }
            return this.activeItem.other_user?.name || 'Direct Message';
        },

        async selectChannel(channel) {
            this.viewingDrafts = false;
            this.composingNew = false;
            this.activeDraftId = null;
            this.activeTab = 'messages';
            this.activeType = 'channel';
            this.activeId = channel.id;
            this.activeItem = channel;
            this.sidebarOpen = false;
            channel.unread_count = 0;

            await this.loadMessages(`${baseUrl}/channels/${channel.id}/messages`);
        },

        async selectDm(dm) {
            this.viewingDrafts = false;
            this.composingNew = false;
            this.activeDraftId = null;
            this.activeTab = 'messages';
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
                if (this.activeDraftId) {
                    await this.fetchJson(`${baseUrl}/drafts/${this.activeDraftId}`, { method: 'DELETE' }, true);
                    this.drafts = this.drafts.filter((d) => d.id !== this.activeDraftId);
                    this.activeDraftId = null;
                }
                this.draft = '';
                if (this.$refs.composerInput) {
                    this.$refs.composerInput.style.height = 'auto';
                }
                this.scrollToBottom();
            } finally {
                this.sending = false;
            }
        },

        async openNewMessageView() {
            this.viewingDrafts = false;
            this.composingNew = true;
            this.sidebarOpen = false;
            this.userSearch = '';
            await this.searchUsers();
            this.$nextTick(() => this.$refs.newMsgInput?.focus());
        },

        async searchUsers() {
            const q = encodeURIComponent(this.userSearch.replace(/^@/, '').trim());
            const data = await this.fetchJson(`${baseUrl}/users?q=${q}`);
            this.userResults = data.users || [];
        },

        async startDmWith(user) {
            const data = await this.fetchJson(`${baseUrl}/dms`, {
                method: 'POST',
                body: JSON.stringify({ user_id: user.id }),
            });
            this.composingNew = false;

            let dm = this.conversations.find((c) => c.id === data.conversation.id);
            if (!dm) {
                dm = data.conversation;
                this.conversations.unshift(dm);
                if (Array.isArray(data.drafts)) {
                this.drafts = data.drafts;
            }
            if (Array.isArray(data.scheduled)) {
                this.scheduled = data.scheduled;
            }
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
                if (Array.isArray(data.drafts)) {
                this.drafts = data.drafts;
            }
            if (Array.isArray(data.scheduled)) {
                this.scheduled = data.scheduled;
            }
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
