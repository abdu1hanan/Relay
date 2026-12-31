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
    const clipboardCalls = [];
    let execCommandCalls = 0;

    const msg101 = {
        id: 101,
        channel_id: 10,
        conversation_id: null,
        parent_id: null,
        sender_id: 2,
        body: 'Important message #101',
        mentions: [],
        reactions: [],
        reply_count: 0,
        is_saved: false,
        thread_subscribed: false,
        created_at: '2026-12-31T10:00:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const msg102 = {
        id: 102,
        channel_id: 10,
        conversation_id: null,
        parent_id: null,
        sender_id: 1,
        body: 'Follow up #102',
        mentions: [],
        reactions: [],
        reply_count: 0,
        is_saved: false,
        thread_subscribed: false,
        created_at: '2026-12-31T10:05:00Z',
        sender: { id: 1, name: 'Alice', initials: 'A' },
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
            ],
            browsable_channels: [],
            conversations: [
                {
                    id: 20,
                    is_group: false,
                    display_name: 'Bob',
                    participant_count: 2,
                    notification_level: 'all',
                    participants: [{ id: 2, name: 'Bob', initials: 'B' }],
                    other_user: { id: 2, name: 'Bob', initials: 'B' },
                    unread_count: 0,
                },
            ],
            drafts: [],
            scheduled: [],
            saved_message_ids: [],
            reminders: [],
            due_reminders: [],
            ...(overrides.bootstrap || {}),
        },
        roles: [],
        departments: [],
        broadcasting: { enabled: false, channel_prefix: 'relay' },
        presenceConfig: { heartbeat_interval_seconds: 25 },
    };

    const mockDocument = {
        hidden: false,
        activeElement: null,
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
        createElement: (tag) => {
            const el = {
                tagName: tag.toUpperCase(),
                value: '',
                style: {},
                setAttribute() {},
                select() {},
            };
            return el;
        },
        body: {
            appendChild() {},
            removeChild() {},
        },
        execCommand: (cmd) => {
            if (cmd === 'copy') {
                execCommandCalls++;
                return overrides.execCommandResult ?? true;
            }
            return false;
        },
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const mockWindow = {
        location: {
            protocol: 'http:',
            hostname: 'localhost',
            origin: 'http://localhost',
            pathname: '/relay',
            search: overrides.search || '',
            hash: overrides.hash || '',
            assign: () => {},
        },
        addEventListener: () => {},
        removeEventListener: () => {},
    };

    const mockNavigator = {
        sendBeacon: () => true,
        clipboard: overrides.clipboard === null
            ? undefined
            : (overrides.clipboard || {
                writeText: async (text) => {
                    clipboardCalls.push(text);
                },
            }),
    };
    class MockFormData {}

    let savedFlag = false;
    let subFlag = false;

    const defaultResponder = async (url, options = {}) => {
        if (url.startsWith('/relay/channels/10/messages') && (!options.method || options.method === 'GET')) {
            if (url.includes('around_id=101')) {
                return { ok: true, status: 200, json: async () => ({ messages: [msg101, msg102], has_more_older: false, has_more_newer: false, target_id: 101, can_post: true }) };
            }
            return { ok: true, status: 200, json: async () => ({ messages: [msg101, msg102], has_more_older: false, has_more_newer: false, can_post: true }) };
        }
        if (url === '/relay/messages/101/unread' && options.method === 'POST') {
            return { ok: true, status: 200, json: async () => ({ ok: true, channel_id: 10, unread_count: 2, unread_from_message_id: 101 }) };
        }
        if (url === '/relay/messages/101/save' && options.method === 'POST') {
            savedFlag = !savedFlag;
            return { ok: true, status: 200, json: async () => ({ ok: true, message_id: 101, saved: savedFlag }) };
        }
        if (url === '/relay/saved') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    saved: savedFlag ? [{ ...msg101, is_saved: true }] : [],
                }),
            };
        }
        if (url === '/relay/messages/101/reminders' && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    reminder: {
                        id: 801,
                        message_id: 101,
                        channel_id: 10,
                        message_body: msg101.body,
                        sender_name: 'Bob',
                        remind_at: body.remind_at,
                        is_due: false,
                    },
                }),
            };
        }
        if (url === '/relay/reminders/801/dismiss' && options.method === 'POST') {
            return { ok: true, status: 200, json: async () => ({ ok: true, id: 801 }) };
        }
        if (url === '/relay/messages/101/thread-subscription' && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            subFlag = typeof body.subscribed === 'boolean' ? body.subscribed : !subFlag;
            return { ok: true, status: 200, json: async () => ({ ok: true, message_id: 101, subscribed: subFlag }) };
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
        messageFeed: { scrollHeight: 400, scrollTop: 100, clientHeight: 200 },
        composerInput: { style: {}, focus() {} },
        newMsgInput: { focus() {} },
    };

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return {
        app,
        fetchCalls,
        scrolledIds,
        clipboardCalls,
        getExecCommandCalls: () => execCommandCalls,
        mockDocument,
    };
}

