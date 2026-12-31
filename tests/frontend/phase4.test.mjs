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
    let nextDraftId = 900;
    const savedDrafts = new Map();

    const fixtures = {
        bootstrap: {
            current_user: { id: 1, name: 'Alice', email: 'alice@example.com', initials: 'A', is_admin: true, can_invite: true, presence: 'active' },
            presences: {
                1: { user_id: 1, presence: 'active' },
                2: { user_id: 2, presence: 'active' },
                3: { user_id: 3, presence: 'away' },
            },
            workspace: { id: 'ws-1', name: 'Orbi', initials: 'O', member_count: 3, online_count: 2 },
            workspaces: [{ id: 'ws-1', name: 'Orbi', is_current: true }],
            departments: [
                { id: 100, name: 'Engineering', member_count: 5 },
                { id: 101, name: 'HR', member_count: 3 },
            ],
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
        if (url === '/relay/users' || url.startsWith('/relay/users?')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    users: [
                        { id: 2, name: 'Bob', initials: 'B', email: 'bob@example.com' },
                        { id: 3, name: 'Charlie', initials: 'C', email: 'charlie@example.com' },
                    ],
                }),
            };
        }
        if (url === '/relay/drafts' && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            const id = nextDraftId++;
            const draft = {
                id,
                channel_id: body.channel_id ?? null,
                conversation_id: body.conversation_id ?? null,
                body: body.body,
                mentions: body.mentions || [],
                status: body.status || 'draft',
            };
            savedDrafts.set(id, draft);
            return { ok: true, status: 201, json: async () => ({ draft }) };
        }
        if (url.match(/\/relay\/drafts\/\d+$/) && options.method === 'PATCH') {
            const id = Number(url.split('/').pop());
            const body = JSON.parse(options.body || '{}');
            const existing = savedDrafts.get(id) || { id };
            const updated = { ...existing, body: body.body ?? existing.body, mentions: body.mentions ?? existing.mentions ?? [] };
            savedDrafts.set(id, updated);
            return { ok: true, status: 200, json: async () => ({ draft: updated }) };
        }
        if (url.match(/\/relay\/drafts\/\d+$/) && options.method === 'DELETE') {
            const id = Number(url.split('/').pop());
            savedDrafts.delete(id);
            return { ok: true, status: 200, json: async () => ({ ok: true, id }) };
        }
        if (url.match(/\/(channels|dms)\/\d+\/messages$/) && options.method === 'POST') {
            const body = JSON.parse(options.body || '{}');
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    message: {
                        id: 777,
                        sender_id: 1,
                        body: body.body,
                        mentions: body.mentions || [],
                        created_at: '2026-12-31T12:00:00Z',
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    },
                }),
            };
        }
        if (url.match(/\/(channels|dms)\/\d+\/messages$/)) {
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

    const composerState = {
        style: {},
        scrollHeight: 36,
        selectionStart: 0,
        selectionEnd: 0,
        focused: false,
        focus() { this.focused = true; },
        setSelectionRange(s, e) { this.selectionStart = s; this.selectionEnd = e; },
    };

    app.$refs = {
        messageFeed: { scrollHeight: 100, scrollTop: 0 },
        composerInput: composerState,
        newMsgInput: { focus() {} },
    };

    const origSetInterval = globalThis.setInterval;
    globalThis.setInterval = () => 0;
    try {
        app.init();
    } finally {
        globalThis.setInterval = origSetInterval;
    }

    return { app, fetchCalls, savedDrafts, composerState };
}

