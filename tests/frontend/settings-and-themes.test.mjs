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

function createHarness() {
    const cssVars = {};
    const fetchCalls = [];

    const fakeDoc = {
        hidden: false,
        title: 'Relay',
        activeElement: null,
        documentElement: {
            style: {
                setProperty: (k, v) => { cssVars[k] = v; },
            },
        },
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
        const body = init.body && typeof init.body === 'string' ? JSON.parse(init.body) : null;
        fetchCalls.push({ url, method, body });

        if (url === '/relay/settings' && method === 'POST') {
            if (body?.reset_theme) {
                return { ok: true, status: 200, json: async () => ({ ok: true, preferences: {} }) };
            }
            return { ok: true, status: 200, json: async () => ({ ok: true, preferences: body }) };
        }
        return { ok: true, status: 200, json: async () => ({ messages: [], pins: [] }) };
    };

    const factory = extractRelayAppFactory();
    const app = factory(
        {
            bootstrap: {
                current_user: { id: 1, name: 'Alice', initials: 'A', is_admin: true, can_invite: true },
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
                default_theme: { sidebar_bg: '#111827', sidebar_text: '#f9fafb', primary_color: '#4f46e5', accent_color: '#6366f1' },
                user_preferences: {},
                channels: [{ id: 10, name: 'general', visibility: 'public', unread_count: 0, can_post: true }],
                browsable_channels: [],
                conversations: [],
            },
            roles: [],
            departments: [],
            broadcasting: { enabled: false },
            presenceConfig: { heartbeat_interval_seconds: 25 },
        },
        fakeDoc,
        fakeWindow,
        {},
        mockFetch,
        class FakeFormData { constructor() { this.m = new Map(); } append(k, v) { this.m.set(k, v); } }
    );

    app.$nextTick = (fn) => { if (typeof fn === 'function') fn(); };
    app.$refs = {};

    return { app, cssVars, fetchCalls };
}

test('centralized settings page opens profile as a side tab and switches across all settings tabs', () => {
    const { app } = createHarness();

    // Clicking View & edit profile opens centralized Settings page on the 'profile' side tab
    app.openProfileModal();
    assert.equal(app.showSettingsModal, true);
    assert.equal(app.settingsTab, 'profile');
    assert.equal(app.profileForm.displayName, 'Alice');

    app.openSettingsPage('theme');
    assert.equal(app.settingsTab, 'theme');
    app.openSettingsPage('general');
    assert.equal(app.settingsTab, 'general');
    app.closeAllMenus();
    assert.equal(app.showSettingsModal, false);
});

test('theme presets, custom color picker, CSS variable application, and reset work cleanly', async () => {
    const { app, cssVars, fetchCalls } = createHarness();

    const aubergine = app.themePresets.find((p) => p.id === 'aubergine');
    assert.ok(aubergine);
    app.selectThemePreset(aubergine);
    assert.equal(cssVars['--relay-sidebar-bg'], '#3f0e40');
    assert.equal(cssVars['--relay-primary'], '#611f69');
    assert.equal(cssVars['--relay-accent'], '#cd2553');

    await app.saveSettings('theme');
    const saveCall = fetchCalls.find((c) => c.url === '/relay/settings' && c.body?.theme);
    assert.ok(saveCall);
    assert.equal(saveCall.body.theme.preset, 'aubergine');

    await app.resetThemeToDefault();
    assert.equal(cssVars['--relay-sidebar-bg'], '#111827');
    assert.equal(cssVars['--relay-primary'], '#4f46e5');
});

test('general settings persist and control formatting bar and composer Enter behavior', async () => {
    const { app, fetchCalls } = createHarness();

    app.generalSettings.time_format = '24h';
    app.generalSettings.enter_to_send = false;
    app.generalSettings.show_formatting_bar = false;
    await app.saveSettings('general');

    assert.equal(app.showFormattingBar, false);
    const saveCall = fetchCalls.find((c) => c.url === '/relay/settings' && c.body?.general);
    assert.ok(saveCall);
    assert.equal(saveCall.body.general.enter_to_send, false);

    // Plain Enter does NOT send when enter_to_send is false
    let prevented = false;
    app.draft = 'Hello';
    app.activeType = 'channel';
    app.activeId = 10;
    app.handleComposerKeydown({ key: 'Enter', shiftKey: false, ctrlKey: false, metaKey: false, preventDefault: () => { prevented = true; } });
    assert.equal(prevented, false);

    // Ctrl+Enter sends when enter_to_send is false
    app.handleComposerKeydown({ key: 'Enter', shiftKey: false, ctrlKey: true, metaKey: false, preventDefault: () => { prevented = true; } });
    assert.equal(prevented, true);
});

test('blade view includes centralized Settings modal with all side tabs and color pickers', () => {
    assert.ok(bladeSource.includes('aria-label="Settings and preferences"'));
    assert.ok(bladeSource.includes('Themes &amp; Colors') || bladeSource.includes('Themes & Colors'));
    assert.ok(bladeSource.includes('Custom Theme Colors'));
    assert.ok(bladeSource.includes('Notifications & Status'));
    assert.ok(bladeSource.includes('Preferences &amp; settings'));
});