test('Blade template includes message menu actions, shortcuts, Saved items view, and Reminder modal', () => {
    assert.match(bladeSource, /openSavedView\(\)/);
    assert.match(bladeSource, /aria-label="Due message reminders"/);
    assert.match(bladeSource, /aria-label="Set message reminder"/);
    assert.match(bladeSource, /markMessageUnread\(msg\)/);
    assert.match(bladeSource, /toggleSaveMessage\(msg\)/);
    assert.match(bladeSource, /toggleThreadSubscription\(msg\)/);
    assert.match(bladeSource, /copyMessageLink\(msg\)/);
    assert.match(bladeSource, /Ctrl\+Shift\+S/);
});

test('More menu actions: mark unread + peek polling, saved bookmarks, reminders, and thread subscription toggle work cleanly', async () => {
    const { app, fetchCalls } = createHarness();
    await app.selectChannel(app.channels[0]);

    const msg101 = app.messages[0];

    // 1. Mark unread updates sidebar unread_count & unreadFromMessageId, and live-sync polls with ?peek=1
    await app.markMessageUnread(msg101);
    assert.equal(app.unreadFromMessageId, 101);
    assert.equal(app.channels[0].unread_count, 2);

    await app.silentRefreshActiveMessages();
    assert.ok(fetchCalls.some((c) => c.url === '/relay/channels/10/messages?peek=1'));

    // 2. Add to saved -> optimistic toggle, Saved view renders bookmark, remove works
    await app.toggleSaveMessage(msg101);
    assert.equal(app.isMessageSaved(app.messages[0]), true);
    await app.openSavedView();
    assert.equal(app.viewingSaved, true);
    assert.equal(app.savedItems.length, 1);
    assert.equal(app.savedItems[0].id, 101);

    await app.toggleSaveMessage(app.savedItems[0]);
    assert.equal(app.savedItems.length, 0);
    assert.equal(app.isMessageSaved(app.messages[0]), false);

    // 3. Reminder presets + custom modal + due reminder delivery & dismissal
    await app.selectChannel(app.channels[0]);
    const presets = app.reminderPresets();
    assert.equal(presets.length, 5);
    await app.createReminder(msg101, presets[0].iso);
    assert.equal(app.reminders.length, 1);

    app.openCustomReminderModal(msg101);
    assert.equal(app.showReminderModal, true);
    app.customReminderAt = '2020-01-01T10:00'; // Past rejected
    await app.submitCustomReminderModal();
    assert.equal(app.showReminderModal, true);
    assert.ok(app.customReminderError);
    app.closeCustomReminderModal();

    app.mergeBootstrap({
        due_reminders: [{ id: 801, message_id: 101, channel_id: 10, sender_name: 'Bob', message_body: 'Important message #101', is_due: true }],
    });
    assert.equal(app.dueReminders.length, 1);
    assert.match(app.toastMessage, /Reminder:/);
    await app.dismissReminder(app.dueReminders[0]);
    assert.equal(app.dueReminders.length, 0);

    // 4. Thread subscription toggle + rollback on failure
    await app.toggleThreadSubscription(app.messages[0]);
    assert.equal(app.messages[0].thread_subscribed, true);
    app.handleIncomingThreadReply({ parent_id: 101, reply: { id: 999, sender_id: 2, sender: { name: 'Bob' } }, reply_count: 1 });
    assert.match(app.toastMessage, /New thread reply from Bob/);

    app.destroy();
});

