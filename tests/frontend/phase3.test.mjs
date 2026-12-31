import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

const bladePath = path.resolve(process.cwd(), 'resources/views/index.blade.php');
const bladeSource = fs.readFileSync(bladePath, 'utf8');

function extractRelayAppFactory() {
    const startIdx = bladeSource.indexOf('function relayApp()');
    const endIdx = bladeSource.indexOf('</script>', startIdx);
    assert.ok(startIdx !== -1 && endIdx !== -1, 'Could not locate relayApp() script block in index.blade.php');

    let script = bladeSource.slice(startIdx, endIdx);

    const jsonReplacements = new Map([
        ['@json($bootstrap)', '(__fixtures.bootstrap)'],
        ['@json($roles)', '(__fixtures.roles)'],
        ['@json($departments)', '(__fixtures.departments)'],
        ["@json(rtrim(route('relay.index'), '/'))", '"/relay"'],
        ['@json($broadcasting)', '(__fixtures.broadcasting)'],
        ["@json($presenceConfig ?? ['heartbeat_interval_seconds' => 25])", '(__fixtures.presenceConfig)'],
        ["@json($logoutUrl ?? route('relay.logout', [], false))", '"/relay/logout"'],
        ["@json(config('broadcasting.connections.reverb.key'))", 'null'],
        ["@json(config('broadcasting.connections.reverb.options.host'))", 'null'],
        ["@json(config('broadcasting.connections.reverb.options.port'))", 'null'],
        ["@json(config('broadcasting.connections.reverb.options.scheme'))", 'null'],
    ]);

    for (const [token, value] of jsonReplacements.entries()) {
        script = script.replaceAll(token, value);
    }

    return new Function('__fixtures', 'document', 'window', 'navigator', 'fetch', 'FormData', `
        ${script}
        return relayApp();
    `);
}

