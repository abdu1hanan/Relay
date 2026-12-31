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
    let focusCalls = 0;

    const msg101 = {
        id: 101,
        channel_id: 10,
        conversation_id: null,
        parent_id: null,
        sender_id: 1,
        body: 'Deploy hotfix checklist',
        mentions: [],
        reactions: [],
        reply_count: 1,
        is_pinned: true,
        created_at: '2026-12-31T10:00:00Z',
        sender: { id: 1, name: 'Alice', initials: 'A' },
    };

    const reply205 = {
        id: 205,
        channel_id: 11,
        conversation_id: null,
        parent_id: 200,
        sender_id: 2,
        body: 'Hotfix thread reply verified',
        mentions: [],
        reactions: [],
        context_type: 'channel',
        context_id: 11,
        context_label: '#random',
        parent_preview: 'Parent thread #200',
        created_at: '2026-12-31T11:00:00Z',
        sender: { id: 2, name: 'Bob', initials: 'B' },
    };

    const parent200 = {
        id: 200,
        channel_id: 11,
        conversation_id: null,
        parent_id: null,
        sender_id: 1,
        body: 'Parent thread #200',
        mentions: [],
        reactions: [],
        reply_count: 1,
        created_at: '2026-12-31T10:55:00Z',
        sender: { id: 1, name: 'Alice', initials: 'A' },
    };

    const defaultBootstrap = {
        current_user: { id: 1, name: 'Alice', initials: 'A', is_admin: true },
        presences: {},
        workspace: { id: 'w1', name: 'Orbi', initials: 'O', member_count: 2, online_count: 1, is_multi_tenant: false },
        workspaces: [],
        departments: [],
        drafts: [],
        scheduled: [],
        saved_message_ids: [],
        reminders: [],
        due_reminders: [],
        app_actions: [],
        channels: [
            { id: 10, name: 'general', slug: 'general', visibility: 'public', unread_count: 0, can_post: true },
            { id: 11, name: 'random', slug: 'random', visibility: 'public', unread_count: 0, can_post: true },
        ],
        browsable_channels: [
            { id: 10, name: 'general', slug: 'general', visibility: 'public', unread_count: 0, can_post: true },
            { id: 11, name: 'random', slug: 'random', visibility: 'public', unread_count: 0, can_post: true },
        ],
        conversations: [
            { id: 20, is_group: false, display_name: 'Bob', other_user: { id: 2, name: 'Bob', initials: 'B' }, unread_count: 0 },
        ],
    };

    const fakeDoc = {
        hidden: false,
        title: 'Relay',
        activeElement: null,
        querySelector: () => null,
        getElementById: () => ({ scrollIntoView: () => {} }),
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
        fetchCalls.push({ url, method });

        if (typeof overrides.fetchHandler === 'function') {
            const custom = await overrides.fetchHandler(url, method);
            if (custom) return custom;
        }

        if (url === '/relay/users') {
            return { ok: true, status: 200, json: async () => ({ users: [{ id: 1, name: 'Alice' }, { id: 2, name: 'Bob' }] }) };
        }

        if (url.startsWith('/relay/search')) {
            const queryStr = url.split('?')[1] || '';
            const qs = new URLSearchParams(queryStr);
            const page = Number(qs.get('page') || 1);
            if (page === 2) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        results: [{ ...msg101, context_label: '#general', parent_preview: null }],
                        total: 2,
                        page: 2,
                        per_page: 15,
                        has_more: false,
                    }),
                };
            }
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    results: [reply205],
                    total: 2,
                    page: 1,
                    per_page: 15,
                    has_more: true,
                }),
            };
        }

        if (url.startsWith('/relay/channels/11/messages')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({ messages: [parent200], pins: [], can_post: true }),
            };
        }

        if (url.startsWith('/relay/messages/200/replies')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({ parent: parent200, replies: [reply205], has_more_older: false, can_post: true }),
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
    app.$refs = {
        globalSearchInput: {
            focus: () => { focusCalls++; },
        },
    };
    app.activeType = 'channel';
    app.activeId = 10;
    app.activeItem = defaultBootstrap.channels[0];
    app.messages = [msg101];

    return {
        app,
        fetchCalls,
        getFocusCalls: () => focusCalls,
    };
}

