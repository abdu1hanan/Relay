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

    assert.ok(!script.includes('@json('), 'Unreplaced @json directive found in relayApp()');

    return new Function('__fixtures', 'document', 'window', 'navigator', 'fetch', 'FormData', `
        ${script}
        return relayApp();
    `);
}

function createHarness(overrides = {}) {
    const fetchCalls = [];
    const beaconCalls = [];
    const listeners = {};
    let redirectedTo = null;

    const fixtures = {
        bootstrap: {
            current_user: {
                id: 1,
                name: 'Alice Admin',
                email: 'alice@example.com',
                avatar: null,
                initials: 'AA',
                is_admin: true,
                can_invite: true,
                presence: 'active',
                availability: 'active',
                status_text: null,
                status_emoji: null,
                status_expires_at: null,
                notifications_paused: false,
                notifications_paused_until: null,
            },
            presences: {
                1: { user_id: 1, presence: 'active', availability: 'active', status_text: null, status_emoji: null, notifications_paused: false },
                2: { user_id: 2, presence: 'away', availability: 'away', status_text: 'Coffee', status_emoji: '☕', notifications_paused: false },
                3: { user_id: 3, presence: 'offline', availability: 'active', status_text: null, status_emoji: null, notifications_paused: false },
            },
            workspace: { id: 'ws-1', name: 'Orbi HQ', initials: 'OH', member_count: 10, online_count: 2, is_multi_tenant: true },
            workspaces: [
                { id: 'ws-1', name: 'Orbi HQ', initials: 'OH', is_current: true },
                { id: 'ws-2', name: 'Orbi Lab', initials: 'OL', is_current: false },
            ],
            channels: [{ id: 10, name: 'general', visibility: 'public', post_policy: 'all_members', can_post: true, unread_count: 0 }],
            conversations: [{ id: 20, is_group: false, display_name: 'Bob', other_user: { id: 2, name: 'Bob', initials: 'B' }, unread_count: 0 }],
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
        querySelector: () => ({ getAttribute: () => 'test-csrf-token' }),
        addEventListener: (evt, cb) => { listeners[`doc:${evt}`] = cb; },
    };

    const mockWindow = {
        location: { protocol: 'http:', hostname: 'localhost', assign: (url) => { redirectedTo = url; } },
        addEventListener: (evt, cb) => { listeners[`win:${evt}`] = cb; },
    };

    const mockNavigator = {
        sendBeacon: (url, body) => {
            beaconCalls.push({ url, body });
            return true;
        },
    };

    class MockFormData {
        constructor() { this.fields = new Map(); }
        append(k, v) { this.fields.set(k, v); }
        get(k) { return this.fields.get(k); }
    }

    const defaultResponder = async (url, options = {}) => {
        if (url.endsWith('/channels/10/messages')) {
            return { ok: true, status: 200, json: async () => ({ messages: [{ id: 100, sender_id: 2, body: 'Hello', sender: { id: 2, name: 'Bob', initials: 'B' } }], can_post: true }) };
        }
        if (url.endsWith('/presence/availability')) {
            const body = JSON.parse(options.body || '{}');
            return { ok: true, status: 200, json: async () => ({ presence: { user_id: 1, presence: body.availability, availability: body.availability, is_manual_away: body.availability === 'away' } }) };
        }
        if (url.endsWith('/presence/status') && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return { ok: true, status: 200, json: async () => ({ presence: { user_id: 1, presence: 'active', status_emoji: body.status_emoji, status_text: body.status_text, status_expires_at: null } }) };
        }
        if (url.endsWith('/presence/status') && options.method === 'DELETE') {
            return { ok: true, status: 200, json: async () => ({ presence: { user_id: 1, presence: 'active', status_emoji: null, status_text: null, status_expires_at: null } }) };
        }
        if (url.endsWith('/presence/notifications')) {
            const body = JSON.parse(options.body || '{}');
            const paused = body.duration !== 'resume';
            return { ok: true, status: 200, json: async () => ({ presence: { user_id: 1, notifications_paused: paused } }) };
        }
        if (url.endsWith('/profile')) {
            return { ok: true, status: 200, json: async () => ({ current_user: { id: 1, name: 'Alice Renamed', initials: 'AR', avatar: '/relay/avatars/1?v=abc' }, presence: { user_id: 1, presence: 'active' } }) };
        }
        if (url.endsWith('/workspace/switch')) {
            const switchedWs = { id: 'ws-2', name: 'Orbi Lab', initials: 'OL', member_count: 10, online_count: 2, is_multi_tenant: true };
            const switchedList = [{ id: 'ws-1', name: 'Orbi HQ', is_current: false }, { id: 'ws-2', name: 'Orbi Lab', is_current: true }];
            fixtures.bootstrap.workspace = switchedWs;
            fixtures.bootstrap.workspaces = switchedList;
            return { ok: true, status: 200, json: async () => ({ ok: true, workspace: switchedWs, workspaces: switchedList }) };
        }
        if (url.endsWith('/bootstrap')) {
            return { ok: true, status: 200, json: async () => fixtures.bootstrap };
        }
        if (url.startsWith('/relay/users')) {
            return { ok: true, status: 200, json: async () => ({ users: [{ id: 2, name: 'Bob', initials: 'B' }, { id: 3, name: 'Charlie', initials: 'C' }] }) };
        }
        if (url.endsWith('/dms')) {
            return { ok: true, status: 200, json: async () => ({ conversation: { id: 99, is_group: true, display_name: 'Design', participant_count: 3, other_user: { id: 2, name: 'Bob', initials: 'B' }, unread_count: 0 } }) };
        }
        if (url.endsWith('/dms/99/messages')) {
            return { ok: true, status: 200, json: async () => ({ messages: [] }) };
        }
        if (url.endsWith('/invites') && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return { ok: true, status: 201, json: async () => ({ invitation: { id: 55, email: body.email, role: body.role, status: 'pending' } }) };
        }
        if (url.endsWith('/invites')) {
            return { ok: true, status: 200, json: async () => ({ invitations: [] }) };
        }
        if (url.endsWith('/logout')) {
            return { ok: true, status: 200, json: async () => ({ ok: true, redirect: '/login' }) };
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
    app.$refs = { messageFeed: { scrollHeight: 100, scrollTop: 0 }, composerInput: { style: {}, focus() {} }, newMsgInput: { focus() {} } };

    // Stub global timers during unit tests so setInterval doesn't keep Node event loop alive
    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls, beaconCalls, listeners, getRedirect: () => redirectedTo };
}

test('init runs cleanly without ReferenceError and computes live presence indicator classes', () => {
    const { app } = createHarness();

    assert.equal(app.userPresence(1), 'active');
    assert.match(app.presenceDotClass(1), /bg-emerald-400/);

    assert.equal(app.userPresence(2), 'away');
    assert.match(app.presenceDotClass(2), /ring-zinc-400/);
    assert.equal(app.userStatusEmoji(2), '☕');

    assert.equal(app.userPresence(3), 'offline');
    assert.match(app.presenceDotClass(3), /ring-zinc-600/);
});

test('optimistic availability toggle updates immediately and rolls back on failure', async () => {
    const { app } = createHarness();

    await app.toggleAvailability();
    assert.equal(app.userPresence(1), 'away');

    // Now test rollback when API fails
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url.endsWith('/presence/availability')) {
                return { ok: false, status: 500, json: async () => ({ message: 'Server down' }) };
            }
            return null;
        },
    });

    await failing.app.setAvailability('away');
    assert.equal(failing.app.userPresence(1), 'active');
    assert.equal(failing.app.toastMessage, 'Server down');
    assert.equal(failing.app.toastType, 'error');
});