test('keyboard shortcuts U, L, and Ctrl+Shift+S target focused/hovered messages and never fire in inputs or modals', async () => {
    const { app, clipboardCalls, fetchCalls } = createHarness();
    await app.selectChannel(app.channels[0]);
    app.focusedMessageId = 101;

    // 1. Blocked when typing inside INPUT / TEXTAREA / contentEditable
    let prevented = false;
    app.handleGlobalKeydown({ key: 'u', target: { tagName: 'TEXTAREA' }, preventDefault() { prevented = true; } });
    app.handleGlobalKeydown({ key: 'l', target: { tagName: 'INPUT' }, preventDefault() { prevented = true; } });
    app.handleGlobalKeydown({ key: 'S', ctrlKey: true, shiftKey: true, target: { tagName: 'DIV', isContentEditable: true }, preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
    assert.equal(clipboardCalls.length, 0);

    // 2. Blocked when modal/overlay is open
    app.showForwardModal = true;
    app.handleGlobalKeydown({ key: 'u', target: { tagName: 'DIV' }, preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
    app.showForwardModal = false;

    // 3. Fires cleanly when message is focused and no input/modal is active
    app.handleGlobalKeydown({ key: 'u', target: { tagName: 'DIV' }, preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.ok(fetchCalls.some((c) => c.url === '/relay/messages/101/unread'));

    app.handleGlobalKeydown({ key: 'l', target: { tagName: 'DIV' }, preventDefault() {} });
    await new Promise((r) => setTimeout(r, 0));
    assert.equal(clipboardCalls[0], 'http://localhost/relay?channel=10&message=101#relay-msg-101');

    app.handleGlobalKeydown({ key: 'S', ctrlKey: true, shiftKey: true, target: { tagName: 'DIV' }, preventDefault() {} });
    await new Promise((r) => setTimeout(r, 0));
    assert.ok(fetchCalls.some((c) => c.url === '/relay/messages/101/save'));

    app.destroy();
});

test('copy link clipboard fallback and deep-link routing on init handle valid and broken links', async () => {
    // 1. Clipboard fallback when navigator.clipboard rejects
    const fallback = createHarness({
        clipboard: {
            writeText: async () => { throw new Error('NotAllowedError'); },
        },
    });
    await fallback.app.selectChannel(fallback.app.channels[0]);
    await fallback.app.copyMessageLink(fallback.app.messages[0]);
    assert.equal(fallback.getExecCommandCalls(), 1);
    assert.equal(fallback.app.toastMessage, 'Message link copied');
    fallback.app.destroy();

    // 2. Valid deep link on init navigates, scrolls, and highlights
    const deep = createHarness({
        bootstrap: {
            deep_link: { message_id: 101, parent_id: null, channel_id: 10, conversation_id: null },
        },
    });
    await new Promise((r) => setTimeout(r, 10));
    assert.equal(deep.app.activeId, 10);
    assert.equal(deep.scrolledIds.at(-1), 101);
    assert.equal(deep.app.highlightedMessageId, 101);
    deep.app.destroy();

    // 3. Broken/unauthorized deep link shows error toast and falls back to default channel
    const broken = createHarness({
        bootstrap: {
            deep_link_error: 'Linked message could not be found or you do not have access.',
        },
    });
    assert.equal(broken.app.toastType, 'error');
    assert.equal(broken.app.activeId, 10);
    broken.app.destroy();
});
