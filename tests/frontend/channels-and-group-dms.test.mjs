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
    const fixtures = {
        bootstrap: {
            current_user: { id: 1, name: 'Alice', email: 'alice@example.com', initials: 'A', is_admin: true, can_invite: true, presence: 'active' },
            presences: { 1: { user_id: 1, presence: 'active' }, 2: { user_id: 2, presence: 'active' }, 3: { user_id: 3, presence: 'away' } },
            workspace: { id: 'ws-1', name: 'Orbi', initials: 'O', member_count: 5, online_count: 2 },
            workspaces: [{ id: 'ws-1', name: 'Orbi', is_current: true }],
            departments: [
                { id: 10, name: 'HR', member_count: 3, other_member_count: 2 },
                { id: 11, name: 'Solo', member_count: 1, other_member_count: 0 },
            ],
            channels: [
                { id: 10, name: 'general', visibility: 'public', post_policy: 'all_members', can_post: true, unread_count: 0, is_member: true, member_role: 'owner', member_count: 2, can_join: false, can_leave: false, leave_blocked_reason: 'You are the last owner/admin of this channel.' },
            ],
            browsable_channels: [
                { id: 10, name: 'general', visibility: 'public', post_policy: 'all_members', can_post: true, unread_count: 0, is_member: true, member_role: 'owner', member_count: 2, can_join: false, can_leave: false, leave_blocked_reason: 'You are the last owner/admin of this channel.' },
                { id: 11, name: 'hr-private', visibility: 'private', post_policy: 'all_members', can_post: false, unread_count: 0, is_member: false, member_role: null, member_count: 1, can_join: true, can_leave: false, leave_blocked_reason: null },
            ],
            conversations: [
                {
                    id: 20,
                    is_group: true,
                    display_name: 'Launch Squad',
                    participant_count: 3,
                    participants: [
                        { id: 2, name: 'Bob', initials: 'B' },
                        { id: 3, name: 'Charlie', initials: 'C' },
                    ],
                    other_user: { id: 2, name: 'Bob', initials: 'B' },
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
        addEventListener: () => {},
    };
    const mockWindow = {
        location: { protocol: 'http:', hostname: 'localhost', assign: () => {} },
        addEventListener: () => {},
    };
    const mockNavigator = { sendBeacon: () => true };
    class MockFormData {}

    const defaultResponder = async (url, options = {}) => {
        if (url.endsWith('/channels/browse')) {
            return { ok: true, status: 200, json: async () => ({ channels: fixtures.bootstrap.browsable_channels }) };
        }
        if (url.endsWith('/channels/11/join')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    channel: { id: 11, name: 'hr-private', visibility: 'private', post_policy: 'all_members', can_post: true, unread_count: 0, is_member: true, member_role: 'member', member_count: 2, can_join: false, can_leave: true, leave_blocked_reason: null },
                }),
            };
        }
        if (url.endsWith('/channels/11/leave')) {
            return { ok: true, status: 200, json: async () => ({ ok: true, channel_id: 11 }) };
        }
        if (url.endsWith('/channels/10/members')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    can_manage_roles: true,
                    members: [
                        { id: 1, name: 'Alice', initials: 'A', role: 'owner' },
                        { id: 2, name: 'Bob', initials: 'B', role: 'member' },
                    ],
                }),
            };
        }
        if (url.endsWith('/channels/10/members/2/role')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    ok: true,
                    channel: { ...fixtures.bootstrap.channels[0], can_leave: true, leave_blocked_reason: null },
                }),
            };
        }
        if (url.match(/\/channels\/\d+\/messages$/)) {
            return { ok: true, status: 200, json: async () => ({ messages: [], can_post: true }) };
        }
        if (url.startsWith('/relay/users')) {
            return { ok: true, status: 200, json: async () => ({ users: [{ id: 2, name: 'Bob', initials: 'B' }, { id: 3, name: 'Charlie', initials: 'C' }] }) };
        }
        if (url.endsWith('/dms') && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            if (body.department_id === 10) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        deduplicated: true,
                        conversation: fixtures.bootstrap.conversations[0],
                    }),
                };
            }
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    deduplicated: false,
                    conversation: { id: 30, is_group: true, display_name: body.name || 'New Group', participant_count: 3, participants: [{ id: 2, name: 'Bob', initials: 'B' }, { id: 3, name: 'Charlie', initials: 'C' }], other_user: { id: 2, name: 'Bob', initials: 'B' }, unread_count: 0 },
                }),
            };
        }
        if (url.match(/\/dms\/\d+\/messages$/)) {
            return { ok: true, status: 200, json: async () => ({ messages: [] }) };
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

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls };
}