test('custom status, pause notifications, profile edit, and sign out update state cleanly', async () => {
    const { app, getRedirect } = createHarness();

    app.openStatusModal();
    app.statusForm.emoji = '🔥';
    app.statusForm.text = 'On call';
    app.statusForm.expiresIn = '1h';
    await app.saveCustomStatus();
    assert.equal(app.currentUser.status_emoji, '🔥');
    assert.equal(app.currentUser.status_text, 'On call');

    await app.clearCustomStatus();
    assert.equal(app.currentUser.status_text, null);

    await app.pauseNotifications('1h');
    assert.equal(app.currentUser.notifications_paused, true);

    await app.pauseNotifications('resume');
    assert.equal(app.currentUser.notifications_paused, false);

    app.openProfileModal();
    app.profileForm.displayName = 'Alice Renamed';
    await app.saveProfile();
    assert.equal(app.currentUser.name, 'Alice Renamed');
    assert.equal(app.showProfileModal, false);

    await app.signOut();
    assert.equal(getRedirect(), '/login');
});

test('workspace switcher, quick-create "+" menu, group chat, invite, and Escape dismissal work', async () => {
    const { app, beaconCalls, listeners } = createHarness();

    // Workspace menu & switch
    app.toggleWorkspaceMenu();
    assert.equal(app.showWorkspaceMenu, true);
    await app.switchWorkspace({ id: 'ws-2', name: 'Orbi Lab', is_current: false });
    assert.equal(app.workspace.name, 'Orbi Lab');
    assert.equal(app.showWorkspaceMenu, false);

    // Quick-create "+" menu -> Start DM / Group chat
    app.toggleQuickCreateMenu();
    assert.equal(app.showQuickCreateMenu, true);
    await app.quickStartDmOrGroup();
    assert.equal(app.showQuickCreateMenu, false);
    assert.equal(app.composingNew, true);

    // Multi-select users for Group chat
    app.toggleGroupUserSelection({ id: 2, name: 'Bob' });
    app.toggleGroupUserSelection({ id: 3, name: 'Charlie' });
    app.groupChatName = 'Design';
    await app.startSelectedConversation();
    assert.equal(app.composingNew, false);
    assert.equal(app.activeType, 'dm');
    assert.equal(app.activeId, 99);
    assert.equal(app.activeTitle(), 'Design');

    // Quick-create "+" menu -> Invite member
    await app.quickInviteMember();
    assert.equal(app.showInviteModal, true);
    app.inviteForm.email = 'teammate@example.com';
    await app.submitInvite();
    assert.equal(app.pendingInvites.length, 1);
    assert.equal(app.pendingInvites[0].email, 'teammate@example.com');

    // Escape closes all open menus & modals
    app.showProfileMenu = true;
    app.showWorkspaceMenu = true;
    app.closeAllMenus();
    assert.equal(app.showProfileMenu, false);
    assert.equal(app.showWorkspaceMenu, false);
    assert.equal(app.showInviteModal, false);

    // Pagehide beacon sends CSRF _token to /presence/offline
    listeners['win:pagehide']();
    assert.equal(beaconCalls.length, 1);
    assert.equal(beaconCalls[0].url, '/relay/presence/offline');
    assert.equal(beaconCalls[0].body.get('_token'), 'test-csrf-token');
});
