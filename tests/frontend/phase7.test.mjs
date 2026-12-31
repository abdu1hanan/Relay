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

    const parentMsg = {
        id: 201,
        channel_id: 10,
        conversation_id: null,
        parent_id: null,
        sender_id: 2,
        body: 'Original parent message',
        mentions: [],
        reactions: [],
        reply_count: 1,
        last_reply_at: '2026-12-31T10:05:00Z',
        reply_participants: [{ id: 2, name: 'Bob', initials: 'B', avatar: null }],
        created_at: '2026-12-31T10:00:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const initialReply = {
        id: 301,
        channel_id: 10,
        conversation_id: null,
        parent_id: 201,
        sender_id: 2,
        body: 'First thread reply',
        mentions: [],
        reactions: [],
        created_at: '2026-12-31T10:05:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const fixtures = {
        bootstrap: {
            current_user: { id: 1, name: 'Alice', email: 'alice@example.com', initials: 'A', is_admin: true, can_invite: true, presence: 'active' },
            presences: {
                1: { user_id: 1, presence: 'active' },
                2: { user_id: 2, presence: 'active' },
            },
            workspace: { id: 'ws-1', name: 'Orbi', initials: 'O', member_count: 2, online_count: 2 },
            workspaces: [{ id: 'ws-1', name: 'Orbi', is_current: true }],
            departments: [],
            channels: [
                { id: 10, name: 'general', visibility: 'public', post_policy: 'all_members', can_post: true, unread_count: 0, is_member: true, member_role: 'owner', member_count: 2, notification_level: 'all' },
                { id: 11, name: 'random', visibility: 'public', post_policy: 'all_members', can_post: true, unread_count: 0, is_member: true, member_role: 'member', member_count: 2, notification_level: 'all' },
                { id: 12, name: 'announcements', visibility: 'public', post_policy: 'admins_only', can_post: false, unread_count: 0, is_member: true, member_role: 'member', member_count: 2, notification_level: 'all' },
            ],
            browsable_channels: [],
            conversations: [
                {
                    id: 20,
                    is_group: false,
                    display_name: 'Bob',
                    participant_count: 2,
                    notification_level: 'all',
                    participants: [{ id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com' }],
                    other_user: { id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com' },
                    unread_count: 0,
                },
                {
                    id: 21,
                    is_group: true,
                    display_name: 'Launch Squad',
                    participant_count: 3,
                    notification_level: 'all',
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
        },
        roles: [],
        departments: [],
        broadcasting: { enabled: false, channel_prefix: 'relay' },
        presenceConfig: { heartbeat_interval_seconds: 25 },
    };

    const mockDocument = {
        hidden: false,
        querySelector: () => ({ getAttribute: () => 'csrf' }),
        getElementById: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const mockWindow = {
        location: { protocol: 'http:', hostname: 'localhost', assign: () => {} },
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const mockNavigator = { sendBeacon: () => true };
    class MockFormData {}

    const defaultResponder = async (url, options = {}) => {
        if (url === '/relay/channels/10/messages' && (!options.method || options.method === 'GET')) {
            return { ok: true, status: 200, json: async () => ({ messages: [parentMsg], has_more_older: false, has_more_newer: false, can_post: true }) };
        }
        if (url === '/relay/messages/201/replies' && (!options.method || options.method === 'GET')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    parent: parentMsg,
                    replies: [initialReply],
                    has_more_older: true,
                    has_more_newer: false,
                    can_post: true,
                }),
            };
        }
        if (url.startsWith('/relay/messages/201/replies?before_id=')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    parent: parentMsg,
                    replies: [
                        { id: 300, channel_id: 10, parent_id: 201, sender_id: 2, body: 'Earlier reply', reactions: [], created_at: '2026-12-31T10:02:00Z', sender: { id: 2, name: 'Bob', initials: 'B' } },
                    ],
                    has_more_older: false,
                    has_more_newer: true,
                    can_post: true,
                }),
            };
        }
        if (url === '/relay/messages/201/replies' && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    reply: {
                        id: 302,
                        channel_id: 10,
                        parent_id: 201,
                        sender_id: 1,
                        body: body.body,
                        mentions: [],
                        reactions: [],
                        created_at: '2026-12-31T10:06:00Z',
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    },
                    parent_summary: {
                        reply_count: 2,
                        last_reply_at: '2026-12-31T10:06:00Z',
                        reply_participants: [
                            { id: 2, name: 'Bob', initials: 'B', avatar: null },
                            { id: 1, name: 'Alice', initials: 'A', avatar: null },
                        ],
                    },
                }),
            };
        }
        if (url === '/relay/messages/201/forward' && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    message: {
                        id: 601,
                        channel_id: body.channel_id ?? null,
                        conversation_id: body.conversation_id ?? null,
                        forwarded_from_message_id: 201,
                        sender_id: 1,
                        body: body.note || '',
                        mentions: [],
                        reactions: [],
                        forward_metadata: {
                            original_message_id: 201,
                            sender_id: 2,
                            sender_name: 'Bob',
                            sender_initials: 'B',
                            source_label: '#general',
                            original_created_at: '2026-12-31T10:00:00Z',
                            body: 'Original parent message',
                            mentions: [],
                            attachments: [],
                        },
                        created_at: '2026-12-31T10:07:00Z',
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    },
                }),
            };
        }
        if (url.match(/\/(channels|dms)\/\d+\/messages/)) {
            return { ok: true, status: 200, json: async () => ({ messages: [], has_more_older: false, has_more_newer: false, can_post: true }) };
        }
        if (url.match(/\/(channels|dms)\/\d+\/pins$/)) {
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

    const messageFeed = { scrollHeight: 500, scrollTop: 220, clientHeight: 200 };
    const threadFeed = { scrollHeight: 300, scrollTop: 150, clientHeight: 150 };
    app.$refs = {
        messageFeed,
        threadFeed,
        composerInput: { style: {}, focus() {} },
        threadComposerInput: { focus() {} },
        newMsgInput: { focus() {} },
    };

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls, messageFeed, threadFeed };
}