test('browse channels modal, join, leave, and role promotion sync sidebar immediately', async () => {
    const { app } = createHarness();

    assert.equal(app.channels.length, 1);
    await app.openBrowseChannelsModal();
    assert.equal(app.showBrowseChannelsModal, true);
    assert.equal(app.browsableChannels.length, 2);

    // Filter to private channels
    app.browseChannelFilter = 'private';
    assert.equal(app.filteredBrowseChannels().length, 1);
    assert.equal(app.filteredBrowseChannels()[0].name, 'hr-private');

    // Join private channel -> immediately added to sidebar and selected
    await app.joinChannel(app.filteredBrowseChannels()[0], true);
    assert.equal(app.showBrowseChannelsModal, false);
    assert.equal(app.channels.length, 2);
    assert.equal(app.activeType, 'channel');
    assert.equal(app.activeId, 11);

    // Leave hr-private -> immediately removed from sidebar and falls back to general
    app.openLeaveChannelModal(app.activeItem);
    assert.equal(app.showLeaveChannelModal, true);
    await app.confirmLeaveChannel();
    assert.equal(app.showLeaveChannelModal, false);
    assert.equal(app.channels.length, 1);
    assert.equal(app.activeId, 10);

    // Promote member role in channel members modal -> updates can_leave
    await app.openChannelMembersModal(app.channels[0]);
    assert.equal(app.channelMembersList.length, 2);
    await app.updateChannelMemberRole(app.channelMembersList[1], 'admin');
    assert.equal(app.channels[0].can_leave, true);
});

test('group DM avatars, unread updates, department composer, and deduplication work cleanly', async () => {
    const { app } = createHarness();

    const groupDm = app.conversations[0];
    assert.equal(app.groupAvatarMembers(groupDm).length, 2);

    // Incoming message on inactive group DM increments unread count and updates last_message
    app.handleIncomingMessage('dm', 20, { id: 501, sender_id: 2, body: 'Ping!', created_at: '2026-12-31T10:00:00Z' });
    assert.equal(groupDm.unread_count, 1);
    assert.equal(groupDm.last_message.body, 'Ping!');

    // Open "+ New message" composer and filter by department
    await app.openNewMessageView();
    assert.equal(app.composingNew, true);
    app.newMessageCategory = 'departments';
    assert.equal(app.newMessageDepartments().length, 2);

    // Start department conversation -> deduplicated into existing conversation 20 without creating duplicate in sidebar
    await app.startDepartmentConversation(app.departments[0]);
    assert.equal(app.composingNew, false);
    assert.equal(app.conversations.length, 1);
    assert.equal(app.activeType, 'dm');
    assert.equal(app.activeId, 20);

    // Escape closes all channel/DM modals
    app.showBrowseChannelsModal = true;
    app.showLeaveChannelModal = true;
    app.showChannelMembersModal = true;
    app.showGroupMembersModal = true;
    app.closeAllMenus();
    assert.equal(app.showBrowseChannelsModal, false);
    assert.equal(app.showLeaveChannelModal, false);
    assert.equal(app.showChannelMembersModal, false);
    assert.equal(app.showGroupMembersModal, false);
});

test('loadMessages sequence guard discards stale out-of-order channel response', async () => {
    let resolveSlow;
    const slowPromise = new Promise((res) => { resolveSlow = res; });

    const { app } = createHarness({
        fetchHandler: async (url) => {
            if (url.endsWith('/channels/10/messages')) {
                await slowPromise;
                return { ok: true, status: 200, json: async () => ({ messages: [{ id: 1, sender_id: 2, body: 'Stale channel 10' }], can_post: true }) };
            }
            if (url.endsWith('/channels/11/messages')) {
                return { ok: true, status: 200, json: async () => ({ messages: [{ id: 2, sender_id: 2, body: 'Fresh channel 11' }], can_post: true }) };
            }
            return null;
        },
    });

    const p1 = app.selectChannel({ id: 10, name: 'general', unread_count: 0 });
    const p2 = app.selectChannel({ id: 11, name: 'hr-private', unread_count: 0 });
    await p2;
    assert.equal(app.messages.length, 1);
    assert.equal(app.messages[0].body, 'Fresh channel 11');

    resolveSlow();
    await p1;
    // Stale response must NOT overwrite channel 11's messages
    assert.equal(app.messages.length, 1);
    assert.equal(app.messages[0].body, 'Fresh channel 11');
});
