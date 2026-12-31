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

    const msg101 = {
        id: 101,
        channel_id: 10,
        conversation_id: null,
        parent_id: null,
        sender_id: 1,
        body: 'SELECT * FROM users WHERE active = 1;',
        mentions: [],
        reactions: [],
        reply_count: 2,
        is_pinned: true,
        is_saved: true,
        thread_subscribed: true,
        created_at: '2026-12-31T10:00:00Z',
        sender: { id: 1, name: 'Alice', initials: 'A' },
    };

    const reply201 = {
        id: 201,
        channel_id: 10,
        conversation_id: null,
        parent_id: 101,
        sender_id: 2,
        body: 'Thread reply inside 101',
        mentions: [],
        reactions: [],
        created_at: '2026-12-31T10:02:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const defaultBootstrap = {
        current_user: { id: 1, name: 'Alice', initials: 'A', is_admin: true },
        presences: {},
        workspace: { id: 'w1', name: 'Orbi', initials: 'O', member_count: 2, online_count: 1, is_multi_tenant: false },
        workspaces: [],
        departments: [],
        drafts: [],
        scheduled: [],
        saved_message_ids: [101],
        reminders: [{ id: 88, message_id: 101, remind_at: '2027-01-01T12:00:00Z', message_body: msg101.body }],
        due_reminders: [{ id: 89, message_id: 101, remind_at: '2026-12-31T09:00:00Z', message_body: msg101.body }],
        app_actions: overrides.appActions ?? [],
        can_create_code_channel: overrides.canCreateCodeChannel ?? true,
        channels: [{ id: 10, name: 'general', slug: 'general', visibility: 'public', unread_count: 0, can_post: true }],
        browsable_channels: [{ id: 10, name: 'general', slug: 'general', visibility: 'public', unread_count: 0, can_post: true }],
        conversations: [],
    };

    const fakeDoc = {
        hidden: false,
        title: 'Relay',
        activeElement: null,
        querySelector: () => null,
        getElementById: () => null,
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const fakeWindow = {
        location: { origin: 'https://relay.test', pathname: '/relay', search: '', hash: '' },
        history: { replaceState: () => {} },
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const mockFetch = async (url, init = {}) => {
        const method = String(init.method || 'GET').toUpperCase();
        const body = init.body ? JSON.parse(init.body) : null;
        fetchCalls.push({ url, method, body });

        if (typeof overrides.fetchHandler === 'function') {
            const custom = await overrides.fetchHandler(url, method, body);
            if (custom) return custom;
        }

        if (url === '/relay/messages/101/code-channel' && method === 'POST') {
            const createdChannel = {
                id: 77,
                name: body.name,
                slug: 'code-query-audit',
                visibility: body.visibility || 'public',
                unread_count: 0,
                can_post: true,
            };
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    channel: createdChannel,
                    message: {
                        id: 901,
                        channel_id: 77,
                        parent_id: null,
                        forwarded_from_message_id: 101,
                        sender_id: 1,
                        body: '```sql\nSELECT * FROM users WHERE active = 1;\n```',
                        forward_metadata: {
                            kind: 'code_channel',
                            original_message_id: 101,
                            source_type: 'channel',
                            source_id: 10,
                            source_label: '#general',
                        },
                        mentions: [],
                        reactions: [],
                        created_at: '2026-12-31T10:05:00Z',
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    },
                }),
            };
        }

        if (url.startsWith('/relay/channels/77/messages')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: [{
                        id: 901,
                        channel_id: 77,
                        parent_id: null,
                        forwarded_from_message_id: 101,
                        sender_id: 1,
                        body: '```sql\nSELECT * FROM users WHERE active = 1;\n```',
                        mentions: [],
                        reactions: [],
                        created_at: '2026-12-31T10:05:00Z',
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    }],
                    pins: [],
                    can_post: true,
                    unread_from_message_id: null,
                }),
            };
        }

        if (url === '/relay/messages/101/apps/github-issue' && method === 'POST') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    ok: true,
                    action: { id: 'github-issue', app_name: 'GitHub', label: 'Create Issue' },
                    result: { summary: `Created GitHub issue: ${body?.input || 'Default'}` },
                }),
            };
        }

        if (url === '/relay/messages/101' && method === 'DELETE') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    ok: true,
                    id: 101,
                    deleted_ids: [101, 201],
                    parent_id: null,
                }),
            };
        }

        return { ok: true, status: 200, json: async () => ({ messages: [msg101], pins: [msg101], can_post: true }) };
    };

    const factory = extractRelayAppFactory();
    const app = factory(
        {
            bootstrap: defaultBootstrap,
            roles: [],
            departments: [],
            broadcasting: { enabled: false },
            presenceConfig: { heartbeat_interval_seconds: 25 },
        },
        fakeDoc,
        fakeWindow,
        {},
        mockFetch,
        class FakeFormData {}
    );

    app.$nextTick = (fn) => { if (typeof fn === 'function') fn(); };
    app.$refs = {};
    app.activeType = 'channel';
    app.activeId = 10;
    app.activeItem = defaultBootstrap.channels[0];
    app.messages = [msg101];
    app.pinnedItems = [msg101];
    app.sentMessages = [{ id: 101, body: msg101.body }];
    app.savedItems = [msg101];
    app.activeThreadParent = msg101;
    app.threadReplies = [reply201];
    app.unreadFromMessageId = 101;

    return { app, fetchCalls, msg101, reply201 };
}

