<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Models\ChatConversationPreference;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Tests\TestCase;

class Phase3HeaderDrawerAndPinsJumpTest extends TestCase
{
    public function test_notification_preference_persistence_for_channels_group_dms_and_direct_dms(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $chRes = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Product',
            'description' => 'Roadmap & releases',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'permissions' => [
                ['target_type' => 'user', 'target_id' => $bob->id, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201);
        $channelId = $chRes->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        // Default notification level is 'all'
        $bootBefore = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame('all', $bootBefore->json('channels.0.notification_level'));

        // Bob sets channel notifications to 'mentions', then 'muted'
        $this->actingAs($bob)
            ->postJson("/relay/channels/{$channelId}/notifications", ['notification_level' => 'mentions'])
            ->assertStatus(200)
            ->assertJsonPath('notification_level', 'mentions');

        $this->actingAs($bob)
            ->postJson("/relay/channels/{$channelId}/notifications", ['notification_level' => 'muted'])
            ->assertStatus(200)
            ->assertJsonPath('notification_level', 'muted');

        // Persisted in DB and bootstrap; Alice remains 'all'
        $this->assertDatabaseHas('chat_conversation_preferences', [
            'user_id' => $bob->id,
            'channel_id' => $channelId,
            'notification_level' => 'muted',
        ]);

        $bobBoot = $this->actingAs($bob)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame('muted', $bobBoot->json('channels.0.notification_level'));

        $aliceBoot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertSame('all', $aliceBoot->json('channels.0.notification_level'));

        // Outsider cannot update private channel notifications
        $this->actingAs($outsider)
            ->postJson("/relay/channels/{$channelId}/notifications", ['notification_level' => 'muted'])
            ->assertStatus(403);

        // Invalid notification level rejected
        $this->actingAs($bob)
            ->postJson("/relay/channels/{$channelId}/notifications", ['notification_level' => 'invalid'])
            ->assertStatus(422);

        // 1-to-1 DM preference persistence
        $dmRes = $this->actingAs($alice)
            ->postJson('/relay/dms', ['user_id' => $bob->id])
            ->assertStatus(200);
        $dmId = $dmRes->json('conversation.id');

        $this->actingAs($alice)
            ->postJson("/relay/dms/{$dmId}/notifications", ['notification_level' => 'muted'])
            ->assertStatus(200)
            ->assertJsonPath('notification_level', 'muted');

        // Group DM preference persistence
        $groupRes = $this->actingAs($alice)
            ->postJson('/relay/dms', ['user_ids' => [$bob->id, $charlie->id], 'name' => 'Launch'])
            ->assertStatus(200);
        $groupId = $groupRes->json('conversation.id');

        $this->actingAs($charlie)
            ->postJson("/relay/dms/{$groupId}/notifications", ['notification_level' => 'mentions'])
            ->assertStatus(200)
            ->assertJsonPath('notification_level', 'mentions');

        // Outsider cannot update DM notifications
        $this->actingAs($outsider)
            ->postJson("/relay/dms/{$groupId}/notifications", ['notification_level' => 'muted'])
            ->assertStatus(403);

        // Verify bootstrap reflects both DM preferences
        $aliceDmBoot = $this->actingAs($alice)->getJson('/relay/bootstrap')->assertStatus(200);
        $aliceDm = collect($aliceDmBoot->json('conversations'))->firstWhere('id', $dmId);
        $this->assertSame('muted', $aliceDm['notification_level']);

        $charlieDmBoot = $this->actingAs($charlie)->getJson('/relay/bootstrap')->assertStatus(200);
        $charlieGroup = collect($charlieDmBoot->json('conversations'))->firstWhere('id', $groupId);
        $this->assertSame('mentions', $charlieGroup['notification_level']);
        $this->assertSame(1, ChatConversationPreference::where('user_id', $charlie->id)->count());
    }

    public function test_leave_channel_flow_with_last_owner_guard_and_drawer_members(): void
    {
        $owner = $this->createUser(['name' => 'Owner', 'is_admin' => true]);
        $member = $this->createUser(['name' => 'Member']);

        $res = $this->actingAs($owner)->postJson('/relay/admin/channels', [
            'name' => 'Design',
            'description' => 'Design reviews',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);
        $channelId = $res->json('channel.id');

        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        // Drawer members endpoint shows both owner and member with roles and presence
        $membersRes = $this->actingAs($member)
            ->getJson("/relay/channels/{$channelId}/members")
            ->assertStatus(200)
            ->assertJsonCount(2, 'members')
            ->assertJsonPath('members.0.role', 'owner')
            ->assertJsonPath('members.1.role', 'member');
        $this->assertArrayHasKey('presence', $membersRes->json('members.0'));

        // Owner blocked from leaving while sole admin/owner
        $this->actingAs($owner)->postJson("/relay/channels/{$channelId}/leave")->assertStatus(422);

        // Regular member can leave cleanly
        $this->actingAs($member)->postJson("/relay/channels/{$channelId}/leave")->assertStatus(200);

        $bootMember = $this->actingAs($member)->getJson('/relay/bootstrap')->assertStatus(200);
        $this->assertEmpty($bootMember->json('channels'));
    }

    public function test_pins_endpoints_return_offscreen_pinned_messages_and_enforce_access(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $chRes = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Engineering',
            'visibility' => 'private',
            'post_policy' => 'all_members',
            'permissions' => [
                ['target_type' => 'user', 'target_id' => $bob->id, 'can_view' => true, 'can_post' => true],
            ],
        ])->assertStatus(201);
        $channelId = $chRes->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        // Create 60 messages so message #1..#10 are outside the default 50-message window
        $createdIds = [];
        for ($i = 1; $i <= 60; $i++) {
            $msg = ChatMessage::create([
                'channel_id' => $channelId,
                'sender_id' => $alice->id,
                'body' => "Message #{$i}",
            ]);
            $createdIds[] = $msg->id;
        }

        // Pin message #2 (off-screen) and message #58 (in-window)
        $this->actingAs($alice)->postJson("/relay/messages/{$createdIds[1]}/pin")->assertStatus(200);
        $this->actingAs($alice)->postJson("/relay/messages/{$createdIds[57]}/pin")->assertStatus(200);

        // Default feed only loads latest 50 (#11..#60)
        $feedRes = $this->actingAs($bob)->getJson("/relay/channels/{$channelId}/messages")
            ->assertStatus(200)
            ->assertJsonCount(50, 'messages')
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', false);
        $feedIds = collect($feedRes->json('messages'))->pluck('id')->all();
        $this->assertNotContains($createdIds[1], $feedIds);

        // Pins endpoint returns both pinned messages, including off-screen #2
        $pinsRes = $this->actingAs($bob)->getJson("/relay/channels/{$channelId}/pins")
            ->assertStatus(200)
            ->assertJsonCount(2, 'pins');
        $pinIds = collect($pinsRes->json('pins'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$createdIds[1], $createdIds[57]], $pinIds);

        // Outsider forbidden from viewing pins
        $this->actingAs($outsider)->getJson("/relay/channels/{$channelId}/pins")->assertStatus(403);

        // DM pins endpoint
        $dmRes = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200);
        $dmId = $dmRes->json('conversation.id');
        $dmMsg = ChatMessage::create([
            'conversation_id' => $dmId,
            'sender_id' => $bob->id,
            'body' => 'Pinned DM note',
            'is_pinned' => true,
            'pinned_by' => $bob->id,
            'pinned_at' => now(),
        ]);

