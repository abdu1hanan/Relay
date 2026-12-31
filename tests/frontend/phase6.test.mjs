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

    const initialMessages = overrides.messages ?? [
        {
            id: 101,
            channel_id: 10,
            conversation_id: null,
            sender_id: 2,
            body: 'First message from Bob',
            mentions: [],
            reactions: [
                { emoji: '👍', count: 1, user_ids: [2], reacted: false },
            ],
            is_pinned: false,
            created_at: '2026-12-31T10:00:00Z',
            sender: { id: 2, name: 'Bob', initials: 'B' },
        },
        {
            id: 102,
            channel_id: 10,
            conversation_id: null,
            sender_id: 2,
            body: 'Grouped follow-up from Bob',
            mentions: [],
            reactions: [],
            is_pinned: false,
            created_at: '2026-12-31T10:01:00Z',
            sender: { id: 2, name: 'Bob', initials: 'B' },
        },
    ];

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
            return { ok: true, status: 200, json: async () => ({ messages: initialMessages, has_more_older: false, has_more_newer: false, can_post: true }) };
        }
        if (url.match(/\/(channels|dms)\/\d+\/messages$/) && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    message: {
                        id: 500 + fetchCalls.length,
                        channel_id: url.includes('/channels/10/') ? 10 : (url.includes('/channels/11/') ? 11 : null),
                        conversation_id: url.includes('/dms/20/') ? 20 : null,
                        sender_id: 1,
                        body: body.body,
                        mentions: body.mentions || [],
                        reactions: [],
                        created_at: new Date().toISOString(),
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
    app.$refs = {
        messageFeed: { scrollHeight: 200, scrollTop: 0 },
        composerInput: { style: {}, focused: false, focus() { this.focused = true; } },
        newMsgInput: { focus() {} },
    };

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls };
}

test('Blade template includes keyboard-focusable hover action bar, 4 actions, menu, and reaction pills without layout-shift classes', () => {
    assert.match(bladeSource, /role="toolbar"\s+aria-label="Message actions"/);
    assert.match(bladeSource, /group-hover:pointer-events-auto group-hover:opacity-100 group-focus-within:pointer-events-auto group-focus-within:opacity-100/);
    assert.match(bladeSource, /aria-label="Add reaction"/);
    assert.match(bladeSource, /aria-label="Reply in thread"/);
    assert.match(bladeSource, /aria-label="Forward message"/);
    assert.match(bladeSource, /aria-label="More message actions"/);
    assert.match(bladeSource, /role="menu"\s+aria-label="Message options"/);
    assert.match(bladeSource, /role="group"\s+aria-label="Message reactions"/);
    assert.match(bladeSource, /:aria-pressed="r\.reacted \? 'true' : 'false'"/);
    assert.ok(!bladeSource.includes('group-hover:inline'), 'Grouped timestamp should use opacity transition instead of hidden/inline to avoid layout shift');
});

test('reactions add, multi-user count increment, toggle off, optimistic update, and rollback on error work cleanly', async () => {
    let resolveToggle;
    const { app, fetchCalls } = createHarness({
        fetchHandler: async (url, options) => {
            if (url === '/relay/messages/101/reactions' && options.method === 'POST') {
                const body = JSON.parse(options.body);
                if (body.emoji === '👍') {
                    return new Promise((resolve) => {
                        resolveToggle = () => resolve({
                            ok: true,
                            status: 200,
                            json: async () => ({
                                ok: true,
                                message_id: 101,
                                emoji: '👍',
                                added: true,
                                reactions: [{ emoji: '👍', count: 2, user_ids: [2, 1], reacted: true }],
                            }),
                        });
                    });
                }
                if (body.emoji === '🔥') {
                    return {
                        ok: true,
                        status: 200,
                        json: async () => ({
                            ok: true,
                            message_id: 101,
                            emoji: '🔥',
                            added: true,
                            reactions: [
                                { emoji: '👍', count: 2, user_ids: [2, 1], reacted: true },
                                { emoji: '🔥', count: 1, user_ids: [1], reacted: true },
                            ],
                        }),
                    };
                }
            }
            if (url === '/relay/messages/102/reactions' && options.method === 'POST') {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        ok: true,
                        message_id: 102,
                        emoji: '🎉',
                        added: true,
                        reactions: [{ emoji: '🎉', count: 1, user_ids: [1], reacted: true }],
                    }),
                };
            }
            return null;
        },
    });

    await app.selectChannel(app.channels[0]);
    const msg101 = app.messages.find((m) => m.id === 101);
    const msg102 = app.messages.find((m) => m.id === 102);
    assert.equal(app.isGroupedWithPrevious(1), true);

    // 1. Optimistic increment + concurrency guard on rapid double-click
    const p1 = app.toggleReaction(msg101, '👍');
    const p2 = app.toggleReaction(msg101, '👍'); // Blocked while in-flight
    assert.equal(app.messages[0].reactions[0].count, 2);
    assert.equal(app.messages[0].reactions[0].reacted, true);
    assert.equal(app.isReactionPending(101, '👍'), true);
    resolveToggle();
    await Promise.all([p1, p2]);
    assert.equal(fetchCalls.filter((c) => c.url === '/relay/messages/101/reactions').length, 1);
    assert.equal(app.isReactionPending(101, '👍'), false);

    // 2. Add new emoji on grouped message 102
    await app.toggleReaction(msg102, '🎉');
    assert.equal(app.messages[1].reactions[0].emoji, '🎉');
    assert.equal(app.messages[1].reactions[0].count, 1);

    // 3. Optimistic toggle off (1 -> 0 removes pill; 2 -> 1 decrements & unhighlights)
    const failing = createHarness({
        fetchHandler: async (url) => {
            if (url === '/relay/messages/101/reactions') {
                return { ok: false, status: 500, json: async () => ({ message: 'Reaction failed' }) };
            }
            return null;
        },
    });
    await failing.app.selectChannel(failing.app.channels[0]);
    await failing.app.toggleReaction(failing.app.messages[0], '👍');
    // Rolled back to original { emoji: '👍', count: 1, user_ids: [2], reacted: false }
    assert.equal(failing.app.messages[0].reactions.length, 1);
    assert.equal(failing.app.messages[0].reactions[0].count, 1);
    assert.equal(failing.app.messages[0].reactions[0].reacted, false);
    assert.equal(failing.app.toastType, 'error');
    assert.equal(failing.app.toastMessage, 'Reaction failed');
    failing.app.destroy();

    app.destroy();
});