test('Blade template includes side-thread panel, parent reply summary bar, forwarded card, and forward modal', () => {
    assert.match(bladeSource, /role="complementary"\s+aria-label="Message thread"/);
    assert.match(bladeSource, /openThread\(msg\)/);
    assert.match(bladeSource, /Load earlier replies/);
    assert.match(bladeSource, /sendThreadReply\(\)/);
    assert.match(bladeSource, /msg\.forward_metadata/);
    assert.match(bladeSource, /role="dialog"[\s\S]*aria-label="Forward message"/);
});

test('side-thread drawer opens, loads/paginates replies preserving scroll, posts reply, and updates parent counters', async () => {
    const { app, messageFeed, threadFeed } = createHarness();
    await app.selectChannel(app.channels[0]);
    messageFeed.scrollTop = 180; // User scrolled up in main feed

    // Open thread -> preserves main feed scroll position
    await app.openThread(app.messages[0]);
    assert.equal(app.activeThreadParent.id, 201);
    assert.equal(app.threadReplies.length, 1);
    assert.equal(messageFeed.scrollTop, 180);

    // Load earlier replies -> preserves threadFeed scroll offset via height delta
    threadFeed.scrollHeight = 300;
    threadFeed.scrollTop = 10;
    const origNextTick = app.$nextTick;
    app.$nextTick = (fn) => {
        threadFeed.scrollHeight = 380; // +80px prepended
        fn();
    };
    await app.loadOlderThreadReplies();
    app.$nextTick = origNextTick;
    assert.equal(app.threadReplies.length, 2);
    assert.equal(app.threadReplies[0].id, 300);
    assert.equal(threadFeed.scrollTop, 90);

    // Post a thread reply -> updates threadReplies, parent reply_count & reply_participants
    app.threadDraft = 'Looks solid!';
    await app.sendThreadReply();
    assert.equal(app.threadReplies.length, 3);
    assert.equal(app.messages[0].reply_count, 2);
    assert.equal(app.messages[0].reply_participants.length, 2);
    assert.equal(app.threadDraft, '');

    // Live Echo .message.reply.created updates parent counters and open thread, while .message.sent ignores parent_id
    app.handleIncomingMessage('channel', 10, { id: 399, parent_id: 201, sender_id: 2, body: 'Should not leak' });
    assert.equal(app.messages.length, 1);

    app.handleIncomingThreadReply({
        parent_id: 201,
        reply: { id: 303, parent_id: 201, sender_id: 2, body: 'Live reply from Bob', reactions: [], created_at: '2026-12-31T10:08:00Z', sender: { id: 2, name: 'Bob', initials: 'B' } },
        reply_count: 3,
        reply_participants: [{ id: 2, name: 'Bob', initials: 'B' }, { id: 1, name: 'Alice', initials: 'A' }],
        last_reply_at: '2026-12-31T10:08:00Z',
    });
    assert.equal(app.messages[0].reply_count, 3);
    assert.equal(app.threadReplies.at(-1).id, 303);

    app.destroy();
});