test('inline @ mention autocomplete filters users, departments, and channels and supports keyboard selection', async () => {
    const { app, composerState, fetchCalls } = createHarness();
    await app.ensureAllUsersLoaded();

    // Email address should NOT trigger inline mention autocomplete
    app.draft = 'Reach me at alice@example.com';
    composerState.selectionStart = app.draft.length;
    app.handleComposerInput({ target: composerState });
    assert.equal(app.showMentionPicker, false);

    // Typing "@en" triggers inline autocomplete matching Engineering department & general channel
    app.draft = 'Hey @en';
    composerState.selectionStart = app.draft.length;
    app.handleComposerInput({ target: composerState });
    assert.equal(app.showMentionPicker, true);
    assert.equal(app.mentionQuery, 'en');
    assert.equal(app.mentionTriggerIndex, 4);

    const candidates = app.filteredMentionCandidates();
    assert.ok(candidates.some((c) => c.type === 'department' && c.label === 'Engineering'));
    assert.ok(candidates.some((c) => c.type === 'channel' && c.label === 'general'));

    // Filter to Bob and test ArrowDown + Enter selection (must NOT submit message)
    app.draft = 'Hello @';
    composerState.selectionStart = app.draft.length;
    app.handleComposerInput({ target: composerState });
    assert.ok(app.filteredMentionCandidates().some((c) => c.type === 'user' && c.label === 'Bob'));

    const initialCount = app.filteredMentionCandidates().length;
    app.handleComposerKeydown({ key: 'ArrowDown', shiftKey: false, preventDefault() {} });
    assert.equal(app.mentionActiveIndex, 1 % initialCount);
    app.handleComposerKeydown({ key: 'ArrowUp', shiftKey: false, preventDefault() {} });
    assert.equal(app.mentionActiveIndex, 0);

    // Select first candidate with Enter
    const firstCandidate = app.filteredMentionCandidates()[0];
    let prevented = false;
    app.handleComposerKeydown({ key: 'Enter', shiftKey: false, preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(app.showMentionPicker, false);
    assert.equal(app.draft, `Hello @${firstCandidate.label} `);
    assert.equal(app.composerMentions.length, 1);
    assert.equal(app.composerMentions[0].id, firstCandidate.id);
    assert.equal(app.composerMentions[0].type, firstCandidate.type);

    // Sending message transmits structured mentions and clears composerMentions
    await app.sendMessage();
    const sendCall = fetchCalls.find((c) => c.url === '/relay/channels/10/messages' && c.options.method === 'POST');
    assert.ok(sendCall);
    const sentPayload = JSON.parse(sendCall.options.body);
    assert.equal(sentPayload.mentions.length, 1);
    assert.equal(sentPayload.mentions[0].label, firstCandidate.label);
    assert.equal(app.composerMentions.length, 0);

    app.destroy();
});

test('auto-save drafts persist on navigation, restore on return, delete when cleared, and flush on unmount', async () => {
    const { app, fetchCalls, composerState } = createHarness();

    // Wait for initial channel 10 load
    await app.selectChannel(app.channels[0]);

    // Type unfinished text + mention in #general (channel 10)
    app.draft = 'Unfinished update for @Engineering';
    app.composerMentions = [{ type: 'department', id: 100, label: 'Engineering' }];
    composerState.selectionStart = app.draft.length;
    app.handleComposerInput({ target: composerState });

    // Switch to DM 20 -> auto-saves #general draft before switching
    await app.selectDm(app.conversations[0]);
    const postDraftCall = fetchCalls.find((c) => c.url === '/relay/drafts' && c.options.method === 'POST');
    assert.ok(postDraftCall, 'Expected auto-save POST /relay/drafts on navigation');
    const savedBody = JSON.parse(postDraftCall.options.body);
    assert.equal(savedBody.auto_save, true);
    assert.equal(savedBody.channel_id, 10);
    assert.equal(savedBody.mentions[0].label, 'Engineering');
    assert.equal(app.draft, '');
    assert.equal(app.drafts.length, 1);

    // Switch back to #general -> draft & mentions are automatically hydrated
    await app.selectChannel(app.channels[0]);
    assert.equal(app.draft, 'Unfinished update for @Engineering');
    assert.equal(app.composerMentions.length, 1);
    assert.ok(app.activeDraftId);

    // Clear composer text and navigate to #random -> auto-deletes empty draft
    const previousDraftId = app.activeDraftId;
    app.draft = '';
    app.draftDirty = true;
    await app.selectChannel(app.channels[1]);
    assert.ok(fetchCalls.some((c) => c.url === `/relay/drafts/${previousDraftId}` && c.options.method === 'DELETE'));
    assert.equal(app.drafts.length, 0);

    // Unmount / destroy flushes dirty draft with keepalive
    app.draft = 'Unsaved before closing tab';
    app.draftDirty = true;
    app.destroy();
    const keepaliveCall = fetchCalls.find((c) => c.url === '/relay/drafts' && c.options.keepalive === true);
    assert.ok(keepaliveCall, 'Expected keepalive draft flush on destroy/unmount');
});

test('formatMessageBody renders ordered, unordered, and nested lists safely with XSS protection and mention highlighting', () => {
    const { app } = createHarness();

    // 1. Unordered list
    const ulHtml = app.formatMessageBody('- First item\n- Second item');
    assert.match(ulHtml, /^<ul class="[^"]*list-disc[^"]*"><li>First item<\/li><li>Second item<\/li><\/ul>$/);

    // 2. Ordered list
    const olHtml = app.formatMessageBody('1. Step one\n2. Step two');
    assert.match(olHtml, /^<ol class="[^"]*list-decimal[^"]*"><li>Step one<\/li><li>Step two<\/li><\/ol>$/);

    // 3. Nested lists (ordered parent with unordered nested child)
    const nested = '1. Parent\n  - Child A\n  - Child B\n2. Next';
    const nestedHtml = app.formatMessageBody(nested);
    assert.ok(nestedHtml.includes('<ol class="my-1 list-decimal'));
    assert.ok(nestedHtml.includes('<li>Parent<ul class="mt-0.5 list-disc'));
    assert.ok(nestedHtml.includes('<li>Child A</li><li>Child B</li></ul></li><li>Next</li></ol>'));

    // 4. XSS inside list items is escaped
    const xssList = '- <script>alert(1)</script> [x](https://evil.com"onclick="alert(1))';
    const xssHtml = app.formatMessageBody(xssList);
    assert.ok(!xssHtml.includes('<script>'));
    assert.ok(!xssHtml.includes('onclick="alert'));
    assert.ok(xssHtml.includes('&lt;script&gt;alert(1)&lt;/script&gt;'));

    // 5. Code block with list-like lines does NOT become a <ul>
    const codeHtml = app.formatMessageBody('```\n- not a list\n1. also code\n```');
    assert.ok(codeHtml.includes('<pre'));
    assert.ok(!codeHtml.includes('<ul'));
    assert.ok(!codeHtml.includes('<ol'));

    // 6. Structured mentions highlight self (id=1) vs other user/department/channel safely
    const mentionedHtml = app.formatMessageBody(
        '- Notify @Alice and @Engineering in @general',
        [
            { type: 'user', id: 1, label: 'Alice' },
            { type: 'department', id: 100, label: 'Engineering' },
            { type: 'channel', id: 10, label: 'general' },
        ]
    );
    assert.ok(mentionedHtml.includes('data-mention-type="user" data-mention-id="1"'));
    assert.ok(mentionedHtml.includes('bg-amber-400/20'));
    assert.ok(mentionedHtml.includes('data-mention-type="department" data-mention-id="100"'));
    assert.ok(mentionedHtml.includes('data-mention-type="channel" data-mention-id="10"'));

    app.destroy();
});