test('global search runs debounced queries with filters, paginates, and jumps cleanly to thread replies', async () => {
    const { app, fetchCalls } = createHarness();

    app.globalSearchQuery = 'hotfix';
    app.searchScope = 'threads';
    app.searchFilters.fromUserId = '2';
    app.searchFilters.inTarget = 'channel:11';
    app.searchFilters.afterDate = '2026-12-01';
    app.searchFilters.beforeDate = '2026-12-31';

    await app.runGlobalSearch({ page: 1 });

    const searchCall = fetchCalls.find((c) => c.url.startsWith('/relay/search'));
    assert.ok(searchCall, 'Expected GET /relay/search call');
    const qs = new URLSearchParams(searchCall.url.split('?')[1]);
    assert.equal(qs.get('q'), 'hotfix');
    assert.equal(qs.get('scope'), 'threads');
    assert.equal(qs.get('from_user_id'), '2');
    assert.equal(qs.get('in_type'), 'channel');
    assert.equal(qs.get('in_id'), '11');
    assert.equal(qs.get('after'), '2026-12-01');
    assert.equal(qs.get('before'), '2026-12-31');

    assert.equal(app.searchTotal, 2);
    assert.equal(app.searchHasMore, true);
    assert.equal(app.searchResults.length, 1);

    // Load more appends page 2 without dropping page 1
    await app.loadMoreSearchResults();
    assert.equal(app.searchHasMore, false);
    assert.equal(app.searchResults.length, 2);

    // Keyboard navigation Enter on index 0 (after matching channels when scope=threads -> index 0 is reply205)
    app.searchFocused = true;
    await app.handleGlobalSearchKeydown({ key: 'ArrowDown', preventDefault: () => {} });
    assert.equal(app.searchActiveIndex, 0);
    await app.handleGlobalSearchKeydown({ key: 'Enter', preventDefault: () => {} });

    // Jumped to channel #11 AND opened parent thread #200 drawer
    assert.equal(app.searchFocused, false);
    assert.equal(app.activeType, 'channel');
    assert.equal(app.activeId, 11);
    assert.equal(app.activeThreadParent?.id, 200);
    assert.equal(app.threadReplies.length, 1);
    assert.equal(app.threadReplies[0].id, 205);
});

test('global search shortcut Ctrl+K, reset filters, jumpToOriginMessage, and destroy cleanup work safely', async () => {
    const { app, fetchCalls, getFocusCalls } = createHarness();

    app.handleGlobalKeydown({ key: 'k', ctrlKey: true, shiftKey: false, altKey: false, preventDefault: () => {} });
    assert.equal(app.searchFocused, true);
    assert.equal(getFocusCalls(), 1);

    app.searchScope = 'pinned';
    app.searchFilters.fromUserId = '1';
    app.globalSearchQuery = 'deploy';
    assert.equal(app.hasActiveSearchFilters(), true);

    app.resetSearchFilters(true);
    assert.equal(app.globalSearchQuery, '');
    assert.equal(app.searchScope, 'all');
    assert.equal(app.hasActiveSearchFilters(), false);
    assert.deepEqual(app.searchResults, []);

    // jumpToOriginMessage delegates cleanly to jumpToSentMessage (fixed Phase 9 audit item)
    await app.jumpToOriginMessage({ original_message_id: 205, source_type: 'channel', source_id: 11 });
    assert.ok(fetchCalls.some((c) => c.url.includes('/relay/channels/11/messages')));

    // destroy cleans up pending search debounce timer safely
    app.onGlobalSearchInput();
    app.destroy();
    assert.equal(app.searchDebounceTimer, null);
});

test('stale out-of-order search response is discarded cleanly', async () => {
    let resolveFirst;
    const { app } = createHarness({
        fetchHandler: async (url) => {
            if (!url.startsWith('/relay/search')) return null;
            if (url.includes('q=first')) {
                return await new Promise((r) => { resolveFirst = r; });
            }
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    results: [{ id: 500, channel_id: 10, body: 'Fresh hit', sender_id: 1, sender: { id: 1, name: 'Alice', initials: 'A' }, created_at: '2026-12-31T12:00:00Z' }],
                    total: 1,
                    page: 1,
                    per_page: 15,
                    has_more: false,
                }),
            };
        },
    });

    app.globalSearchQuery = 'first';
    const firstPromise = app.runGlobalSearch({ page: 1 });

    app.globalSearchQuery = 'second';
    await app.runGlobalSearch({ page: 1 });

    resolveFirst({
        ok: true,
        status: 200,
        json: async () => ({
            results: [{ id: 499, channel_id: 10, body: 'Stale hit', sender_id: 1, sender: { id: 1, name: 'Alice', initials: 'A' }, created_at: '2026-12-31T12:00:00Z' }],
            total: 1,
            page: 1,
            per_page: 15,
            has_more: false,
        }),
    });
    await firstPromise;

    assert.equal(app.searchResults.length, 1);
    assert.equal(app.searchResults[0].id, 500);
});

test('blade view exposes global search filters, scope tabs, and zero todo/task bloat', () => {
    assert.ok(bladeSource.includes('id="relay-global-search-panel"'));
    assert.ok(bladeSource.includes('aria-label="Filter by sender"'));
    assert.ok(bladeSource.includes('aria-label="Filter by channel or DM"'));
    assert.ok(bladeSource.includes('aria-label="Filter messages after date"'));
    assert.ok(bladeSource.includes('aria-label="Filter messages before date"'));
    assert.ok(bladeSource.includes('Load more results'));
    assert.ok(bladeSource.includes('Reset filters'));
    assert.equal(/todo|to-do/i.test(bladeSource), false);
});