function createHarness(overrides = {}) {
    const fetchCalls = [];
    const scrolledIds = [];
    const windowListeners = new Map();
    const documentListeners = new Map();

    const latestMessages = Array.from({ length: 10 }, (_, idx) => ({
        id: 51 + idx,
        channel_id: 10,
        sender_id: idx % 2 === 0 ? 1 : 2,
        body: `Recent message #${51 + idx}`,
        is_pinned: idx === 7, // id 58
        created_at: '2026-12-31T10:00:00Z',
        sender: { id: idx % 2 === 0 ? 1 : 2, name: idx % 2 === 0 ? 'Alice' : 'Bob', initials: idx % 2 === 0 ? 'A' : 'B' },
    }));

    const offscreenPin = {
        id: 5,
        channel_id: 10,
        sender_id: 2,
        body: 'Important kickoff pin #5',
        is_pinned: true,
        created_at: '2026-12-30T09:00:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const inWindowPin = latestMessages[7]; // id 58

    const fixtures = {
        bootstrap: {
            current_user: { id: 1, name: 'Alice', email: 'alice@example.com', initials: 'A', is_admin: true, can_invite: true, presence: 'active' },
            presences: {
                1: { user_id: 1, presence: 'active' },
                2: { user_id: 2, presence: 'away', status_emoji: '☕', status_text: 'Break' },
                3: { user_id: 3, presence: 'dnd' },
            },
            workspace: { id: 'ws-1', name: 'Orbi', initials: 'O', member_count: 3, online_count: 2 },
            workspaces: [{ id: 'ws-1', name: 'Orbi', is_current: true }],
            departments: [],
            channels: [
                {
                    id: 10,
                    name: 'general',
                    description: 'Company wide announcements',
                    visibility: 'public',
                    post_policy: 'all_members',
                    can_post: true,
                    unread_count: 0,
                    is_member: true,
                    member_role: 'owner',
                    member_count: 2,
                    can_join: false,
                    can_leave: false,
                    leave_blocked_reason: 'You are the last owner/admin of this channel.',
                    notification_level: 'all',
                },
                {
                    id: 11,
                    name: 'random',
                    description: '',
                    visibility: 'public',
                    post_policy: 'all_members',
                    can_post: true,
                    unread_count: 0,
                    is_member: true,
                    member_role: 'member',
                    member_count: 2,
                    can_join: false,
                    can_leave: true,
                    leave_blocked_reason: null,
                    notification_level: 'all',
                },
            ],
            browsable_channels: [],
            conversations: [
                {
                    id: 20,
                    is_group: true,
                    created_by: 1,
                    display_name: 'Launch Squad',
                    participant_count: 3,
                    notification_level: 'all',
                    participants: [
                        { id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com' },
                        { id: 3, name: 'Charlie', initials: 'C', email: 'charlie@example.com' },
                    ],
                    other_user: { id: 2, name: 'Bob', initials: 'B' },
                    unread_count: 0,
                },
                {
                    id: 21,
                    is_group: false,
                    display_name: 'Bob',
                    participant_count: 2,
                    notification_level: 'all',
                    participants: [{ id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com' }],
                    other_user: { id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com', is_admin: false },
                    unread_count: 0,
                },
            ],
            drafts: [],
            scheduled: [],
            ...(overrides.bootstrap || {}),
        },
        roles: [],
        departments: [],
        broadcasting: { enabled: false, channel_prefix: 'relay' },
        presenceConfig: { heartbeat_interval_seconds: 25 },
    };

    const mockDocument = {
        hidden: false,
        querySelector: () => ({ getAttribute: () => 'csrf' }),
        getElementById: (id) => {
            if (!id.startsWith('relay-msg-')) return null;
            return {
                id,
                scrollIntoView: () => {
                    scrolledIds.push(Number(id.replace('relay-msg-', '')));
                },
            };
        },
        addEventListener: (evt, cb) => { documentListeners.set(evt, cb); },
        removeEventListener: (evt, cb) => {
            if (documentListeners.get(evt) === cb) documentListeners.delete(evt);
        },
    };

    const mockWindow = {
        location: { protocol: 'http:', hostname: 'localhost', assign: () => {} },
        addEventListener: (evt, cb) => { windowListeners.set(evt, cb); },
        removeEventListener: (evt, cb) => {
            if (windowListeners.get(evt) === cb) windowListeners.delete(evt);
        },
    };

    const mockNavigator = { sendBeacon: () => true };
    class MockFormData {}

    const defaultResponder = async (url, options = {}) => {
        if (url === '/relay/channels/10/messages') {
            return { ok: true, status: 200, json: async () => ({ messages: latestMessages, has_more_older: true, has_more_newer: false, can_post: true }) };
        }
        if (url === '/relay/channels/10/messages?around_id=5') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: [
                        { id: 4, channel_id: 10, sender_id: 1, body: 'Msg 4', created_at: '2026-12-30T08:59:00Z', sender: { id: 1, name: 'Alice', initials: 'A' } },
                        offscreenPin,
                        { id: 6, channel_id: 10, sender_id: 1, body: 'Msg 6', created_at: '2026-12-30T09:01:00Z', sender: { id: 1, name: 'Alice', initials: 'A' } },
                    ],
                    has_more_older: true,
                    has_more_newer: true,
                    target_id: 5,
                    can_post: true,
                }),
            };
        }
        if (url.startsWith('/relay/channels/10/messages?before_id=')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: [
                        { id: 1, channel_id: 10, sender_id: 1, body: 'Msg 1', created_at: '2026-12-30T08:00:00Z', sender: { id: 1, name: 'Alice', initials: 'A' } },
                    ],
                    has_more_older: false,
                    has_more_newer: true,
                    can_post: true,
                }),
            };
        }
        if (url.startsWith('/relay/channels/10/messages?after_id=')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: latestMessages,
                    has_more_older: true,
                    has_more_newer: false,
                    can_post: true,
                }),
            };
        }
        if (url === '/relay/channels/10/pins') {
            return { ok: true, status: 200, json: async () => ({ pins: [inWindowPin, offscreenPin] }) };
        }
        if (url === '/relay/channels/11/messages') {
            return { ok: true, status: 200, json: async () => ({ messages: [], has_more_older: false, has_more_newer: false, can_post: true }) };
        }
        if (url === '/relay/channels/11/pins') {
            return { ok: true, status: 200, json: async () => ({ pins: [] }) };
        }
        if (url === '/relay/channels/10/members') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    can_manage_roles: true,
                    members: [
                        { id: 1, name: 'Alice', initials: 'A', role: 'owner', presence: 'active' },
                        { id: 2, name: 'Bob', initials: 'B', role: 'member', presence: 'away' },
                    ],
                }),
            };
        }
        if (url === '/relay/channels/11/members') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    can_manage_roles: false,
                    members: [
                        { id: 1, name: 'Alice', initials: 'A', role: 'member', presence: 'active' },
                        { id: 2, name: 'Bob', initials: 'B', role: 'owner', presence: 'away' },
                    ],
                }),
            };
        }
        if (url === '/relay/channels/11/leave') {
            return { ok: true, status: 200, json: async () => ({ ok: true, channel_id: 11 }) };
        }
        if (url.match(/\/(channels|dms)\/\d+\/notifications$/) && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return { ok: true, status: 200, json: async () => ({ ok: true, notification_level: body.notification_level }) };
        }
        if (url.match(/\/dms\/\d+\/messages$/)) {
            return { ok: true, status: 200, json: async () => ({ messages: [], has_more_older: false, has_more_newer: false }) };
        }
        if (url.match(/\/dms\/\d+\/pins$/)) {
            return { ok: true, status: 200, json: async () => ({ pins: [] }) };
        }
        return { ok: true, status: 200, json: async () => ({ ok: true }) };
    };

    const mockFetch = async (url, options = {}) => {
        fetchCalls.push({ url, options });
        if (overrides.fetchHandler) {
            const custom = await overrides.fetchHandler(url, options);
            if (custom) return custom;
        }
        return defaultResponder(url, options);
    };

    const factory = extractRelayAppFactory();
    const app = factory(fixtures, mockDocument, mockWindow, mockNavigator, mockFetch, MockFormData);
    app.$nextTick = (fn) => { if (typeof fn === 'function') fn(); };
    app.$refs = {
        messageFeed: { scrollHeight: 400, scrollTop: 100 },
        composerInput: { style: {}, focus() {} },
        newMsgInput: { focus() {} },
        detailsDrawerCloseBtn: { focus() {} },
    };

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 123;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls, scrolledIds, windowListeners, documentListeners, offscreenPin, inWindowPin };
}

