<?php

namespace Abdu1hanan\Relay\Tests\Feature;

use Abdu1hanan\Relay\Events\ThreadReplyCreated;
use Abdu1hanan\Relay\Models\ChatChannel;
use Abdu1hanan\Relay\Models\ChatMessage;
use Abdu1hanan\Relay\Tests\TestCase;
use Illuminate\Support\Facades\Event;

class Phase7ThreadingAndForwardingTest extends TestCase
{
    public function test_thread_replies_pagination_parent_counters_and_broadcasts(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);

        $channelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Engineering',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);
        $this->actingAs($charlie)->postJson("/relay/channels/{$channelId}/join")->assertStatus(200);

        $parentId = $this->actingAs($alice)->postJson("/relay/channels/{$channelId}/messages", [
            'body' => 'Kickoff architecture review',
        ])->assertStatus(201)->json('message.id');

        // Post replies from Bob and Charlie (dispatches ThreadReplyCreated)
        config(['relay.broadcasting.enabled' => true]);
        Event::fake([ThreadReplyCreated::class]);

        $r1 = $this->actingAs($bob)->postJson("/relay/messages/{$parentId}/replies", [
            'body' => 'Reply 1 from Bob',
        ])->assertStatus(201)
            ->assertJsonPath('reply.parent_id', $parentId)
            ->assertJsonPath('parent_summary.reply_count', 1);

        Event::assertDispatched(ThreadReplyCreated::class, function (ThreadReplyCreated $event) use ($parentId, $r1) {
            $payload = $event->broadcastWith();
            return $payload['parent_id'] === $parentId
                && $payload['reply']['id'] === $r1->json('reply.id')
                && $payload['reply_count'] === 1;
        });

        $r2 = $this->actingAs($charlie)->postJson("/relay/messages/{$parentId}/replies", [
            'body' => 'Reply 2 from Charlie',
        ])->assertStatus(201)
            ->assertJsonPath('parent_summary.reply_count', 2);

        $r3Id = $this->actingAs($bob)->postJson("/relay/messages/{$parentId}/replies", [
            'body' => 'Reply 3 from Bob',
        ])->assertStatus(201)
            ->assertJsonPath('parent_summary.reply_count', 3)
            ->json('reply.id');