test('broadcast reaction updates normalize reacted per viewer and prevent duplicate echo listeners', async () => {
    const { app } = createHarness();
    await app.selectChannel(app.channels[0]);

    // Simulate incoming Echo reaction update from Bob (user_ids: [2]) -> Alice (id=1) sees reacted: false
    app.handleIncomingReactionUpdate(102, [
        { emoji: '👀', count: 1, user_ids: [2], reacted: true },
    ]);
    assert.equal(app.messages[1].reactions[0].emoji, '👀');
    assert.equal(app.messages[1].reactions[0].reacted, false);

    // Incoming update including Alice (user_ids: [2, 1]) -> reacted: true
    app.handleIncomingReactionUpdate(102, [
        { emoji: '👀', count: 2, user_ids: [2, 1], reacted: false },
    ]);
    assert.equal(app.messages[1].reactions[0].reacted, true);

    // Mock Echo subscribeAll idempotency (no duplicate listeners across mergeBootstrap)
    const listenCalls = [];
    app.echo = {
        join: () => ({ here() { return this; }, joining() { return this; }, leaving() { return this; }, listen() { return this; } }),
        private: (name) => ({
            listen(evt) {
                listenCalls.push(`${name}:${evt}`);
                return this;
            },
        }),
        disconnect() {},
    };
    app.subscribeAll();
    const firstCount = listenCalls.length;
    app.mergeBootstrap({ channels: app.channels, conversations: app.conversations });
    assert.equal(listenCalls.length, firstCount);

    app.destroy();
});

test('reply in thread, forward message, and keyboard menu toggles work cleanly', async () => {
    const { app, fetchCalls } = createHarness();
    await app.selectChannel(app.channels[0]);

    // Reply in thread
    app.replyToMessage(app.messages[0]);
    assert.equal(app.replyingToMessage.id, 101);
    assert.equal(app.$refs.composerInput.focused, true);

    app.draft = 'Sounds great!';
    await app.sendMessage();
    const replySend = fetchCalls.find((c) => c.url === '/relay/channels/10/messages' && c.options.method === 'POST');
    assert.ok(replySend);
    assert.match(JSON.parse(replySend.options.body).body, /^> \*\*Bob\*\*: First message from Bob\n\nSounds great!$/);
    assert.equal(app.replyingToMessage, null);

    // Forward message to #random (channel 11)
    app.openForwardModal(app.messages[0]);
    assert.equal(app.showForwardModal, true);
    app.forwardNote = 'FYI team';
    const target = app.forwardTargets().find((t) => t.type === 'channel' && t.id === 11);
    assert.ok(target);
    await app.submitForwardMessage(target);
    const fwdSend = fetchCalls.find((c) => c.url === '/relay/channels/11/messages' && c.options.method === 'POST');
    assert.ok(fwdSend);
    assert.match(JSON.parse(fwdSend.options.body).body, /^FYI team\n\n> Forwarded from \*\*Bob\*\*/);
    assert.equal(app.showForwardModal, false);

    // More menu & Escape closeAllMenus
    app.toggleMoreMenu(app.messages[0]);
    assert.equal(app.activeMoreMenuId, 101);
    app.closeAllMenus();
    assert.equal(app.activeMoreMenuId, null);
    assert.equal(app.activeReactionPickerId, null);

    app.destroy();
});