test('code channel creation creates channel, switches to it, and links origin message', async () => {
    const { app, fetchCalls, msg101 } = createHarness();

    app.openCodeChannelModal(msg101);
    assert.equal(app.showCodeChannelModal, true);
    assert.match(app.codeChannelForm.name, /^code-/);

    app.codeChannelForm.name = 'Query Audit';
    app.codeChannelForm.language = 'sql';
    await app.submitCodeChannel();

    const postCall = fetchCalls.find((c) => c.url === '/relay/messages/101/code-channel' && c.method === 'POST');
    assert.ok(postCall, 'Expected POST code-channel request');
    assert.equal(postCall.body.name, 'Query Audit');
    assert.equal(postCall.body.language, 'sql');

    assert.equal(app.showCodeChannelModal, false);
    assert.equal(app.activeType, 'channel');
    assert.equal(app.activeId, 77);
    assert.ok(app.channels.some((c) => c.id === 77 && c.name === 'Query Audit'));
});

test('app shortcuts handle unconfigured empty state, input execution, and error safety', async () => {
    // 1. Unconfigured empty state
    const emptyHarness = createHarness({ appActions: [] });
    assert.deepEqual(emptyHarness.app.appActions, []);
    emptyHarness.app.openAppShortcutsModal(emptyHarness.msg101);
    assert.equal(emptyHarness.app.showAppShortcutsModal, true);
    emptyHarness.app.closeAllMenus();
    assert.equal(emptyHarness.app.showAppShortcutsModal, false);

    // 2. Configured app actions + requires_input + error handling
    const action = {
        id: 'github-issue',
        app_name: 'GitHub',
        label: 'Create Issue',
        requires_input: true,
    };
    const { app, fetchCalls, msg101 } = createHarness({ appActions: [action] });

    await app.triggerAppShortcutFromMenu(msg101, action);
    assert.equal(app.showAppShortcutsModal, true);
    assert.equal(app.selectedAppActionId, 'github-issue');

    await app.executeAppShortcut(msg101, action, 'Optimize SQL query');
    const appCall = fetchCalls.find((c) => c.url === '/relay/messages/101/apps/github-issue');
    assert.ok(appCall);
    assert.equal(appCall.body.input, 'Optimize SQL query');
    assert.match(app.appActionResult, /Optimize SQL query/);

    // 3. Server error sets appActionError instead of rejecting unhandled
    const errHarness = createHarness({
        appActions: [action],
        fetchHandler: async (url) => {
            if (url.includes('/apps/')) {
                return { ok: false, status: 500, json: async () => ({ message: 'App webhook failed' }) };
            }
            return null;
        },
    });
    await errHarness.app.executeAppShortcut(errHarness.msg101, action, 'fail');
    assert.equal(errHarness.app.appActionError, 'App webhook failed');
    assert.equal(errHarness.app.executingAppActionId, null);
});

test('delete confirmation modal prevents immediate delete, supports cancel, and cascades cleanup on confirm', async () => {
    const { app, fetchCalls, msg101 } = createHarness();

    // Calling deleteMessage() or openDeleteMessageModal() does NOT call DELETE immediately
    app.deleteMessage(msg101);
    assert.equal(app.showDeleteMessageModal, true);
    assert.equal(app.deletingTargetMessage.id, 101);
    assert.equal(fetchCalls.filter((c) => c.method === 'DELETE').length, 0);

    // Cancel clears target without deleting
    app.closeDeleteMessageModal();
    assert.equal(app.showDeleteMessageModal, false);
    assert.equal(app.deletingTargetMessage, null);
    assert.equal(fetchCalls.filter((c) => c.method === 'DELETE').length, 0);

    // Open and confirm delete -> cascades cleanup of pins, saved, reminders, replies, unread anchor
    app.openDeleteMessageModal(msg101);
    await app.confirmDeleteMessage();

    assert.equal(fetchCalls.filter((c) => c.url === '/relay/messages/101' && c.method === 'DELETE').length, 1);
    assert.equal(app.showDeleteMessageModal, false);
    assert.equal(app.messages.length, 0);
    assert.equal(app.pinnedItems.length, 0);
    assert.equal(app.sentMessages.length, 0);
    assert.equal(app.savedItems.length, 0);
    assert.equal(app.savedMessageIds.length, 0);
    assert.equal(app.reminders.length, 0);
    assert.equal(app.dueReminders.length, 0);
    assert.equal(app.threadReplies.length, 0);
    assert.equal(app.activeThreadParent, null);
    assert.equal(app.unreadFromMessageId, null);

    // Error during confirm keeps error visible without unhandled rejection
    const failHarness = createHarness({
        fetchHandler: async (_url, method) => {
            if (method === 'DELETE') {
                return { ok: false, status: 403, json: async () => ({ message: 'Permission denied' }) };
            }
            return null;
        },
    });
    failHarness.app.openDeleteMessageModal(failHarness.msg101);
    await failHarness.app.confirmDeleteMessage();
    assert.equal(failHarness.app.deleteMessageError, 'Permission denied');
    assert.equal(failHarness.app.showDeleteMessageModal, true);
    assert.equal(failHarness.app.deletingMessageBusy, false);
});

test('blade view exposes code channel, connect to apps, and confirmation delete modal without unconfirmed delete clicks', () => {
    assert.ok(bladeSource.includes('Create a code channel'));
    assert.ok(bladeSource.includes('Connect to apps'));
    assert.ok(bladeSource.includes('No workspace apps configured'));
    assert.ok(bladeSource.includes('aria-label="Delete message"'));
    assert.equal(bladeSource.includes('@click="deleteMessage('), false);
    assert.ok(bladeSource.includes('<template x-if="channel.unread_count > 0">'));
    assert.ok(bladeSource.includes('<template x-if="dm.unread_count > 0">'));
});