        // Main channel feed ONLY returns the top-level parent message, with reply_count=3 and 2 distinct participants
        $feed = $this->actingAs($alice)->getJson("/relay/channels/{$channelId}/messages")
            ->assertStatus(200)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $parentId)
            ->assertJsonPath('messages.0.reply_count', 3);

        $participants = $feed->json('messages.0.reply_participants');
        $this->assertCount(2, $participants);
        $this->assertEqualsCanonicalizing([$bob->id, $charlie->id], array_column($participants, 'id'));

        // Thread replies endpoint supports before_id cursor pagination
        $pageLatest = $this->actingAs($alice)->getJson("/relay/messages/{$parentId}/replies?limit=2")
            ->assertStatus(200)
            ->assertJsonCount(2, 'replies')
            ->assertJsonPath('has_more_older', true)
            ->assertJsonPath('has_more_newer', false)
            ->assertJsonPath('parent.reply_count', 3);

        $firstLoadedId = $pageLatest->json('replies.0.id');
        $this->actingAs($alice)->getJson("/relay/messages/{$parentId}/replies?before_id={$firstLoadedId}&limit=2")
            ->assertStatus(200)
            ->assertJsonCount(1, 'replies')
            ->assertJsonPath('has_more_older', false)
            ->assertJsonPath('replies.0.id', $r1->json('reply.id'));

        // Deleting a reply returns updated parent_summary
        $this->actingAs($bob)->deleteJson("/relay/messages/{$r3Id}")
            ->assertStatus(200)
            ->assertJsonPath('parent_id', $parentId)
            ->assertJsonPath('parent_summary.reply_count', 2);

        $this->assertSame(2, $r2->json('parent_summary.reply_count'));
    }

    public function test_thread_permissions_and_dm_threads(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        // Private read-only channel
        $privChId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Exec',
            'visibility' => 'private',
            'post_policy' => 'admins_only',
            'permissions' => [
                ['target_type' => 'user', 'target_id' => $bob->id, 'can_view' => true, 'can_post' => false],
            ],
        ])->assertStatus(201)->json('channel.id');
        $this->actingAs($bob)->postJson("/relay/channels/{$privChId}/join")->assertStatus(200);

        $parentId = $this->actingAs($alice)->postJson("/relay/channels/{$privChId}/messages", [
            'body' => 'Exec note',
        ])->assertStatus(201)->json('message.id');

        // Bob can view thread (can_post=false) but cannot post a reply (403)
        $this->actingAs($bob)->getJson("/relay/messages/{$parentId}/replies")
            ->assertStatus(200)
            ->assertJsonPath('can_post', false);
        $this->actingAs($bob)->postJson("/relay/messages/{$parentId}/replies", ['body' => 'Unauthorized'])
            ->assertStatus(403);

        // Outsider cannot view or reply
        $this->actingAs($outsider)->getJson("/relay/messages/{$parentId}/replies")->assertStatus(403);
        $this->actingAs($outsider)->postJson("/relay/messages/{$parentId}/replies", ['body' => 'Spy'])->assertStatus(403);

        // DM thread works for participants and blocks outsiders
        $dmId = $this->actingAs($alice)->postJson('/relay/dms', ['user_id' => $bob->id])->assertStatus(200)->json('conversation.id');
        $dmMsgId = $this->actingAs($alice)->postJson("/relay/dms/{$dmId}/messages", ['body' => 'DM parent'])->assertStatus(201)->json('message.id');

        $this->actingAs($bob)->postJson("/relay/messages/{$dmMsgId}/replies", ['body' => 'DM thread reply'])
            ->assertStatus(201)
            ->assertJsonPath('parent_summary.reply_count', 1);

        $this->actingAs($outsider)->getJson("/relay/messages/{$dmMsgId}/replies")->assertStatus(403);
    }

    public function test_forwarding_with_and_without_notes_is_immutable_and_enforces_permissions(): void
    {
        $alice = $this->createUser(['name' => 'Alice', 'is_admin' => true]);
        $bob = $this->createUser(['name' => 'Bob']);
        $charlie = $this->createUser(['name' => 'Charlie']);
        $outsider = $this->createUser(['name' => 'Outsider']);

        $srcChannelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Source',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $dstChannelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Target',
            'visibility' => 'public',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');

        $readonlyChannelId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'ReadOnly',
            'visibility' => 'public',
            'post_policy' => 'admins_only',
        ])->assertStatus(201)->json('channel.id');

        $this->actingAs($bob)->postJson("/relay/channels/{$srcChannelId}/join")->assertStatus(200);
        $this->actingAs($bob)->postJson("/relay/channels/{$dstChannelId}/join")->assertStatus(200);
        $this->actingAs($bob)->postJson("/relay/channels/{$readonlyChannelId}/join")->assertStatus(200);

        $origMsgId = $this->actingAs($alice)->postJson("/relay/channels/{$srcChannelId}/messages", [
            'body' => 'Immutable original text',
        ])->assertStatus(201)->json('message.id');

        // 1. Forward WITH a note to target channel
        $fwdWithNote = $this->actingAs($bob)->postJson("/relay/messages/{$origMsgId}/forward", [
            'channel_id' => $dstChannelId,
            'note' => 'Please review @Alice',
            'mentions' => [['type' => 'user', 'id' => $alice->id, 'label' => 'Alice']],
        ])->assertStatus(201);

        $fwdId1 = $fwdWithNote->json('message.id');
        $this->assertSame('Please review @Alice', $fwdWithNote->json('message.body'));
        $this->assertSame('Immutable original text', $fwdWithNote->json('message.forward_metadata.body'));
        $this->assertSame('Alice', $fwdWithNote->json('message.forward_metadata.sender_name'));
        $this->assertSame('#Source', $fwdWithNote->json('message.forward_metadata.source_label'));

        // 2. Forward WITHOUT a note to a Group DM
        $groupId = $this->actingAs($bob)->postJson('/relay/dms', [
            'user_ids' => [$alice->id, $charlie->id],
            'name' => 'Triage',
        ])->assertStatus(200)->json('conversation.id');

        $fwdNoNote = $this->actingAs($bob)->postJson("/relay/messages/{$origMsgId}/forward", [
            'conversation_id' => $groupId,
        ])->assertStatus(201);
        $this->assertSame('', $fwdNoNote->json('message.body'));
        $this->assertSame('Immutable original text', $fwdNoNote->json('message.forward_metadata.body'));

        // 3. Editing & deleting the original message MUST NOT mutate forward_metadata
        $this->actingAs($alice)->patchJson("/relay/messages/{$origMsgId}", [
            'body' => 'Edited original text',
        ])->assertStatus(200);
        $this->actingAs($alice)->deleteJson("/relay/messages/{$origMsgId}")->assertStatus(200);

        $dstFeed = $this->actingAs($bob)->getJson("/relay/channels/{$dstChannelId}/messages")->assertStatus(200);
        $loadedFwd = collect($dstFeed->json('messages'))->firstWhere('id', $fwdId1);
        $this->assertSame('Immutable original text', $loadedFwd['forward_metadata']['body']);

        // 4. Unauthorized target / source / archived channel checks
        $this->actingAs($bob)->postJson("/relay/messages/{$fwdId1}/forward", [
            'channel_id' => $readonlyChannelId,
        ])->assertStatus(403);

        $this->actingAs($outsider)->postJson("/relay/messages/{$fwdId1}/forward", [
            'conversation_id' => $groupId,
        ])->assertStatus(403);

        // Private channel message cannot be forwarded by an outsider
        $privChId = $this->actingAs($alice)->postJson('/relay/admin/channels', [
            'name' => 'Secret',
            'visibility' => 'private',
            'post_policy' => 'all_members',
        ])->assertStatus(201)->json('channel.id');
        $secretMsgId = ChatMessage::create([
            'channel_id' => $privChId,
            'sender_id' => $alice->id,
            'body' => 'Top secret',
        ])->id;

        $this->actingAs($bob)->postJson("/relay/messages/{$secretMsgId}/forward", [
            'channel_id' => $dstChannelId,
        ])->assertStatus(403);

        // Archived target channel rejected with 422
        ChatChannel::where('id', $dstChannelId)->update(['is_archived' => true]);
        $this->actingAs($alice)->postJson("/relay/messages/{$fwdId1}/forward", [
            'channel_id' => $dstChannelId,
        ])->assertStatus(422);
    }
}