        $this->actingAs($alice)->getJson("/relay/dms/{$dmId}/pins")
            ->assertStatus(200)
            ->assertJsonCount(1, 'pins')
            ->assertJsonPath('pins.0.id', $dmMsg->id);

        $this->actingAs($outsider)->getJson("/relay/dms/{$dmId}/pins")->assertStatus(403);
    }

    public function test_cursor_jump_around_id_and_bidirectional_pagination(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);

        $chRes = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'History',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201);
        $channelId = $chRes->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $ids = [];
        for ($i = 1; $i <= 70; $i++) {
            $ids[] = ChatMessage::create([
                'channel_id' => $channelId,
                'sender_id' => $alice->id,
                'body' => "Entry {$i}",
            ])->id;
        }

        // Jump to message #25 (index 24) with limit=20 -> 10 before (#15..#24) + #25 + 10 after (#26..#35) = 21 items
        $targetId = $ids[24];
        $jumpRes = $this->actingAs($bob)
            ->getJson("/relay/channels/{$channelId}/messages?around_id={$targetId}&limit=20")
            ->assertStatus(200)
            ->assertJsonPath('target_id', $targetId)
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', true)
            ->assertJsonCount(21, 'messages');

        $jumpIds = collect($jumpRes->json('messages'))->pluck('id')->all();
        $this->assertSame($ids[14], $jumpIds[0]);
        $this->assertContains($targetId, $jumpIds);
        $this->assertSame($ids[34], $jumpIds[count($jumpIds) - 1]);

        // Load newer messages after #35
        $newerRes = $this->actingAs($bob)
            ->getJson("/relay/channels/{$channelId}/messages?after_id={$ids[34]}&limit=20")
            ->assertStatus(200)
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', true)
            ->assertJsonCount(20, 'messages');
        $this->assertSame($ids[35], $newerRes->json('messages.0.id'));
        $this->assertSame($ids[54], $newerRes->json('messages.19.id'));

        // Load older messages before #15 -> returns #1..#14
        $olderRes = $this->actingAs($bob)
            ->getJson("/relay/channels/{$channelId}/messages?before_id={$ids[14]}&limit=20")
            ->assertStatus(200)
            ->assertJsonPath('has_more_older', false)
            ->assertJsonPath('has_more_newer', true)
            ->assertJsonCount(14, 'messages');
        $this->assertSame($ids[0], $olderRes->json('messages.0.id'));

        // Invalid or cross-channel around_id returns 404
        $otherChannel = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Other',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $otherMsg = ChatMessage::create([
            'channel_id' => $otherChannel,
            'sender_id' => $alice->id,
            'body' => 'Wrong channel',
        ]);

        $this->actingAs($bob)
            ->getJson("/relay/channels/{$channelId}/messages?around_id={$otherMsg->id}")
            ->assertStatus(404);

        // DM cursor jump works identically
        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $dmIds = [];
        for ($i = 1; $i <= 30; $i++) {
            $dmIds[] = ChatMessage::create([
                'conversation_id' => $dmId,
                'sender_id' => $bob->id,
                'body' => "DM {$i}",
            ])->id;
        }

        $this->actingAs($alice)
            ->getJson("/relay/dms/{$dmId}/messages?around_id={$dmIds[14]}&limit=10")
            ->assertStatus(200)
            ->assertJsonPath('target_id', $dmIds[14])
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', true)
            ->assertJsonCount(11, 'messages');
    }
}