test('Blade template includes accessible clickable header, slide-over details drawer, and radio controls', () => {
    assert.match(bladeSource, /aria-label="Open conversation details"/);
    assert.match(bladeSource, /aria-label="Conversation details"/);
    assert.match(bladeSource, /role="radiogroup" aria-label="Conversation notification preferences"/);
    assert.match(bladeSource, /role="radio"/);
    assert.match(bladeSource, /Jump to message/);
});

test('details drawer renders channel, group DM, and 1-to-1 DM details and handles member fetch error', async () => {
    const { app } = createHarness();

    // 1. Channel drawer
    await app.openDetailsDrawer();
    assert.equal(app.showDetailsDrawer, true);
    assert.equal(app.drawerMembersList().length, 2);
    assert.equal(app.drawerMembersList()[0].role, 'owner');
    assert.match(app.detailsDrawerSubtitle(), /Public channel/);

    // 2. Group DM drawer
    await app.selectDm(app.conversations[0]);
    await app.openDetailsDrawer();
    assert.equal(app.drawerMembersList().length, 3);
    assert.equal(app.drawerMembersList()[0].role, 'owner');
    assert.match(app.detailsDrawerSubtitle(), /Group DM/);

    // 3. 1-to-1 DM drawer
    await app.selectDm(app.conversations[1]);
    await app.openDetailsDrawer();
    assert.equal(app.drawerMembersList().length, 2);
    assert.equal(app.drawerMembersList()[0].name, 'Bob');
    assert.match(app.detailsDrawerSubtitle(), /Direct message/);

    // Escape closes drawer
    app.closeAllMenus();
    assert.equal(app.showDetailsDrawer, false);

    // Channel members API error state
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url === '/relay/channels/10/members') {
                return { ok: false, status: 500, json: async () => ({ message: 'Members unavailable' }) };
            }
            return null;
        },
    });
    await failing.app.openDetailsDrawer();
    assert.equal(failing.app.drawerMembersError, 'Members unavailable');
    assert.equal(failing.app.drawerMembersList().length, 0);
});

test('notification preference updates optimistically across channel/DM and rolls back on API failure', async () => {
    const { app, fetchCalls } = createHarness();

    await app.openDetailsDrawer();
    await app.setNotificationPreference('mentions');
    assert.equal(app.currentNotificationLevel(), 'mentions');
    assert.equal(app.channels[0].notification_level, 'mentions');

    await app.toggleMuteConversation();
    assert.equal(app.currentNotificationLevel(), 'muted');
    assert.equal(app.channels[0].notification_level, 'muted');

    await app.toggleMuteConversation();
    assert.equal(app.currentNotificationLevel(), 'all');

    // DM notification persistence
    await app.selectDm(app.conversations[1]);
    await app.setNotificationPreference('muted');
    assert.equal(app.conversations[1].notification_level, 'muted');
    assert.ok(fetchCalls.some((c) => c.url === '/relay/dms/21/notifications'));

    // Rollback on failure
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url.endsWith('/notifications')) {
                return { ok: false, status: 500, json: async () => ({ message: 'Preference save failed' }) };
            }
            return null;
        },
    });
    await failing.app.setNotificationPreference('muted');
    assert.equal(failing.app.currentNotificationLevel(), 'all');
    assert.equal(failing.app.channels[0].notification_level, 'all');
    assert.equal(failing.app.toastMessage, 'Preference save failed');
    assert.equal(failing.app.toastType, 'error');
});

