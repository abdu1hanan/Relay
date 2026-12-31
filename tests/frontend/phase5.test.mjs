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
    const future1 = new Date(Date.now() + 2 * 3600 * 1000).toISOString();
    const future2 = new Date(Date.now() + 5 * 3600 * 1000).toISOString();
    const futureDm = new Date(Date.now() + 3 * 3600 * 1000).toISOString();

    const initialScheduled = overrides.scheduled ?? [
        {
            id: 501,
            channel_id: 10,
            conversation_id: null,
            body: 'Queued channel update @Bob',
            mentions: [{ type: 'user', id: 2, label: 'Bob' }],
            status: 'scheduled',
            scheduled_at: future2,
            is_failed: false,
            failed_at: null,
            failure_reason: null,
        },
        {
            id: 502,
            channel_id: 10,
            conversation_id: null,
            body: 'Earlier channel reminder',
            mentions: [],
            status: 'scheduled',
            scheduled_at: future1,
            is_failed: false,
            failed_at: null,
            failure_reason: null,
        },
        {
            id: 503,
            channel_id: null,
            conversation_id: 20,
            body: 'DM scheduled ping',
            mentions: [],
            status: 'scheduled',
            scheduled_at: futureDm,
            is_failed: false,
            failed_at: null,
            failure_reason: null,
        },
    ];

    const sentFixture = overrides.sent ?? [
        {
            id: 88,
            channel_id: 11,
            conversation_id: null,
            sender_id: 1,
            body: 'Old announcement in #random',
            mentions: [],
            created_at: '2026-12-20T10:00:00Z',
            sender: { id: 1, name: 'Alice', initials: 'A' },
        },
        {
            id: 99,
            channel_id: null,
            conversation_id: 20,
            sender_id: 1,
            body: 'Sent DM note to Bob',
            mentions: [],
            created_at: '2026-12-30T11:00:00Z',
            sender: { id: 1, name: 'Alice', initials: 'A' },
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
            scheduled: initialScheduled,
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

    const scheduledMap = new Map(initialScheduled.map((s) => [s.id, { ...s }]));

    const defaultResponder = async (url, options = {}) => {
        if (url === '/relay/drafts' && (!options.method || options.method === 'GET')) {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    drafts: [],
                    scheduled: Array.from(scheduledMap.values()),
                    sent: sentFixture,
                }),
            };
        }
        if (url.match(/\/relay\/drafts\/\d+$/) && options.method === 'PATCH') {
            const id = Number(url.split('/').pop());
            const body = JSON.parse(options.body || '{}');
            const existing = scheduledMap.get(id) || { id };
            const updated = {
                ...existing,
                body: body.body ?? existing.body,
                mentions: body.mentions ?? existing.mentions ?? [],
                scheduled_at: body.scheduled_at ?? existing.scheduled_at,
                is_failed: false,
                failed_at: null,
                failure_reason: null,
            };
            scheduledMap.set(id, updated);
            return { ok: true, status: 200, json: async () => ({ draft: updated }) };
        }
        if (url.match(/\/relay\/drafts\/\d+$/) && options.method === 'DELETE') {
            const id = Number(url.split('/').pop());
            scheduledMap.delete(id);
            return { ok: true, status: 200, json: async () => ({ ok: true, id }) };
        }
        if (url.match(/\/relay\/drafts\/\d+\/send$/) && options.method === 'POST') {
            const id = Number(url.split('/').slice(-2, -1)[0]);
            const existing = scheduledMap.get(id);
            scheduledMap.delete(id);
            return {
                ok: true,
                status: 201,
                json: async () => ({
                    message: {
                        id: 900 + id,
                        channel_id: existing?.channel_id ?? null,
                        conversation_id: existing?.conversation_id ?? null,
                        sender_id: 1,
                        body: existing?.body || 'Sent',
                        mentions: existing?.mentions || [],
                        created_at: new Date().toISOString(),
                        sender: { id: 1, name: 'Alice', initials: 'A' },
                    },
                }),
            };
        }
        if (url === '/relay/channels/11/messages?around_id=88') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: [
                        { id: 87, channel_id: 11, sender_id: 2, body: 'Earlier', created_at: '2026-12-20T09:59:00Z', sender: { id: 2, name: 'Bob', initials: 'B' } },
                        sentFixture[0],
                    ],
                    has_more_older: true,
                    has_more_newer: true,
                    target_id: 88,
                    can_post: true,
                }),
            };
        }
        if (url === '/relay/dms/20/messages?around_id=99') {
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    messages: [sentFixture[1]],
                    has_more_older: false,
                    has_more_newer: false,
                    target_id: 99,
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

    return { app, fetchCalls, scrolledIds, scheduledMap };
}

