<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Events\PresenceUpdated;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatConversation;
use Abdu1hanan\Relay\Models\ChatInvitation;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Models\ChatUserPresence;
use Abdu1hanan\Relay\Services\PresenceService;
use Abdu1hanan\Relay\Tests\TestCase;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

class Phase1PresenceAndMenusTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_presence_transitions_heartbeat_manual_away_auto_away_dnd_and_offline(): void
    {
        $alice = $this->createUser(['name' => 'Alice']);
        $bob = $this->createUser(['name' => 'Bob']);

        // Initially offline before heartbeat or page load (visible via users directory & null/offline presence)
        $usersRes = $this->actingAs($bob)->getJson('/relay/users')->assertStatus(200);
        $aliceEntry = collect($usersRes->json('users'))->firstWhere('id', $alice->id);
        $this->assertNotNull($aliceEntry);
        $this->assertSame('offline', $aliceEntry['presence']);

        // Alice sends heartbeat -> active
        $this->actingAs($alice)
            ->postJson('/relay/presence/heartbeat', ['active' => true])
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'active');

        // Alice manually sets Away -> away
        $this->actingAs($alice)
            ->postJson('/relay/presence/availability', ['availability' => 'away'])
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'away')
            ->assertJsonPath('presence.is_manual_away', true);

        // Subsequent heartbeat preserves manual away
        $this->actingAs($alice)
            ->postJson('/relay/presence/heartbeat', ['active' => true])
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'away')
            ->assertJsonPath('presence.is_manual_away', true);

        // Alice sets Do Not Disturb
        $this->actingAs($alice)
            ->postJson('/relay/presence/availability', ['availability' => 'dnd'])
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'dnd');

        // Alice switches back to active
        $this->actingAs($alice)
            ->postJson('/relay/presence/availability', ['availability' => 'active'])
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'active')
            ->assertJsonPath('presence.is_manual_away', false);

        // Auto-away when last_active_at exceeds away_after_seconds while last_seen_at is fresh
        $awaySeconds = config('relay.presence.away_after_seconds', 300);
        ChatUserPresence::where('user_id', $alice->id)->update([
            'last_seen_at' => now(),
            'last_active_at' => now()->subSeconds($awaySeconds + 15),
        ]);
        $alicePresence = ChatUserPresence::where('user_id', $alice->id)->first();
        $this->assertSame('away', app(PresenceService::class)->effectivePresence($alicePresence));

        // Offline when last_seen_at exceeds offline_after_seconds
        $offlineSeconds = config('relay.presence.offline_after_seconds', 90);
        ChatUserPresence::where('user_id', $alice->id)->update([
            'last_seen_at' => now()->subSeconds($offlineSeconds + 15),
        ]);
        $alicePresence->refresh();
        $this->assertSame('offline', app(PresenceService::class)->effectivePresence($alicePresence));

        // Bring back online then test explicit offline disconnect endpoint
        $this->actingAs($alice)->postJson('/relay/presence/heartbeat', ['active' => true])->assertStatus(200);
        $this->actingAs($alice)
            ->postJson('/relay/presence/offline')
            ->assertStatus(200)
            ->assertJsonPath('presence.presence', 'offline');
    }

    public function test_presence_updates_broadcast_when_enabled(): void
    {
        config()->set('relay.broadcasting.enabled', true);
        Event::fake([PresenceUpdated::class]);

        $alice = $this->createUser();

        $this->actingAs($alice)->postJson('/relay/presence/heartbeat')->assertStatus(200);
        $this->actingAs($alice)->postJson('/relay/presence/availability', ['availability' => 'away'])->assertStatus(200);
        $this->actingAs($alice)->postJson('/relay/presence/status', ['status_text' => 'Deep work', 'status_emoji' => '🎯'])->assertStatus(200);
        $this->actingAs($alice)->postJson('/relay/presence/offline')->assertStatus(200);

        Event::assertDispatched(PresenceUpdated::class, 4);
    }

    public function test_custom_status_with_expiry_and_clear(): void
    {
        $now = Carbon::parse('2026-12-31 10:00:00');
        Carbon::setTestNow($now);

        $alice = $this->createUser();

        $this->actingAs($alice)
            ->postJson('/relay/presence/status', [
                'status_emoji' => '📅',
                'status_text' => 'In a meeting',
                'expires_in' => '30m',
            ])
            ->assertStatus(200)
            ->assertJsonPath('presence.status_emoji', '📅')
            ->assertJsonPath('presence.status_text', 'In a meeting')
            ->assertJsonPath('current_user.status_text', 'In a meeting');

        // Still active at +20m
        Carbon::setTestNow($now->copy()->addMinutes(20));
        $this->actingAs($alice)
            ->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('current_user.status_text', 'In a meeting');

        // Automatically expired at +31m
        Carbon::setTestNow($now->copy()->addMinutes(31));
        $this->actingAs($alice)
            ->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('current_user.status_text', null)
            ->assertJsonPath('current_user.status_emoji', null);

        // Set non-expiring status and clear manually
        $this->actingAs($alice)
            ->postJson('/relay/presence/status', [
                'status_emoji' => '🚀',
                'status_text' => 'Shipping',
                'expires_in' => 'never',
            ])
            ->assertStatus(200)
            ->assertJsonPath('current_user.status_text', 'Shipping');

        $this->actingAs($alice)
            ->deleteJson('/relay/presence/status')
            ->assertStatus(200)
            ->assertJsonPath('presence.status_text', null)
            ->assertJsonPath('presence.status_emoji', null);
    }

    public function test_pause_notifications_and_resume(): void
    {
        $now = Carbon::parse('2026-12-31 12:00:00');
        Carbon::setTestNow($now);

        $alice = $this->createUser();

        $this->actingAs($alice)
            ->postJson('/relay/presence/notifications', ['duration' => '1h'])
            ->assertStatus(200)
            ->assertJsonPath('presence.notifications_paused', true);

        // Resume explicitly
        $this->actingAs($alice)
            ->postJson('/relay/presence/notifications', ['duration' => 'resume'])
            ->assertStatus(200)
            ->assertJsonPath('presence.notifications_paused', false)
            ->assertJsonPath('presence.notifications_paused_until', null);
    }

    public function test_profile_update_display_name_and_avatar_upload_and_removal(): void
    {
        Storage::fake('local');

        $alice = $this->createUser(['name' => 'Alice Original']);
        $file = UploadedFile::fake()->image('avatar.png', 128, 128);

        $res = $this->actingAs($alice)
            ->post('/relay/profile', [
                'display_name' => 'Alice Updated',
                'avatar' => $file,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('current_user.name', 'Alice Updated')
            ->assertJsonPath('current_user.initials', 'AU');

        $avatarUrl = $res->json('current_user.avatar');
        $this->assertNotNull($avatarUrl);
        $this->assertStringContainsString("/relay/avatars/{$alice->id}", $avatarUrl);

        // Fetch avatar route
        $this->actingAs($alice)
            ->get($avatarUrl)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        // Missing user avatar returns 404
        $this->actingAs($alice)
            ->get('/relay/avatars/999999')
            ->assertStatus(404);

        // Remove avatar
        $this->actingAs($alice)
            ->postJson('/relay/profile', [
                'display_name' => 'Alice Updated',
                'remove_avatar' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('current_user.avatar', null);
    }

    public function test_sign_out_marks_user_offline_and_logs_out(): void
    {
        $alice = $this->createUser();
        $this->actingAs($alice)->postJson('/relay/presence/heartbeat')->assertStatus(200);

        $this->actingAs($alice)
            ->postJson('/relay/logout')
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $this->assertGuest();

        $presence = ChatUserPresence::where('user_id', $alice->id)->first();
        $this->assertSame('offline', app(PresenceService::class)->effectivePresence($presence));
    }

    public function test_workspace_menu_single_org_and_multi_tenant_switching(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $this->actingAs($admin)->postJson('/relay/presence/heartbeat')->assertStatus(200);

        // Single-org fallback
        $this->actingAs($admin)
            ->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('workspace.is_multi_tenant', false)
            ->assertJsonPath('workspace.member_count', 1)
            ->assertJsonPath('workspace.online_count', 1)
            ->assertJsonCount(1, 'workspaces');

        $this->actingAs($admin)
            ->postJson('/relay/workspace/switch', ['workspace_id' => 'org-2'])
            ->assertStatus(422);

        // Multi-tenant configured
        $switchedTo = null;
        config()->set('relay.workspace.workspaces_resolver', fn ($user) => [
            ['id' => 'org-1', 'name' => 'Acme HQ', 'domain' => 'acme.orbi.test', 'is_current' => true, 'member_count' => 12],
            ['id' => 'org-2', 'name' => 'Beta Labs', 'domain' => 'beta.orbi.test', 'is_current' => false, 'member_count' => 5],
        ]);
        config()->set('relay.workspace.switch_workspace_handler', function ($user, string $workspaceId) use (&$switchedTo) {
            if ($workspaceId === 'forbidden') {
                return false;
            }
            $switchedTo = $workspaceId;
            return true;
        });

        $this->actingAs($admin)
            ->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('workspace.is_multi_tenant', true)
            ->assertJsonPath('workspace.name', 'Acme HQ')
            ->assertJsonCount(2, 'workspaces');

        $this->actingAs($admin)
            ->postJson('/relay/workspace/switch', ['workspace_id' => 'forbidden'])
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson('/relay/workspace/switch', ['workspace_id' => 'org-2'])
            ->assertStatus(200)
            ->assertJsonPath('ok', true);

        $this->assertSame('org-2', $switchedTo);
    }

    public function test_group_chat_creation_messaging_and_isolation(): void
    {
        $alice = $this->createUser(['name' => 'Alice']);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $res = $this->actingAs($alice)
            ->postJson('/relay/dms', [
                'user_ids' => [$bob->id, $charlie->id],
                'name' => 'Launch Squad',
            ])
            ->assertStatus(200)
            ->assertJsonPath('conversation.is_group', true)
            ->assertJsonPath('conversation.display_name', 'Launch Squad')
            ->assertJsonPath('conversation.participant_count', 3);

        $convId = $res->json('conversation.id');
        $this->assertTrue(ChatConversation::findOrFail($convId)->includesUser($charlie->id));

        // Participant can send and read
        $this->actingAs($bob)
            ->postJson("/relay/dms/{$convId}/messages", ['body' => 'Ready for launch!'])
            ->assertStatus(201);

        $this->actingAs($charlie)
            ->getJson("/relay/dms/{$convId}/messages")
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages');

        // Bootstrap includes group chat for all participants
        $this->actingAs($charlie)
            ->getJson('/relay/bootstrap')
            ->assertStatus(200)
            ->assertJsonPath('conversations.0.id', $convId)
            ->assertJsonPath('conversations.0.is_group', true);

        // Outsider is blocked
        $this->actingAs($outsider)->getJson("/relay/dms/{$convId}/messages")->assertStatus(403);
        $this->actingAs($outsider)->postJson("/relay/dms/{$convId}/messages", ['body' => 'Nope'])->assertStatus(403);
    }

    public function test_invite_member_authorization_validation_and_revoke(): void
    {
        $member = $this->createUser(['is_admin' => false]);
        $admin = $this->createUser(['is_admin' => true]);

        // Non-admin blocked by default
        $this->actingAs($member)->getJson('/relay/invites')->assertStatus(403);
        $this->actingAs($member)->postJson('/relay/invites', ['email' => 'new@example.com'])->assertStatus(403);

        // Admin can invite
        $res = $this->actingAs($admin)
            ->postJson('/relay/invites', [
                'email' => 'NewHire@Example.com',
                'role' => 'member',
                'note' => 'Welcome aboard!',
            ])
            ->assertStatus(201)
            ->assertJsonPath('invitation.email', 'newhire@example.com')
            ->assertJsonPath('invitation.status', 'pending');

        $invId = $res->json('invitation.id');

        // Duplicate active pending invite blocked
        $this->actingAs($admin)
            ->postJson('/relay/invites', ['email' => 'newhire@example.com'])
            ->assertStatus(422);

        // Non-admin cannot revoke
        $this->actingAs($member)->deleteJson("/relay/invites/{$invId}")->assertStatus(403);

        // Admin can revoke
        $this->actingAs($admin)
            ->deleteJson("/relay/invites/{$invId}")
            ->assertStatus(200)
            ->assertJsonPath('invitation.status', 'revoked');

        $this->assertSame('revoked', ChatInvitation::findOrFail($invId)->status);

        // Custom can_invite callback grants invite permission
        config()->set('relay.can_invite', fn ($u) => true);
        $this->actingAs($member)
            ->postJson('/relay/invites', ['email' => 'contractor@example.com'])
            ->assertStatus(201);
    }

    public function test_channel_messages_batch_loads_presences_without_n_plus_1(): void
    {
        $admin = $this->createUser(['is_admin' => true]);
        $channel = ChatChannel::create([
            'name' => 'General',
            'slug' => 'general',
            'visibility' => 'public',
            'post_policy' => 'all_members',
            'created_by' => $admin->id,
        ]);

        for ($i = 0; $i < 8; $i++) {
            $u = $this->createUser();
            $this->actingAs($u)->postJson('/relay/presence/heartbeat')->assertStatus(200);
            ChatMessage::create([
                'channel_id' => $channel->id,
                'sender_id' => $u->id,
                'body' => "Message {$i}",
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)
            ->getJson("/relay/channels/{$channel->id}/messages")
            ->assertStatus(200)
            ->assertJsonCount(8, 'messages');

        $presenceQueries = collect(DB::getQueryLog())
            ->filter(fn ($q) => str_contains($q['query'], 'chat_user_presences'))
            ->count();

        DB::disableQueryLog();

        // Expect 1 batched query for sender presences + 1 markChannelAsRead/etc., never 8 per-message queries
        $this->assertLessThanOrEqual(2, $presenceQueries);
    }

    public function test_rendered_index_contains_phase1_menus_popovers_and_accessibility_roles(): void
    {
        $admin = $this->createUser(['is_admin' => true]);

        $this->actingAs($admin)
            ->get('/relay')
            ->assertStatus(200)
            ->assertSee('aria-label="Workspace menu"', false)
            ->assertSee('aria-label="Quick create menu"', false)
            ->assertSee('aria-label="Open profile menu"', false)
            ->assertSee('role="menu"', false)
            ->assertSee('role="menuitem"', false)
            ->assertSee('Create channel')
            ->assertSee('Start DM / Group chat')
            ->assertSee('Invite member')
            ->assertSee('Set yourself as away')
            ->assertSee('Pause notifications')
            ->assertSee('Sign out of')
            ->assertSee('closeAllMenus()', false);
    }
}