test('leave channel flow from drawer removes channel and falls back cleanly', async () => {
    const { app } = createHarness();

    await app.selectChannel(app.channels[1]); // #random (can_leave: true)
    assert.equal(app.activeId, 11);

    app.openLeaveChannelModal(app.activeItem);
    assert.equal(app.showLeaveChannelModal, true);
    await app.confirmLeaveChannel();

    assert.equal(app.showLeaveChannelModal, false);
    assert.equal(app.channels.length, 1);
    assert.equal(app.activeId, 10);
});

test('pins tab jump-to-message handles in-window, off-screen cursor jump, highlight timer, and pagination', async () => {
    const { app, scrolledIds, offscreenPin, inWindowPin } = createHarness();

    // Wait for initial load & pins fetch
    await app.selectChannel(app.channels[0]);
    await app.openPinsTab();
    assert.equal(app.activeTab, 'pins');
    assert.equal(app.pinnedMessages().length, 2);

    // 1. In-window pin jump -> no around_id fetch needed, scrolls & flashes highlight
    await app.jumpToPinnedMessage(inWindowPin);
    assert.equal(app.activeTab, 'messages');
    assert.equal(scrolledIds.at(-1), inWindowPin.id);
    assert.equal(app.highlightedMessageId, inWindowPin.id);

    // 2. Off-screen pin jump -> loads around_id=5 window, sets hasMoreOlder & hasMoreNewer, scrolls & highlights
    await app.openPinsTab();
    await app.jumpToPinnedMessage(offscreenPin);
    assert.equal(app.activeTab, 'messages');
    assert.equal(app.hasMoreOlder, true);
    assert.equal(app.hasMoreNewer, true);
    assert.ok(app.messages.some((m) => m.id === offscreenPin.id));
    assert.equal(scrolledIds.at(-1), offscreenPin.id);
    assert.equal(app.highlightedMessageId, offscreenPin.id);

    // 3. Load older and jump back to latest
    await app.loadOlderMessages();
    assert.equal(app.hasMoreOlder, false);
    assert.equal(app.messages[0].id, 1);

    await app.loadNewerMessages();
    assert.equal(app.hasMoreNewer, false);

    // 4. Failed jump preserves existing messages and displays error toast
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url === '/relay/channels/10/messages?around_id=5') {
                return { ok: false, status: 404, json: async () => ({ message: 'Target message not found in this channel.' }) };
            }
            return null;
        },
    });
    await failing.app.selectChannel(failing.app.channels[0]);
    const beforeCount = failing.app.messages.length;
    await failing.app.jumpToPinnedMessage(offscreenPin);
    assert.equal(failing.app.messages.length, beforeCount);
    assert.equal(failing.app.toastType, 'error');

    app.destroy();
});

test('formatMessageBody blocks XSS attribute injection and destroy cleans up listeners and timers', () => {
    const { app, windowListeners, documentListeners } = createHarness();

    const xssInput = '[click](https://evil.com"onmouseover="alert(1)) <script>alert(1)</script> `[code](https://a.test)` **bold**';
    const rendered = app.formatMessageBody(xssInput);

    assert.ok(!rendered.includes('<script>'));
    assert.ok(!rendered.includes('onmouseover="alert'));
    assert.ok(rendered.includes('&lt;script&gt;'));
    assert.ok(rendered.includes('<strong class="font-semibold text-white">bold</strong>'));
    assert.ok(rendered.includes('<code class="rounded bg-white/10 px-1.5 py-0.5 font-mono text-[12.5px] text-amber-300">[code](https://a.test)</code>'));

    const jsLink = '[bad](javascript:alert(1))';
    assert.ok(!app.formatMessageBody(jsLink).includes('<a '));

    assert.ok(windowListeners.size > 0);
    assert.ok(documentListeners.size > 0);
    app.flashHighlightMessage(58);
    assert.ok(app.highlightTimer !== null);

    app.destroy();
    assert.equal(windowListeners.size, 0);
    assert.equal(documentListeners.size, 0);
    assert.equal(app.highlightTimer, null);
    assert.equal(app.liveSyncInterval, null);
    assert.equal(app.heartbeatInterval, null);
});