test('forward modal supports channels, DMs, groups, optional notes, and unauthorized error handling', async () => {
    const { app, fetchCalls } = createHarness();
    await app.selectChannel(app.channels[0]);

    // Excludes read-only channel 12 from writable forwardTargets
    const targets = app.forwardTargets();
    assert.ok(targets.some((t) => t.type === 'channel' && t.id === 11));
    assert.ok(targets.some((t) => t.type === 'dm' && t.id === 21 && t.kindLabel.includes('Group')));
    assert.equal(targets.some((t) => t.type === 'channel' && t.id === 12), false);

    // Forward without note to Group DM 21
    app.openForwardModal(app.messages[0]);
    assert.equal(app.forwardPreviewBody(), 'Original parent message');
    const groupTarget = targets.find((t) => t.type === 'dm' && t.id === 21);
    app.selectedForwardTarget = groupTarget;
    await app.submitForwardMessage(groupTarget);
    const fwdCall = fetchCalls.find((c) => c.url === '/relay/messages/201/forward');
    assert.ok(fwdCall);
    assert.equal(JSON.parse(fwdCall.options.body).note, null);
    assert.equal(app.showForwardModal, false);
    assert.match(app.toastMessage, /Forwarded to Launch Squad/);

    // Unauthorized error keeps modal open with inline error
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url === '/relay/messages/201/forward') {
                return { ok: false, status: 403, json: async () => ({ message: 'You do not have permission to post in the target channel.' }) };
            }
            return null;
        },
    });
    await failing.app.selectChannel(failing.app.channels[0]);
    failing.app.openForwardModal(failing.app.messages[0]);
    await failing.app.submitForwardMessage({ type: 'channel', id: 11, label: '# random' });
    assert.equal(failing.app.showForwardModal, true);
    assert.equal(failing.app.forwardError, 'You do not have permission to post in the target channel.');
    assert.equal(failing.app.toastType, 'error');
    failing.app.destroy();

    app.destroy();
});

test('thread request sequence guard discards stale out-of-order thread response on close or switch', async () => {
    let resolveSlow;
    const { app } = createHarness({
        fetchHandler: async (url) => {
            if (url === '/relay/messages/201/replies') {
                return new Promise((resolve) => {
                    resolveSlow = () => resolve({
                        ok: true,
                        status: 200,
                        json: async () => ({
                            parent: { id: 201, body: 'Stale', sender: { name: 'Bob', initials: 'B' } },
                            replies: [{ id: 999, body: 'Stale reply', sender: { name: 'Bob', initials: 'B' } }],
                            has_more_older: false,
                            can_post: true,
                        }),
                    });
                });
            }
            return null;
        },
    });

    await app.selectChannel(app.channels[0]);
    const openPromise = app.openThread(app.messages[0]);
    app.closeThread();
    resolveSlow();
    await openPromise;
    assert.equal(app.activeThreadParent, null);
    assert.equal(app.threadReplies.length, 0);

    app.destroy();
});