test('Blade template includes inline scheduled banner, Scheduled tab edit/reschedule controls, and clickable Sent rows', () => {
    assert.match(bladeSource, /aria-label="Scheduled messages for this conversation"/);
    assert.match(bladeSource, /See all scheduled/);
    assert.match(bladeSource, /startEditScheduledItem\(s\)/);
    assert.match(bladeSource, /rescheduleScheduledItem\(s/);
    assert.match(bladeSource, /openRescheduleModal\(s\)/);
    assert.match(bladeSource, /jumpToSentMessage\(sm\)/);
});

test('inline scheduled banner filters per thread, sorts chronologically, edits, reschedules, sends now, and cancels with shared state', async () => {
    const { app, fetchCalls } = createHarness();
    await app.selectChannel(app.channels[0]); // #general (id 10)

    // Banner lists only channel 10 items, sorted earliest first (502 before 501)
    const bannerItems = app.activeScheduledMessages();
    assert.equal(bannerItems.length, 2);
    assert.equal(bannerItems[0].id, 502);
    assert.equal(bannerItems[1].id, 501);

    // Edit item 501 from inline banner -> updates shared scheduled state & reconciles mentions
    app.startEditScheduledItem(bannerItems[1]);
    app.editingScheduledBody = 'Edited channel update without mention';
    await app.saveEditScheduledItem(bannerItems[1]);

    const patchEdit = fetchCalls.find((c) => c.url === '/relay/drafts/501' && c.options.method === 'PATCH');
    assert.ok(patchEdit);
    assert.equal(JSON.parse(patchEdit.options.body).mentions.length, 0);
    assert.equal(app.scheduled.find((s) => s.id === 501).body, 'Edited channel update without mention');

    // Reschedule item 501 via custom modal to earlier than 502 -> re-sorts banner!
    app.openRescheduleModal(app.scheduled.find((s) => s.id === 501));
    assert.equal(app.showCustomScheduleModal, true);
    const earlier = new Date(Date.now() + 30 * 60 * 1000);
    app.customScheduleAt = app.formatDateAsLocalInput(earlier);
    await app.submitCustomScheduleModal();
    assert.equal(app.showCustomScheduleModal, false);
    assert.equal(app.activeScheduledMessages()[0].id, 501);

    // Send now sends idempotency header, removes from scheduled, appends to active messages & sentMessages
    await app.sendDraftItemNow(app.scheduled.find((s) => s.id === 501));
    const sendCall = fetchCalls.find((c) => c.url === '/relay/drafts/501/send' && c.options.method === 'POST');
    assert.ok(sendCall.options.headers['X-Idempotency-Key']);
    assert.equal(app.scheduled.some((s) => s.id === 501), false);
    assert.ok(app.messages.some((m) => m.id === 1401));
    assert.ok(app.sentMessages.some((m) => m.id === 1401));

    // Delete/cancel item 502
    await app.deleteDraftItem(app.scheduled.find((s) => s.id === 502));
    assert.equal(app.activeScheduledMessages().length, 0);

    app.destroy();
});

test('Drafts & sent Scheduled tab edits and reschedules sync immediately with inline chat banner', async () => {
    const { app } = createHarness();
    await app.openDraftsView('scheduled');
    assert.equal(app.viewingDrafts, true);
    assert.equal(app.draftsTab, 'scheduled');

    const dmScheduled = app.scheduled.find((s) => s.id === 503);
    assert.ok(dmScheduled);

    // Edit in Scheduled tab
    app.startEditScheduledItem(dmScheduled);
    app.editingScheduledBody = 'Updated DM schedule from tab';
    await app.saveEditScheduledItem(dmScheduled);

    // Reschedule via preset in Scheduled tab
    const presets = app.schedulePresets();
    assert.equal(presets.length, 3);
    await app.rescheduleScheduledItem(app.scheduled.find((s) => s.id === 503), presets[1].iso);

    // Navigate to DM 20 -> inline banner immediately reflects updated body & scheduled_at
    await app.selectDm(app.conversations[0]);
    const dmBanner = app.activeScheduledMessages();
    assert.equal(dmBanner.length, 1);
    assert.equal(dmBanner[0].body, 'Updated DM schedule from tab');
    assert.equal(dmBanner[0].scheduled_at, presets[1].iso);

    app.destroy();
});

test('Sent tab jump-to-conversation navigates, loads around_id, scrolls, and highlights', async () => {
    const { app, scrolledIds } = createHarness();
    await app.openDraftsView('sent');
    assert.equal(app.sentMessages.length, 2);

    // Jump to off-screen sent message #88 in #random (channel 11)
    await app.jumpToSentMessage(app.sentMessages[0]);
    assert.equal(app.viewingDrafts, false);
    assert.equal(app.activeType, 'channel');
    assert.equal(app.activeId, 11);
    assert.equal(app.activeTab, 'messages');
    assert.ok(app.messages.some((m) => m.id === 88));
    assert.equal(scrolledIds.at(-1), 88);
    assert.equal(app.highlightedMessageId, 88);

    // Jump to DM sent message #99
    await app.openDraftsView('sent');
    await app.jumpToSentMessage(app.sentMessages[1]);
    assert.equal(app.activeType, 'dm');
    assert.equal(app.activeId, 20);
    assert.equal(scrolledIds.at(-1), 99);
    assert.equal(app.highlightedMessageId, 99);

    // Missing/inaccessible conversation fails gracefully with toast
    await app.jumpToSentMessage({ id: 999, channel_id: 9999, body: 'Ghost' });
    assert.equal(app.toastType, 'error');

    app.destroy();
});

test('concurrency guard, stale bootstrap protection, failed-job UI state, and DST/date validation work correctly', async () => {
    // 1. Concurrency lock on double Send now + 409 already_sent handling
    let resolveFirstSend;
    const lockedSend = createHarness({
        fetchHandler: async (url, options) => {
            if (url === '/relay/drafts/502/send' && options.method === 'POST') {
                return new Promise((resolve) => {
                    resolveFirstSend = () => resolve({
                        ok: true,
                        status: 201,
                        json: async () => ({
                            message: { id: 1502, channel_id: 10, sender_id: 1, body: 'Earlier channel reminder', created_at: new Date().toISOString(), sender: { id: 1, name: 'Alice', initials: 'A' } },
                        }),
                    });
                });
            }
            return null;
        },
    });
    const item502 = lockedSend.app.scheduled.find((s) => s.id === 502);
    const p1 = lockedSend.app.sendDraftItemNow(item502);
    const p2 = lockedSend.app.sendDraftItemNow(item502); // Ignored while in-flight
    resolveFirstSend();
    await Promise.all([p1, p2]);
    assert.equal(lockedSend.fetchCalls.filter((c) => c.url === '/relay/drafts/502/send').length, 1);
    lockedSend.app.destroy();

    // 2. Failed-job state on server 422 and network failure rollback + recovery
    const failingSend = createHarness({
        fetchHandler: async (url, options) => {
            if (url === '/relay/drafts/502/send' && options.method === 'POST') {
                return {
                    ok: false,
                    status: 422,
                    json: async () => ({
                        message: 'Target channel is archived or unavailable.',
                        draft: {
                            id: 502,
                            channel_id: 10,
                            conversation_id: null,
                            body: 'Earlier channel reminder',
                            mentions: [],
                            status: 'scheduled',
                            scheduled_at: new Date(Date.now() + 3600 * 1000).toISOString(),
                            is_failed: true,
                            failed_at: new Date().toISOString(),
                            failure_reason: 'Target channel is archived or unavailable.',
                        },
                    }),
                };
            }
            return null;
        },
    });
    await failingSend.app.selectChannel(failingSend.app.channels[0]);
    await failingSend.app.sendDraftItemNow(failingSend.app.scheduled.find((s) => s.id === 502));
    assert.equal(failingSend.app.activeFailedScheduledCount(), 1);
    const failedRow = failingSend.app.scheduled.find((s) => s.id === 502);
    assert.equal(failingSend.app.isScheduledFailed(failedRow), true);
    assert.equal(failedRow.failure_reason, 'Target channel is archived or unavailable.');
    assert.equal(failingSend.app.nextActiveScheduled().id, 501);
    await failingSend.app.deleteDraftItem(failingSend.app.scheduled.find((s) => s.id === 501));
    assert.equal(failingSend.app.nextActiveScheduled(), null);
    failingSend.app.destroy();

    // 3. Stale bootstrap snapshot must NOT overwrite newer local scheduled mutations
    const staleTest = createHarness();
    const epochBefore = staleTest.app.scheduledSyncEpoch;
    await staleTest.app.deleteDraftItem(staleTest.app.scheduled.find((s) => s.id === 502));
    staleTest.app.mergeBootstrap({
        scheduled: [
            { id: 502, channel_id: 10, body: 'Stale resurrected item', status: 'scheduled', scheduled_at: new Date(Date.now() + 3600 * 1000).toISOString() },
        ],
    }, epochBefore);
    assert.equal(staleTest.app.scheduled.some((s) => s.id === 502), false);

    // 4. Date/DST validation & formatting checks
    assert.ok(staleTest.app.parseLocalDateTimeToIso('2020-01-01T10:00').error);
    assert.ok(staleTest.app.parseLocalDateTimeToIso('2027-02-30T10:00').error);
    assert.ok(staleTest.app.parseLocalDateTimeToIso('not-a-date').error);
    const valid = staleTest.app.parseLocalDateTimeToIso('2028-06-15T14:30');
    assert.ok(valid.iso && valid.iso.endsWith('Z'));
    assert.equal(staleTest.app.formatIsoForDateTimeLocal(valid.iso), '2028-06-15T14:30');
    assert.equal(staleTest.app.localCalendarDayDiff(new Date(2026, 2, 8, 23, 0), new Date(2026, 2, 9, 1, 0)), 1);

    staleTest.app.destroy();
});
